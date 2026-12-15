<?php
namespace Eighteentec\Blog\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Thin GraphQL client for the App Builder blog read API.
 *
 * Schema (from the App Builder action): blogs, blog(id), blogCategories,
 * blogsByCategory, authors, author, comments(postId), addComment.
 */
class BlogClient
{
    /** Cache tag of every cached blog response (Flush Magento Cache clears them). */
    public const CACHE_TAG = 'EIGHTEENTEC_BLOG';

    /** Seconds a cached response is kept and served (stale) while it is refreshed in the background. */
    private const STALE_LIFETIME = 604800;

    /** Seconds one request may hold the refresh lock of an entry. */
    private const LOCK_LIFETIME = 60;

    /** @var Curl */
    private $curl;
    /** @var Config */
    private $config;
    /** @var Json */
    private $json;
    /** @var LoggerInterface */
    private $logger;
    /** @var CacheInterface */
    private $cache;
    /** @var array[] request-level cache of category lists, keyed by page size */
    private $categoriesCache = [];
    /** @var array[] stale entries to refresh after the response is sent, keyed by cache key */
    private $pending = [];
    /** @var bool */
    private $shutdownRegistered = false;

    /**
     * Fields of a single post. The post page loads the post and the sidebar categories in ONE
     * request: every request to the App Builder action costs one to three seconds of network
     * and gateway time, so separate calls add up quickly. Comments are NOT part of it: they
     * are fetched live (uncached) so a comment shows the moment it is approved.
     */
    private const POST_FIELDS = <<<'GQL'
    id
    title
    identifier
    featured_img
    featured_img_alt
    content
    publish_time
    meta_title
    meta_description
    meta_keywords
    author { name designation image biography }
    categories { title identifier }
    tags { title }
    related_products { sku product_id }
GQL;

    private const CATEGORY_FIELDS = <<<'GQL'
    items { id title identifier blog_count }
    total_count
GQL;

    /** Fields of a listing page (BlogList). */
    private const LIST_FIELDS = <<<'GQL'
    items {
      id
      title
      identifier
      featured_img
      featured_img_alt
      display_content
      publish_time
      author { name }
      categories { title identifier }
    }
    total_count
    page
    page_size
    total_pages
GQL;

    /**
     * @param Curl $curl
     * @param Config $config
     * @param Json $json
     * @param LoggerInterface $logger
     * @param CacheInterface $cache
     */
    public function __construct(Curl $curl, Config $config, Json $json, LoggerInterface $logger, CacheInterface $cache)
    {
        $this->curl = $curl;
        $this->config = $config;
        $this->json = $json;
        $this->logger = $logger;
        $this->cache = $cache;
    }

    /**
     * Execute a GraphQL operation and return the "data" payload.
     *
     * Reads use stale-while-revalidate caching so a visitor never waits for the App Builder
     * action once a response has been seen:
     *  - fresh (younger than the configured Cache Lifetime): served from the Magento cache;
     *  - stale (older): still served from the cache at once, and refreshed in the background
     *    after the page has been sent to the browser (see refreshPending());
     *  - missing (first view, or right after Flush Magento Cache): fetched while the visitor waits.
     * Entries are kept for STALE_LIFETIME. Only complete, error-free responses are cached, so
     * a failed refresh keeps serving the last good copy.
     *
     * @param string $query
     * @param array $variables
     * @param bool $cacheable false for mutations: always live, never cached
     * @param bool $forceRefresh fetch live now and store the result (comments AJAX)
     * @return array
     */
    public function query(string $query, array $variables = [], bool $cacheable = true, bool $forceRefresh = false): array
    {
        $endpoint = $this->config->getEndpoint();
        if ($endpoint === '') {
            $this->logger->warning('Eighteentec_Blog: GraphQL endpoint is not configured.');
            return [];
        }

        $lifetime = $cacheable ? $this->config->getCacheLifetime() : 0;
        if ($lifetime <= 0) {
            return $this->fetch($endpoint, $query, $variables) ?? [];
        }

        $cacheKey = 'eighteentec_blog_v2_'
            . hash('sha256', $endpoint . "\n" . $query . "\n" . $this->json->serialize($variables));

        if (!$forceRefresh) {
            $entry = $this->loadEntry($cacheKey);
            if ($entry !== null) {
                if (time() - $entry['t'] >= $lifetime) {
                    $this->scheduleRefresh($cacheKey, $endpoint, $query, $variables);
                }
                return $entry['d'];
            }
        }

        $data = $this->fetch($endpoint, $query, $variables);
        if ($data === null) {
            // Live call failed: fall back to the last good copy, if any.
            $entry = $this->loadEntry($cacheKey);
            return $entry['d'] ?? [];
        }
        $this->saveEntry($cacheKey, $data);
        return $data;
    }

    /**
     * Refresh the stale entries queued during this request. Runs at PHP shutdown, after the
     * response has been flushed to the browser (fastcgi_finish_request), so it adds no delay.
     *
     * @return void
     */
    public function refreshPending(): void
    {
        if (!$this->pending) {
            return;
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        ignore_user_abort(true);
        $pending = $this->pending;
        $this->pending = [];
        foreach ($pending as $cacheKey => $job) {
            try {
                $data = $this->fetch($job['endpoint'], $job['query'], $job['variables']);
                if ($data !== null) {
                    $this->saveEntry($cacheKey, $data);
                }
            } catch (\Throwable $e) {
                $this->logger->error('Eighteentec_Blog: background refresh failed: ' . $e->getMessage());
            } finally {
                $this->cache->remove($cacheKey . '_lock');
            }
        }
    }

    /**
     * Queue a background refresh of one stale entry (once per entry across concurrent requests).
     *
     * @param string $cacheKey
     * @param string $endpoint
     * @param string $query
     * @param array $variables
     * @return void
     */
    private function scheduleRefresh(string $cacheKey, string $endpoint, string $query, array $variables): void
    {
        if (isset($this->pending[$cacheKey])) {
            return;
        }
        $lockKey = $cacheKey . '_lock';
        if ($this->cache->load($lockKey)) {
            return; // another request is already refreshing it
        }
        $this->cache->save('1', $lockKey, [self::CACHE_TAG], self::LOCK_LIFETIME);
        $this->pending[$cacheKey] = ['endpoint' => $endpoint, 'query' => $query, 'variables' => $variables];
        if (!$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'refreshPending']);
        }
    }

    /**
     * Cached entry {t: saved-at timestamp, d: data}, or null when missing/unreadable.
     *
     * @param string $cacheKey
     * @return array|null
     */
    private function loadEntry(string $cacheKey): ?array
    {
        $raw = $this->cache->load($cacheKey);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        try {
            $entry = $this->json->unserialize($raw);
        } catch (\Throwable $e) {
            return null;
        }
        return is_array($entry) && isset($entry['t'], $entry['d']) && is_array($entry['d']) ? $entry : null;
    }

    /**
     * @param string $cacheKey
     * @param array $data
     * @return void
     */
    private function saveEntry(string $cacheKey, array $data): void
    {
        $this->cache->save(
            $this->json->serialize(['t' => time(), 'd' => $data]),
            $cacheKey,
            [self::CACHE_TAG],
            self::STALE_LIFETIME
        );
    }

    /**
     * One live call to the App Builder action. Returns the "data" payload, or null when the
     * call failed or returned errors (so it is not cached).
     *
     * @param string $endpoint
     * @param string $query
     * @param array $variables
     * @return array|null
     */
    private function fetch(string $endpoint, string $query, array $variables): ?array
    {
        try {
            $this->curl->addHeader('Content-Type', 'application/json');
            $this->curl->addHeader('Accept', 'application/json');
            $this->curl->setOption(CURLOPT_TIMEOUT, $this->config->getTimeout());
            $this->curl->setOption(CURLOPT_FOLLOWLOCATION, true);
            $this->curl->post($endpoint, $this->json->serialize(['query' => $query, 'variables' => $variables]));

            $status = $this->curl->getStatus();
            $body = (string)$this->curl->getBody();
            if ($status < 200 || $status >= 300 || $body === '') {
                $this->logger->error('Eighteentec_Blog: GraphQL HTTP ' . $status, ['body' => $body]);
                return null;
            }

            $decoded = $this->json->unserialize($body);
            if (!empty($decoded['errors'])) {
                $this->logger->error('Eighteentec_Blog: GraphQL errors', ['errors' => $decoded['errors']]);
                return null;
            }
            return isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [];
        } catch (\Throwable $e) {
            $this->logger->error('Eighteentec_Blog: GraphQL request failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Paged list of published posts. Returns the BlogList shape.
     *
     * @param int $page
     * @param int $pageSize
     * @param array $filter optional BlogFilter fields (title, category_id, author_id, ...)
     * @return array
     */
    public function getPosts(int $page, int $pageSize, array $filter = []): array
    {
        $query = 'query($p: Int, $s: Int, $filter: BlogFilter) { '
            . 'blogs(page: $p, pageSize: $s, sort: {field: "publish_time", direction: "desc"}, filter: $filter) {'
            . self::LIST_FIELDS . '} }';
        $data = $this->query($query, ['p' => $page, 's' => $pageSize, 'filter' => $this->listFilter($filter)]);
        return $data['blogs'] ?? $this->emptyList($page, $pageSize);
    }

    /**
     * Listing page: posts and the sidebar categories in ONE request (the categories are kept
     * for the rest of the request, so the sidebar and breadcrumbs make no call of their own).
     *
     * A category given by url key ($categoryKey) is resolved by the App Builder action
     * (filter category_identifier), so no categories request is needed first. Against an
     * older App Builder app without that filter, falls back to resolving it here.
     *
     * @param int $page
     * @param int $pageSize
     * @param array $filter optional BlogFilter fields (title, category_id, ...)
     * @param string $categoryKey category url key, or '' for all posts
     * @return array BlogList shape
     */
    public function getListing(int $page, int $pageSize, array $filter = [], string $categoryKey = ''): array
    {
        $filter = $this->listFilter($filter);
        if ($categoryKey !== '') {
            $filter['category_identifier'] = $categoryKey;
        }
        $withCategories = !isset($this->categoriesCache[100]);
        $query = 'query($p: Int, $s: Int, $filter: BlogFilter' . ($withCategories ? ', $cs: Int' : '') . ') { '
            . 'blogs(page: $p, pageSize: $s, sort: {field: "publish_time", direction: "desc"}, filter: $filter) {'
            . self::LIST_FIELDS . '} '
            . ($withCategories ? 'blogCategories(page: 1, pageSize: $cs) {' . self::CATEGORY_FIELDS . '} ' : '')
            . '}';
        $variables = ['p' => $page, 's' => $pageSize, 'filter' => $filter];
        if ($withCategories) {
            $variables['cs'] = 100;
        }
        $data = $this->query($query, $variables);
        if (isset($data['blogCategories']['items'])) {
            $this->categoriesCache[100] = $data['blogCategories']['items'];
        }
        if (isset($data['blogs'])) {
            return $data['blogs'];
        }
        if ($categoryKey === '') {
            return $this->emptyList($page, $pageSize);
        }

        // Older App Builder app (no category_identifier filter): look the key up here.
        unset($filter['category_identifier']);
        $categories = $this->getCategories();
        if (!$categories) {
            return $this->emptyList($page, $pageSize); // endpoint unreachable: no further calls
        }
        $filter['category_id'] = '__none__';
        foreach ($categories as $c) {
            if (($c['identifier'] ?? '') === $categoryKey) {
                $filter['category_id'] = (string)($c['id'] ?? '');
                break;
            }
        }
        return $this->getPosts($page, $pageSize, $filter);
    }

    /**
     * BlogFilter for public listings: only enabled posts, empty values dropped.
     *
     * @param array $filter
     * @return array
     */
    private function listFilter(array $filter): array
    {
        return array_merge(['is_active' => true], array_filter(
            $filter,
            static function ($v) {
                return $v !== null && $v !== '';
            }
        ));
    }

    /**
     * Empty BlogList.
     *
     * @param int $page
     * @param int $pageSize
     * @return array
     */
    private function emptyList(int $page, int $pageSize): array
    {
        return ['items' => [], 'total_count' => 0, 'page' => $page, 'page_size' => $pageSize, 'total_pages' => 0];
    }

    /**
     * All blog categories (with post counts), for the sidebar.
     *
     * @param int $pageSize
     * @return array
     */
    public function getCategories(int $pageSize = 100): array
    {
        // Cached per request: the post page resolves categories several times
        // (post category, sidebar, breadcrumb) — fetch them from the remote API once.
        if (isset($this->categoriesCache[$pageSize])) {
            return $this->categoriesCache[$pageSize];
        }

        $query = <<<'GQL'
query($s: Int) {
  blogCategories(page: 1, pageSize: $s) {
    items {
      id
      title
      identifier
      blog_count
    }
    total_count
  }
}
GQL;
        $data = $this->query($query, ['s' => $pageSize]);
        return $this->categoriesCache[$pageSize] = ($data['blogCategories']['items'] ?? []);
    }

    /**
     * Single post with full content + relations, in one request together with the sidebar
     * categories (cached for the rest of the request).
     *
     * @param string $id
     * @return array
     */
    public function getPost(string $id): array
    {
        if ($id === '') {
            return [];
        }
        $withCategories = !isset($this->categoriesCache[100]);
        $query = 'query($id: ID!' . ($withCategories ? ', $s: Int' : '') . ') { '
            . 'blog(id: $id) {' . self::POST_FIELDS . '} '
            . ($withCategories ? 'blogCategories(page: 1, pageSize: $s) {' . self::CATEGORY_FIELDS . '} ' : '')
            . '}';
        $variables = ['id' => $id];
        if ($withCategories) {
            $variables['s'] = 100;
        }
        $data = $this->query($query, $variables);
        if (isset($data['blogCategories']['items'])) {
            $this->categoriesCache[100] = $data['blogCategories']['items'];
        }
        return $data['blog'] ?? [];
    }

    /**
     * Single enabled post resolved by its url key (identifier). Returns the same shape as getPost().
     *
     * The deployed schema cannot look a post up by url key, so this resolves it from a light
     * index of every enabled post (id, url key, category keys), fetched in one request together
     * with the sidebar categories and kept in the Magento cache. The full post is then loaded
     * by id (one more request, also cached). The post URL is
     * /blog/{categoryIdentifier}/{postIdentifier}; when a category is given, the post must be
     * in it, so a post is not served under a category it does not belong to.
     *
     * @param string $identifier         post url key
     * @param string $categoryIdentifier owning category url key (from the post URL)
     * @return array
     */
    public function getPostByIdentifier(string $identifier, string $categoryIdentifier = ''): array
    {
        if ($identifier === '') {
            return [];
        }
        // Only light fields: full "content" for every post would exceed the App Builder
        // action's 1MB response limit ("Response is not valid 'message/http'").
        $query = 'query($s: Int, $f: BlogFilter) { '
            . 'blogCategories(page: 1, pageSize: $s) {' . self::CATEGORY_FIELDS . '} '
            . 'blogs(page: 1, pageSize: 1000, filter: $f) { items { id identifier categories { identifier } } } }';
        $data = $this->query($query, ['s' => 100, 'f' => ['is_active' => true]]);
        if (isset($data['blogCategories']['items'])) {
            $this->categoriesCache[100] = $data['blogCategories']['items'];
        }
        foreach ($data['blogs']['items'] ?? [] as $item) {
            if (($item['identifier'] ?? '') !== $identifier) {
                continue;
            }
            if ($categoryIdentifier !== '') {
                $keys = array_column($item['categories'] ?? [], 'identifier');
                if (!in_array($categoryIdentifier, $keys, true)) {
                    continue;
                }
            }
            return $this->getPost((string)($item['id'] ?? ''));
        }
        return [];
    }

    /**
     * Approved comments for a post. Returns the CommentList shape.
     *
     * Only status 1 (approved) comments are returned; freshly posted comments are
     * created with status 2 (pending) and stay hidden until moderated.
     *
     * The page renders the cached list (instant); the browser then calls
     * /blog/comment/load, which passes $live = true to read the list live and store it, so a
     * comment appears the moment it is approved in the App Builder admin, with no cache flush.
     *
     * @param string $postId
     * @param int $page
     * @param int $pageSize
     * @param bool $live read live from the App Builder action (and refresh the cache)
     * @return array
     */
    public function getComments(string $postId, int $page = 1, int $pageSize = 100, bool $live = false): array
    {
        if ($postId === '') {
            return ['items' => [], 'total_count' => 0];
        }
        $query = <<<'GQL'
query($postId: ID!, $page: Int, $pageSize: Int, $status: Int) {
  comments(postId: $postId, page: $page, pageSize: $pageSize, status: $status) {
    items {
      id
      author_nickname
      text
      created_at
    }
    total_count
  }
}
GQL;
        $data = $this->query($query, [
            'postId' => $postId,
            'page' => $page,
            'pageSize' => $pageSize,
            'status' => 1,
        ], true, $live);
        return $data['comments'] ?? ['items' => [], 'total_count' => 0];
    }

    /**
     * Submit a new comment.
     *
     * Returns the created Comment (status 2 = pending moderation), or [] on failure.
     *
     * @param array $input AddCommentInput fields (post_id, author_nickname, text, author_email, ...)
     * @return array
     */
    public function addComment(array $input): array
    {
        $query = <<<'GQL'
mutation($input: AddCommentInput!) {
  addComment(input: $input) {
    id
    status
    status_label
    author_nickname
    text
    created_at
  }
}
GQL;
        $data = $this->query($query, ['input' => $input], false);
        return $data['addComment'] ?? [];
    }
}
