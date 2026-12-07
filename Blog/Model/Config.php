<?php
namespace Eighteentec\Blog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed access to the blog system configuration.
 */
class Config
{
    public const XML_ENABLED   = 'eighteentech_blog/general/enabled';
    public const XML_ENDPOINT  = 'eighteentech_blog/general/graphql_endpoint';
    public const XML_PAGE_SIZE = 'eighteentech_blog/general/page_size';
    public const XML_TIMEOUT   = 'eighteentech_blog/general/timeout';
    public const XML_CACHE_LIFETIME = 'eighteentech_blog/general/cache_lifetime';
    public const XML_EXCERPT   = 'eighteentech_blog/general/excerpt_length';
    public const XML_LIST_LAYOUT    = 'eighteentech_blog/display/list_layout';
    public const XML_POST_LAYOUT    = 'eighteentech_blog/display/post_layout';
    public const XML_SHOW_RELATED   = 'eighteentech_blog/display/show_related_products';
    public const XML_SHOW_CAT_COUNT = 'eighteentech_blog/display/show_category_count';
    public const XML_SHOW_TAGS      = 'eighteentech_blog/display/show_tags';

    /** Allowed page layouts; anything else falls back to the 2-column default. */
    private const ALLOWED_LAYOUTS = ['1column', '2columns-left'];

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Whether the blog module is enabled.
     *
     * @param null|int|string $store
     * @return bool
     */
    public function isEnabled($store = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     * Configured App Builder GraphQL endpoint.
     *
     * @param null|int|string $store
     * @return string
     */
    public function getEndpoint($store = null): string
    {
        return trim((string)$this->scopeConfig->getValue(self::XML_ENDPOINT, ScopeInterface::SCOPE_STORE, $store));
    }

    /**
     * Number of posts per listing page.
     *
     * @param null|int|string $store
     * @return int
     */
    public function getPageSize($store = null): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PAGE_SIZE, ScopeInterface::SCOPE_STORE, $store));
    }

    /**
     * HTTP request timeout for the GraphQL client, in seconds.
     *
     * @param null|int|string $store
     * @return int
     */
    public function getTimeout($store = null): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_TIMEOUT, ScopeInterface::SCOPE_STORE, $store));
    }

    /**
     * Seconds that blog read responses stay in the Magento cache. 0 = no caching.
     *
     * @param null|int|string $store
     * @return int
     */
    public function getCacheLifetime($store = null): int
    {
        return max(0, (int)$this->scopeConfig->getValue(self::XML_CACHE_LIFETIME, ScopeInterface::SCOPE_STORE, $store));
    }

    /**
     * Max characters for the listing excerpt. 0 = no truncation.
     *
     * @param null|int|string $store
     * @return int
     */
    public function getExcerptLength($store = null): int
    {
        return max(0, (int)$this->scopeConfig->getValue(self::XML_EXCERPT, ScopeInterface::SCOPE_STORE, $store));
    }

    /**
     * Page layout for the blog list / category pages (1column | 2columns-left).
     *
     * @param null|int|string $store
     * @return string
     */
    public function getListLayout($store = null): string
    {
        return $this->resolveLayout(self::XML_LIST_LAYOUT, $store);
    }

    /**
     * Page layout for the blog post detail page (1column | 2columns-left).
     *
     * @param null|int|string $store
     * @return string
     */
    public function getPostLayout($store = null): string
    {
        return $this->resolveLayout(self::XML_POST_LAYOUT, $store);
    }

    /**
     * Whether to show the related products carousel on the post page.
     *
     * @param null|int|string $store
     * @return bool
     */
    public function isRelatedProductsEnabled($store = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SHOW_RELATED, ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     * Whether to show the post count next to each sidebar category.
     *
     * @param null|int|string $store
     * @return bool
     */
    public function isCategoryCountEnabled($store = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SHOW_CAT_COUNT, ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     * Whether to show the post's tags in the sidebar on the detail page.
     *
     * @param null|int|string $store
     * @return bool
     */
    public function isTagsEnabled($store = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SHOW_TAGS, ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     * Read a layout config value, falling back to 2columns-left when unset/invalid.
     *
     * @param string $path
     * @param null|int|string $store
     * @return string
     */
    private function resolveLayout(string $path, $store): string
    {
        $value = (string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store);
        return in_array($value, self::ALLOWED_LAYOUTS, true) ? $value : '2columns-left';
    }
}
