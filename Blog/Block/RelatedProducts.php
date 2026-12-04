<?php
namespace Eighteentec\Blog\Block;

use Eighteentec\Blog\Model\Config as BlogConfig;
use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product\Attribute\Source\Status as ProductStatus;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

/**
 * Resolves a blog post's related products (referenced by SKU in the App Builder data)
 * against the Magento catalog and exposes them for the post-detail carousel.
 *
 * The related SKU list is provided by the parent post block via setRelated().
 */
class RelatedProducts extends AbstractProduct
{
    /** @var CollectionFactory */
    private $collectionFactory;
    /** @var CatalogConfig */
    private $catalogConfig;
    /** @var Visibility */
    private $productVisibility;
    /** @var BlogConfig */
    private $blogConfig;
    /** @var array|null */
    private $products;

    /**
     * @param Context $context
     * @param CollectionFactory $collectionFactory
     * @param CatalogConfig $catalogConfig
     * @param Visibility $productVisibility
     * @param BlogConfig $blogConfig
     * @param array $data
     */
    public function __construct(
        Context $context,
        CollectionFactory $collectionFactory,
        CatalogConfig $catalogConfig,
        Visibility $productVisibility,
        BlogConfig $blogConfig,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->collectionFactory = $collectionFactory;
        $this->catalogConfig = $catalogConfig;
        $this->productVisibility = $productVisibility;
        $this->blogConfig = $blogConfig;
    }

    /**
     * Resolved, visible catalog products for the post's related SKUs (input order preserved).
     *
     * @return \Magento\Catalog\Model\Product[]
     */
    public function getProducts(): array
    {
        if ($this->products === null) {
            // Honour the admin "Show Related Products" toggle.
            $this->products = $this->blogConfig->isRelatedProductsEnabled() ? $this->loadProducts() : [];
        }
        return $this->products;
    }

    /**
     * Whether there is at least one related product to display.
     *
     * @return bool
     */
    public function hasProducts(): bool
    {
        return !empty($this->getProducts());
    }

    /**
     * SKUs referenced by the post, cleaned of empties and malformed entries.
     *
     * @return string[]
     */
    private function getSkus(): array
    {
        $related = $this->getData('related');
        if (!is_array($related)) {
            return [];
        }
        $skus = [];
        foreach ($related as $row) {
            $sku = trim((string)($row['sku'] ?? ''));
            // Some posts carry corrupt entries (e.g. "[8", "14179]") from a stringified
            // array; skip anything with brackets and de-duplicate while keeping order.
            if ($sku === '' || strpbrk($sku, '[]') !== false || in_array($sku, $skus, true)) {
                continue;
            }
            $skus[] = $sku;
        }
        return $skus;
    }

    /**
     * Load enabled, store-visible products for the related SKUs, ordered like the SKU list.
     *
     * @return \Magento\Catalog\Model\Product[]
     */
    private function loadProducts(): array
    {
        $skus = $this->getSkus();
        if (empty($skus)) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect($this->catalogConfig->getProductAttributes())
            ->addAttributeToFilter('sku', ['in' => $skus])
            ->addAttributeToFilter('status', ProductStatus::STATUS_ENABLED)
            ->setVisibility($this->productVisibility->getVisibleInCatalogIds())
            ->addStoreFilter()
            ->addPriceData()
            ->addUrlRewrite();

        $bySku = [];
        foreach ($collection as $product) {
            $bySku[$product->getSku()] = $product;
        }

        // Preserve the order in which the post listed the SKUs.
        $ordered = [];
        foreach ($skus as $sku) {
            if (isset($bySku[$sku])) {
                $ordered[] = $bySku[$sku];
            }
        }
        return $ordered;
    }
}
