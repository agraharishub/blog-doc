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
    /** @var array[] request-level cache of approved comments (first page), keyed by post id */
    private $commentsCache = [];
    /** @var bool whether stale cache entries are refreshed after the response */
    private $refreshStale = true;
    /** @var array[] stale entries to refresh after the response, keyed by cache key */
    private $refreshQueue = [];
    /** @var bool */
    private $shutdownRegistered = false;

    /** Seconds a cached response may be served stale while it is refreshed (1 day). */
    private const STALE_LIMIT = 86400;
    /** Seconds one request holds the refresh of an entry. */
    private const REFRESH_LOCK_SECONDS = 60;

    /**
     * Fields of a single post. The post page loads the post, its approved comments and the
     * sidebar categories in ONE request: every request to the App Builder action costs about
     * a second of network and gateway time, so separate calls add up quickly.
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
    comment_count
    comments(page: 1, pageSize: 100) {
      items { id author_nickname text created_at }
      total_count
    }
GQL;

    private const CATEGORY_FIELDS = <<<'GQL'
    items { id title identifier blog_count }
    total_count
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
     * Reads are cached in the Magento cache and served stale-while-revalidate, so a page view
     * never waits for the App Builder endpoint once the data has been fetched once:
     * - fresh (younger than Cache Lifetime): served from the cache;
     * - stale (older, up to STALE_LIMIT): served from the cache right away, and refreshed after
     *   the response has been sent to the shopper (see refreshAfterResponse());
     * - missing: fetched now (the cron job in Cron/WarmCache fills these ahead of shoppers).
     * Only complete, error-free responses are cached. Mutations pass $cacheable = false.
     *
     * @param string $query
     * @param array $variables
     * @param bool $cacheable
     * @return array
     */
    public function query(string $query, array $variables = [], bool $cacheable = true): array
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

        $key = $this->cacheKey($endpoint, $query, $variables);
        $entry = $this->readCache($key);
        if ($entry !== null) {
            if ($this->refreshStale && time() - $entry['t'] >= $lifetime) {
                $this->scheduleRefresh($key, $endpoint, $query, $variables);
            }
            return $entry['d'];
        }

        $data = $this->fetch($endpoint, $query, $variables);
        if ($data === null) {
            return [];
        }
        $this->writeCache($key, $data);
        return $data;
    }

    /**
     * Whether stale cache entries are refreshed. The cron warmer turns this off: it only fills
     * missing entries, and shoppers' visits keep the visited ones fresh.
     *
     * @param bool $refreshStale
     * @return void
     */
    public function setRefreshStale(bool $refreshStale): void
    {
        $this->refreshStale = $refreshStale;
    }

    /**
     * POST the operation to the endpoint. Returns the "data" payload, or null when the request
     * failed or the response carries errors (null results are never cached).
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
     * @param string $endpoint
     * @param string $query
     * @param array $variables
     * @return string
     */
    private function cacheKey(string $endpoint, string $query, array $variables): string
    {
        return 'eighteentec_blog_' . hash('sha256', $endpoint . "\n" . $query . "\n" . $this->json->serialize($variables));
    }

    /**
     * Cache entry as ['t' => fetched-at timestamp, 'd' => data], or null when missing.
     *
     * @param string $key
     * @return array|null
     */
    private function readCache(string $key): ?array
    {
        $raw = $this->cache->load($key);
        if ($raw === false || $raw === null || $raw === '') {
            return null;
        }
        $entry = $this->json->unserialize($raw);
        return is_array($entry) && isset($entry['t'], $entry['d']) && is_array($entry['d']) ? $entry : null;
    }

    /**
     * @param string $key
     * @param array $data
     * @return void
     */
    private function writeCache(string $key, array $data): void
    {
        $this->cache->save(
            $this->json->serialize(['t' => time(), 'd' => $data]),
            $key,
            [self::CACHE_TAG],
            self::STALE_LIMIT
        );
    }

    /**
     * Queue a stale entry for refreshing once the response has been sent. A short lock keeps
     * concurrent requests from refreshing the same entry together.
     *
     * @param string $key
     * @param string $endpoint
     * @param string $query
     * @param array $variables
     * @return void
     */
    private function scheduleRefresh(string $key, string $endpoint, string $query, array $variables): void
    {
        $lockKey = $key . '_refreshing';
        if (isset($this->refreshQueue[$key]) || $this->cache->load($lockKey)) {
            return;
        }
        $this->cache->save('1', $lockKey, [self::CACHE_TAG], self::REFRESH_LOCK_SECONDS);
        $this->refreshQueue[$key] = [$endpoint, $query, $variables];

        if (!$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'refreshAfterResponse']);
        }
    }

    /**
     * Shutdown handler: sends the page to the shopper first (PHP-FPM), then refreshes the queued
     * stale entries. Not meant to be called directly.
     *
     * @return void
     */
    public function refreshAfterResponse(): void
    {
        if (!$this->refreshQueue) {
            return;
        }
        // Release the session first, or the shopper's next page would wait on its lock.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($this->refreshQueue as $key => [$endpoint, $query, $variables]) {
            $data = $this->fetch($endpoint, $query, $variables);
            if ($data !== null) {
                $this->writeCache($key, $data);
            }
            $this->cache->remove($key . '_refreshing');
        }
        $this->refreshQueue = [];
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
        $filter = array_merge(['is_active' => true], array_filter(
            $filter,
            static function ($v) {
                return $v !== null && $v !== '';
            }
        ));

        $query = <<<'GQL'
query($p: Int, $s: Int, $filter: BlogFilter) {
  blogs(page: $p, pageSize: $s, sort: {field: "publish_time", direction: "desc"}, filter: $filter) {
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
  }
}
GQL;
        $data = $this->query($query, ['p' => $page, 's' => $pageSize, 'filter' => $filter]);
        return $data['blogs'] ?? [
            'items' => [],
            'total_count' => 0,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => 0,
        ];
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
     * Single post with full content + relations, in one request together with its approved
     * comments and the sidebar categories (both cached for the rest of the request).
     *
     * @param string $id
     * @return array
     */
    public function getPost(string $id): array
    {
        if ($id === '') {
            return [];
        }
        $query = 'query($id: ID!, $s: Int) { blog(id: $id) {' . self::POST_FIELDS . '} '
            . 'blogCategories(page: 1, pageSize: $s) {' . self::CATEGORY_FIELDS . '} }';
        return $this->loadPost($this->query($query, ['id' => $id, 's' => 100]));
    }

    /**
     * Single enabled post resolved by its url key (identifier). Returns the same shape as getPost().
     *
     * One request: the post, its approved comments and the sidebar categories. The post URL is
     * /blog/{categoryIdentifier}/{postIdentifier}; when a category is given, the post must be in
     * it, so a post is not served under a category it does not belong to.
     *
     * @param string $identifier         post url key
     * @param string $categoryIdentifier owning category url key (from the post URL)
     */
    public function getPostByIdentifier(string $identifier, string $categoryIdentifier = ''): array
    {
        if ($identifier === '') {
            return [];
        }
        $query = 'query($key: String!, $s: Int) { blog(identifier: $key) {' . self::POST_FIELDS . '} '
            . 'blogCategories(page: 1, pageSize: $s) {' . self::CATEGORY_FIELDS . '} }';
        $post = $this->loadPost($this->query($query, ['key' => $identifier, 's' => 100]));
        if ($post && $categoryIdentifier !== '') {
            $inCategory = false;
            foreach ($post['categories'] ?? [] as $category) {
                if (($category['identifier'] ?? '') === $categoryIdentifier) {
                    $inCategory = true;
                    break;
                }
            }
            if (!$inCategory) {
                return [];
            }
        }
        return $post;
    }

    /**
     * Unpacks a post query: caches its comments and the categories, returns the post.
     *
     * @param array $data GraphQL "data" payload with "blog" and "blogCategories"
     * @return array
     */
    private function loadPost(array $data): array
    {
        if (isset($data['blogCategories']['items'])) {
            $this->categoriesCache[100] = $data['blogCategories']['items'];
        }
        $post = $data['blog'] ?? [];
        if (!$post) {
            return [];
        }
        if (isset($post['comments'])) {
            $this->commentsCache[(string)$post['id']] = $post['comments'];
            unset($post['comments']);
        }
        return $post;
    }

    /**
     * Url keys of every enabled post, read live (never cached), for the cache warmer.
     *
     * @param int $maxPages pages of 100 to read at most
     * @return string[]
     */
    public function getPostIdentifiers(int $maxPages = 10): array
    {
        $query = <<<'GQL'
query($p: Int) {
  blogs(page: $p, pageSize: 100, filter: {is_active: true}) {
    items { identifier }
    total_pages
  }
}
GQL;
        $identifiers = [];
        for ($page = 1; $page <= $maxPages; $page++) {
            $data = $this->query($query, ['p' => $page], false);
            foreach ($data['blogs']['items'] ?? [] as $item) {
                if (($item['identifier'] ?? '') !== '') {
                    $identifiers[] = (string)$item['identifier'];
                }
            }
            if ($page >= (int)($data['blogs']['total_pages'] ?? 0)) {
                break;
            }
        }
        return array_values(array_unique($identifiers));
    }

    /**
     * Approved comments for a post. Returns the CommentList shape.
     *
     * Only status 1 (approved) comments are returned; freshly posted comments are
     * created with status 2 (pending) and stay hidden until moderated.
     *
     * @param string $postId
     * @param int $page
     * @param int $pageSize
     * @return array
     */
    public function getComments(string $postId, int $page = 1, int $pageSize = 100): array
    {
        if ($postId === '') {
            return ['items' => [], 'total_count' => 0];
        }
        // Already loaded with the post (first page of 100 approved comments).
        if ($page === 1 && $pageSize === 100 && isset($this->commentsCache[$postId])) {
            return $this->commentsCache[$postId];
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
        ]);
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
