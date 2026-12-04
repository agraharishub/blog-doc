<?php
namespace Eighteentec\Blog\Model;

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
    /** @var Curl */
    private $curl;
    /** @var Config */
    private $config;
    /** @var Json */
    private $json;
    /** @var LoggerInterface */
    private $logger;
    /** @var array[] request-level cache of category lists, keyed by page size */
    private $categoriesCache = [];

    /**
     * @param Curl $curl
     * @param Config $config
     * @param Json $json
     * @param LoggerInterface $logger
     */
    public function __construct(Curl $curl, Config $config, Json $json, LoggerInterface $logger)
    {
        $this->curl = $curl;
        $this->config = $config;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * Execute a GraphQL operation and return the "data" payload.
     *
     * @param string $query
     * @param array $variables
     * @return array
     */
    public function query(string $query, array $variables = []): array
    {
        $endpoint = $this->config->getEndpoint();
        if ($endpoint === '') {
            $this->logger->warning('Eighteentec_Blog: GraphQL endpoint is not configured.');
            return [];
        }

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
                return [];
            }

            $decoded = $this->json->unserialize($body);
            if (!empty($decoded['errors'])) {
                $this->logger->error('Eighteentec_Blog: GraphQL errors', ['errors' => $decoded['errors']]);
            }
            return isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [];
        } catch (\Throwable $e) {
            $this->logger->error('Eighteentec_Blog: GraphQL request failed: ' . $e->getMessage());
            return [];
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
     * Single post with full content + relations.
     *
     * @param string $id
     * @return array
     */
    public function getPost(string $id): array
    {
        $query = <<<'GQL'
query($id: ID!) {
  blog(id: $id) {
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
  }
}
GQL;
        $data = $this->query($query, ['id' => $id]);
        return $data['blog'] ?? [];
    }

    /**
     * Single post resolved by its url key (identifier). Returns the same shape as getPost().
     *
     * The App Builder schema's BlogFilter has no "identifier" field, so a post cannot be
     * filtered by its url key directly. Instead we resolve it within its category (the
     * category url key is part of the post URL: /blog/{categoryIdentifier}/{postIdentifier})
     * and match the identifier client-side.
     *
     * @param string $identifier         post url key
     * @param string $categoryIdentifier owning category url key (from the post URL)
     */
    public function getPostByIdentifier(string $identifier, string $categoryIdentifier = ''): array
    {
        if ($identifier === '') {
            return [];
        }

        $categoryId = $this->resolveCategoryId($categoryIdentifier);
        if ($categoryId === '') {
            return [];
        }

        // Resolve the post id from its url key within the category. Only lightweight
        // fields are requested here: pulling full "content" for every post in a large
        // category would exceed the App Builder action's 1MB response limit
        // ("Response is not valid 'message/http'"). The full post is loaded by id below.
        $query = <<<'GQL'
query($f: BlogFilter) {
  blogs(page: 1, pageSize: 1000, filter: $f) {
    items {
      id
      identifier
    }
  }
}
GQL;
        $data = $this->query($query, ['f' => ['category_id' => $categoryId, 'is_active' => true]]);
        foreach ($data['blogs']['items'] ?? [] as $item) {
            if (($item['identifier'] ?? '') === $identifier) {
                return $this->getPost((string)($item['id'] ?? ''));
            }
        }
        return [];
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
        $data = $this->query($query, ['input' => $input]);
        return $data['addComment'] ?? [];
    }

    /**
     * Resolve a category url key (identifier) to its id. Returns '' when not found.
     *
     * @param string $categoryIdentifier
     * @return string
     */
    private function resolveCategoryId(string $categoryIdentifier): string
    {
        if ($categoryIdentifier === '') {
            return '';
        }
        foreach ($this->getCategories() as $category) {
            if (($category['identifier'] ?? '') === $categoryIdentifier) {
                return (string)($category['id'] ?? '');
            }
        }
        return '';
    }
}
