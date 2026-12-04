<?php
namespace Eighteentec\Blog\Block;

use Eighteentec\Blog\Model\BlogClient;
use Eighteentec\Blog\Model\Config;
use Magento\Framework\View\Element\Template;

/**
 * Blog sidebar: search box + category list.
 */
class Sidebar extends Template
{
    /** @var BlogClient */
    private $client;
    /** @var Config */
    private $config;
    /** @var array|null */
    private $categories;

    /**
     * @param Template\Context $context
     * @param BlogClient $client
     * @param Config $config
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        BlogClient $client,
        Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->client = $client;
        $this->config = $config;
    }

    /**
     * Whether to show the post count next to each category.
     *
     * @return bool
     */
    public function isCategoryCountEnabled(): bool
    {
        return $this->config->isCategoryCountEnabled();
    }

    /**
     * Whether the post tags card should be shown in the sidebar.
     *
     * @return bool
     */
    public function isTagsEnabled(): bool
    {
        return $this->config->isTagsEnabled();
    }

    /**
     * All blog categories for the sidebar list.
     *
     * @return array[] category rows {id,title,identifier,blog_count}
     */
    public function getCategories(): array
    {
        if ($this->categories === null) {
            $this->categories = $this->client->getCategories();
        }
        return $this->categories;
    }

    /**
     * URL of the blog listing home.
     *
     * @return string
     */
    public function getBlogUrl(): string
    {
        return $this->getUrl('blog');
    }

    /**
     * Clean category link: /blog/{identifier}, preserving the current search term.
     *
     * @param array $category
     * @return string
     */
    public function getCategoryUrl(array $category): string
    {
        $identifier = (string)($category['identifier'] ?? '');
        if ($identifier === '') {
            return $this->getBlogUrl();
        }
        $params = [];
        $q = $this->getSearchQuery();
        if ($q !== '') {
            $params['_query'] = ['q' => $q];
        }
        return $this->getUrl('blog/' . $identifier, $params);
    }

    /**
     * Identifier (or legacy id) of the active category from the request.
     *
     * @return string
     */
    public function getCurrentCategoryId(): string
    {
        // Active category may arrive as a url key (cat_key) or legacy id (cat).
        return trim((string)$this->getRequest()->getParam('cat_key'))
            ?: trim((string)$this->getRequest()->getParam('cat'));
    }

    /**
     * Free-text search phrase from the request.
     *
     * @return string
     */
    public function getSearchQuery(): string
    {
        return trim((string)$this->getRequest()->getParam('q'));
    }

    /**
     * Tags of the post currently being viewed (set by the post block on detail pages).
     *
     * @return array[]
     */
    public function getPostTags(): array
    {
        $tags = $this->getData('post_tags');
        return is_array($tags) ? $tags : [];
    }

    /**
     * Click target for a tag: the blog listing searched by the tag title.
     *
     * The App Builder schema has no tag filter, so tags link to the blog search.
     *
     * @param string $tag
     * @return string
     */
    public function getTagUrl(string $tag): string
    {
        return $this->getUrl('blog', ['_query' => ['q' => $tag]]);
    }

    /**
     * Whether the given category is the one currently being viewed.
     *
     * @param array $category
     * @return bool
     */
    public function isActiveCategory(array $category): bool
    {
        $current = $this->getCurrentCategoryId();
        if ($current === '') {
            return false;
        }
        return (string)($category['identifier'] ?? '') === $current
            || (string)($category['id'] ?? '') === $current;
    }
}
