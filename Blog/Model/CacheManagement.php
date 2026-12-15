<?php
namespace Eighteentec\Blog\Model;

use Eighteentec\Blog\Api\CacheManagementInterface;
use Magento\Framework\App\CacheInterface;

/**
 * Clears only the blog's own cache entries; the rest of the Magento cache is untouched.
 */
class CacheManagement implements CacheManagementInterface
{
    /** @var CacheInterface */
    private $cache;

    /**
     * @param CacheInterface $cache
     */
    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * @inheritdoc
     */
    public function clean()
    {
        $this->cache->clean([BlogClient::CACHE_TAG]);
        return true;
    }
}
