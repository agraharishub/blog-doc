<?php
namespace Eighteentec\Blog\Block;

use Eighteentec\Blog\Model\BlogClient;
use Magento\Framework\View\Element\Template;

/**
 * Renders a single blog post.
 */
class Post extends Template
{
    use FormatsDate;

    /** @var BlogClient */
    private $client;
    /** @var array|null */
    private $post;

    /**
     * @param Template\Context $context
     * @param BlogClient $client
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        BlogClient $client,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->client = $client;
    }

    /**
     * Load the current post, resolved by its url key (with category) or legacy id param.
     *
     * @return array
     */
    public function getPost(): array
    {
        if ($this->post === null) {
            $key = (string)$this->getRequest()->getParam('key');
            if ($key !== '') {
                $catKey = (string)$this->getRequest()->getParam('cat_key');
                $this->post = $this->client->getPostByIdentifier($key, $catKey);
            } else {
                $id = (string)$this->getRequest()->getParam('id');
                $this->post = $id === '' ? [] : $this->client->getPost($id);
            }
        }
        return $this->post;
    }

    /**
     * URL of the blog listing, used by the "back to blog" link.
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('blog');
    }

    /**
     * Set meta tags + page title from the loaded post and build the breadcrumbs.
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        $post = $this->getPost();
        if (!empty($post)) {
            $pageConfig = $this->pageConfig;
            $heading = (string)($post['title'] ?? '');

            // Browser tab / SEO <title>: prefer meta_title, else the post title.
            $pageConfig->getTitle()->set($post['meta_title'] ?: ($heading ?: __('Blog')));

            // Visible H1 (page.main.title): always the post title, never meta_title,
            // which is often a long marketing/meta-description sentence.
            if ($heading !== '') {
                $titleBlock = $this->getLayout()->getBlock('page.main.title');
                if ($titleBlock) {
                    $titleBlock->setPageTitle($heading);
                }
            }

            if (!empty($post['meta_description'])) {
                $pageConfig->setDescription($post['meta_description']);
            }
            if (!empty($post['meta_keywords'])) {
                $pageConfig->setKeywords($post['meta_keywords']);
            }
        }
        $this->addBreadcrumbs($post);
        return parent::_prepareLayout();
    }

    /**
     * Populate the page breadcrumbs: Home / Blog / Category / Post.
     *
     * @param array $post
     * @return void
     */
    private function addBreadcrumbs(array $post): void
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
        $breadcrumbs->addCrumb('blog', [
            'label' => __('Blog'),
            'title' => __('Blog'),
            'link' => $this->getUrl('blog'),
        ]);

        $category = $this->getPostCategory($post);
        if (!empty($category['title']) && !empty($category['identifier'])) {
            $breadcrumbs->addCrumb('blog_category', [
                'label' => $category['title'],
                'title' => $category['title'],
                'link' => $this->getUrl('blog/' . $category['identifier']),
            ]);
        }

        if (!empty($post['title'])) {
            $breadcrumbs->addCrumb('blog_post', [
                'label' => $post['title'],
                'title' => $post['title'],
            ]);
        }
    }

    /**
     * Resolve the category to show in the breadcrumb.
     *
     * Prefers the category whose url key is in the current URL (cat_key), falling
     * back to the post's first category.
     *
     * @param array $post
     * @return array
     */
    private function getPostCategory(array $post): array
    {
        $categories = $post['categories'] ?? [];
        if (empty($categories)) {
            return [];
        }
        $catKey = (string)$this->getRequest()->getParam('cat_key');
        foreach ($categories as $category) {
            if (($category['identifier'] ?? '') === $catKey) {
                return $category;
            }
        }
        return $categories[0];
    }
}
