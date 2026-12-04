<?php
namespace Eighteentec\Blog\Model\Config\Source;

use Magento\Framework\Option\ArrayInterface;

/**
 * Page layout options for the blog list and post pages.
 */
class Layout implements ArrayInterface
{
    /**
     * Option list for a layout select field.
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '1column', 'label' => __('1 column')],
            ['value' => '2columns-left', 'label' => __('2 columns (with sidebar)')],
        ];
    }
}
