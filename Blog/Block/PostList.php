<?php
namespace Eighteentec\Blog\Block;

use Eighteentec\Blog\Model\BlogClient;
use Eighteentec\Blog\Model\Config;
use Eighteentec\Blog\Model\PostCollectionFactory;
use Magento\Theme\Block\Html\Pager;
use Magento\Framework\View\Element\Template;

/**
 * Renders the paginated blog listing (grid/list views + search + category filter).
 */
class PostList extends Template
{
    use FormatsDate;

    public const MODE_GRID = 'grid';
    public const MODE_LIST = 'list';

    /** @var BlogClient */
    private $client;
    /** @var Config */
    private $config;
    /** @var PostCollectionFactory */
    private $collectionFactory;
    /** @var array|null */
    private $result;
    /** @var array|null */
    private $category;

    /**
     * @param Template\Context $context
     * @param BlogClient $client
     * @param Config $config
     * @param PostCollectionFactory $collectionFactory
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        BlogClient $client,
        Config $config,
        PostCollectionFactory $collectionFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->client = $client;
        $this->config = $config;
        $this->collectionFactory = $collectionFactory;
    }

    /**
     * Current listing page number (1-based).
     *
     * @return int
     */
    public function getCurrentPage(): int
    {
        return max(1, (int)$this->getRequest()->getParam('p', 1));
    }

    /**
     * Number of posts per page.
     *
     * @return int
     */
    public function getPageSize(): int
    {
        return $this->config->getPageSize();
    }

    /**
     * Display mode: grid (default) or list.
     */
    public function getMode(): string
    {
        $mode = (string)$this->getRequest()->getParam('mode');
        return $mode === self::MODE_LIST ? self::MODE_LIST : self::MODE_GRID;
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
     * The active category.
     *
     * Resolved from the url key (cat_key) or legacy id param (cat), using the categories
     * loaded together with the posts (no separate request).
     * Returns [] when no category is selected or it was not found.
     *
     * @return array
     */
    public function getCurrentCategory(): array
    {
        $this->loadListing();
        return $this->category;
    }

    /**
     * Id of the active category, or '__none__' when a category was requested but not found.
     *
     * @return string
     */
    public function getCategoryId(): string
    {
        $cat = $this->getCurrentCategory();
        if (!empty($cat['id'])) {
            return (string)$cat['id'];
        }
        // A category was requested but not found -> force an empty result set.
        if (trim((string)$this->getRequest()->getParam('cat_key')) !== ''
            || trim((string)$this->getRequest()->getParam('cat')) !== '') {
            return '__none__';
        }
        return '';
    }

    /**
     * Heading for the listing: category title, search phrase, or "Blog".
     */
    public function getListTitle(): string
    {
        $cat = $this->getCurrentCategory();
        if (!empty($cat['title'])) {
            return (string)$cat['title'];
        }
        $q = $this->getSearchQuery();
        if ($q !== '') {
            return (string)__('Search results for “%1”', $q);
        }
        return (string)__('Blog');
    }

    /**
     * BlogList payload (cached for the request).
     */
    public function getResult(): array
    {
        $this->loadListing();
        return $this->result;
    }

    /**
     * Load the page's posts and the categories in one request (once per request).
     *
     * @return void
     */
    private function loadListing(): void
    {
        if ($this->result !== null) {
            return;
        }
        $key = trim((string)$this->getRequest()->getParam('cat_key'));
        $id = $key === '' ? trim((string)$this->getRequest()->getParam('cat')) : '';
        $filter = ['title' => $this->getSearchQuery()];
        if ($id !== '') {
            $filter['category_id'] = $id;
        }
        $this->result = $this->client->getListing($this->getCurrentPage(), $this->getPageSize(), $filter, $key);

        // Categories were fetched with the posts (cached for the request: no extra call).
        $this->category = [];
        if ($key !== '' || $id !== '') {
            foreach ($this->client->getCategories() as $c) {
                if (($key !== '' && ($c['identifier'] ?? '') === $key)
                    || ($id !== '' && (string)($c['id'] ?? '') === $id)) {
                    $this->category = $c;
                    break;
                }
            }
            if (!$this->category) {
                // Unknown or disabled category: an empty listing, never every post.
                $this->result = [
                    'items' => [],
                    'total_count' => 0,
                    'page' => $this->getCurrentPage(),
                    'page_size' => $this->getPageSize(),
                    'total_pages' => 0,
                ];
            }
        }
    }

    /**
     * Posts for the current page.
     *
     * @return array[] list of post rows
     */
    public function getPosts(): array
    {
        return $this->getResult()['items'] ?? [];
    }

    /**
     * Total number of posts matching the current filter.
     *
     * @return int
     */
    public function getTotalCount(): int
    {
        return (int)($this->getResult()['total_count'] ?? 0);
    }

    /**
     * Clean post URL: /blog/{categoryIdentifier}/{postIdentifier}.
     *
     * Falls back to the id route when a post has no category or identifier.
     *
     * @param array $post
     * @return string
     */
    public function getPostUrl(array $post): string
    {
        $key = $post['identifier'] ?? '';
        $catKey = $post['categories'][0]['identifier'] ?? '';
        if ($key !== '' && $catKey !== '') {
            return $this->getUrl('blog/' . $catKey . '/' . $key);
        }
        return $this->getUrl('blog/post/view', ['id' => $post['id'] ?? '']);
    }

    /**
     * Plain-text, length-limited excerpt for the listing (HTML stripped).
     *
     * @param array $post
     * @return string
     */
    public function getExcerpt(array $post): string
    {
        $html = (string)($post['display_content'] ?? '');
        // Page Builder embeds inline <style>/<script> and HTML comments; strip_tags()
        // alone would keep the CSS/JS *text*, so remove those blocks entirely first.
        $html = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $html);
        $html = preg_replace('/<!--.*?-->/s', ' ', $html);
        // Decode entities left after stripping tags so the excerpt reads as plain text.
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/', ' ', $text));
        $len = $this->config->getExcerptLength();
        if ($len > 0 && mb_strlen($text) > $len) {
            $text = rtrim(mb_substr($text, 0, $len)) . '…';
        }
        return $text;
    }

    /**
     * URL for switching display mode, preserving current params (search, category, page).
     *
     * @param string $mode
     * @return string
     */
    public function getModeUrl(string $mode): string
    {
        return $this->getUrl('*/*/*', [
            '_current' => true,
            '_use_rewrite' => true,
            '_query' => ['mode' => $mode],
        ]);
    }

    /**
     * Populate the page breadcrumbs: Home / Blog [ / Category ].
     *
     * @return void
     */
    private function addBreadcrumbs(): void
    {
        /** @var \Magento\Theme\Block\Html\Breadcrumbs|null $breadcrumbs */
        $breadcrumbs = $this->getLayout()->getBlock('breadcrumbs');
        if (!$breadcrumbs) {
            return;
        }

        $breadcrumbs->addCrumb('home', [
            'label' => __('Home'),
            'title' => __('Home'),
            'link' => $this->getBaseUrl(),
        ]);

        $category = $this->getCurrentCategory();
        $breadcrumbs->addCrumb('blog', [
            'label' => __('Blog'),
            'title' => __('Blog'),
            // Link back to the blog home only when a deeper crumb follows.
            'link' => !empty($category) ? $this->getUrl('blog') : null,
        ]);

        if (!empty($category['title'])) {
            $breadcrumbs->addCrumb('blog_category', [
                'label' => $category['title'],
                'title' => $category['title'],
            ]);
        }
    }

    /**
     * Build the standard Magento pager bound to the remote total_count.
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        parent::_prepareLayout();

        $this->addBreadcrumbs();

        $collection = $this->collectionFactory->create();
        $collection->setPageSize($this->getPageSize());
        $collection->setCurPage($this->getCurrentPage());
        $collection->setTotalCount($this->getTotalCount());
        // Add the current page's items so the pager's "X to Y of N" counts are correct.
        foreach ($this->getPosts() as $i => $post) {
            $collection->addItem(new \Magento\Framework\DataObject(['id' => $post['id'] ?? $i] + $post));
        }

        /** @var Pager $pager */
        $pager = $this->getLayout()->createBlock(Pager::class, 'eighteentech.blog.pager');
        $pager->setShowPerPage(false);
        $pager->setCollection($collection);
        $this->setChild('pager', $pager);

        return $this;
    }

    /**
     * Rendered pager HTML.
     *
     * @return string
     */
    public function getPagerHtml(): string
    {
        return $this->getChildHtml('pager');
    }
}
