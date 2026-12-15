<?php
namespace Eighteentec\Blog\Api;

/**
 * Lets the App Builder blog app clear the storefront's cached blog data after a change,
 * so new, edited and deleted posts show at once (REST: POST /V1/eighteentec-blog/cache/clean).
 *
 * @api
 */
interface CacheManagementInterface
{
    /**
     * Clear every cached blog response (cache tag EIGHTEENTEC_BLOG).
     *
     * @return bool
     */
    public function clean();
}
