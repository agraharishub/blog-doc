<?php
namespace Eighteentec\Blog\Model;

use Magento\Framework\Data\Collection;

/**
 * Lightweight collection whose size is the GraphQL total_count, so the
 * standard Magento pager (Magento\Theme\Block\Html\Pager) can paginate
 * data that does not come from a Magento ORM collection.
 */
class PostCollection extends Collection
{
    /** @var int */
    private $totalCount = 0;

    /**
     * Set the remote total used as the collection size.
     *
     * @param int $count
     * @return $this
     */
    public function setTotalCount(int $count): self
    {
        $this->totalCount = $count;
        return $this;
    }

    /**
     * The pager relies on getSize()/getLastPageNum(); return the remote total.
     *
     * @return int
     */
    public function getSize()
    {
        return $this->totalCount;
    }
}
