<?php
namespace Eighteentec\Blog\Cron;

use Eighteentec\Blog\Model\BlogClient;
use Eighteentec\Blog\Model\Config;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Fills the blog cache ahead of shoppers, so even the first visit to a page does not wait for
 * the App Builder endpoint: the blog listing, every category listing, the sidebar categories
 * and every enabled post.
 *
 * Only missing entries are fetched. Entries that exist but are stale are refreshed by the
 * shoppers' own visits, after their page has been sent (see BlogClient::query()).
 */
class WarmCache
{
    /** @var BlogClient */
    private $client;
    /** @var Config */
    private $config;
    /** @var StoreManagerInterface */
    private $storeManager;
    /** @var LoggerInterface */
    private $logger;

    /**
     * @param BlogClient $client
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        BlogClient $client,
        Config $config,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger
    ) {
        $this->client = $client;
        $this->config = $config;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        $this->client->setRefreshStale(false);
        $current = $this->storeManager->getStore()->getId();
        $warmed = [];
        try {
            foreach ($this->storeManager->getStores() as $store) {
                $storeId = (int)$store->getId();
                $endpoint = $this->config->getEndpoint($storeId);
                if (!$this->config->isEnabled($storeId) || $endpoint === ''
                    || $this->config->getCacheLifetime($storeId) <= 0) {
                    continue;
                }
                // Stores sharing an endpoint and page size share their cache entries.
                $signature = $endpoint . '|' . $this->config->getPageSize($storeId);
                if (isset($warmed[$signature])) {
                    continue;
                }
                $warmed[$signature] = true;
                $this->storeManager->setCurrentStore($storeId);
                $this->warmStore($this->config->getPageSize($storeId));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Eighteentec_Blog: cache warm-up failed: ' . $e->getMessage());
        } finally {
            $this->storeManager->setCurrentStore($current);
            $this->client->setRefreshStale(true);
        }
    }

    /**
     * @param int $pageSize
     * @return void
     */
    private function warmStore(int $pageSize): void
    {
        $this->client->getPosts(1, $pageSize);
        foreach ($this->client->getCategories() as $category) {
            if (!empty($category['id'])) {
                $this->client->getPosts(1, $pageSize, ['category_id' => (string)$category['id']]);
            }
        }
        foreach ($this->client->getPostIdentifiers() as $identifier) {
            $this->client->getPostByIdentifier($identifier);
        }
    }
}
