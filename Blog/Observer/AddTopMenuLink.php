<?php
namespace Eighteentec\Blog\Observer;

use Eighteentec\Blog\Model\Config;
use Magento\Framework\Data\Tree\Node;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\UrlInterface;

/**
 * Adds a "Blog" entry to the main top navigation menu.
 */
class AddTopMenuLink implements ObserverInterface
{
    /** @var UrlInterface */
    private $url;
    /** @var Config */
    private $config;

    /**
     * @param UrlInterface $url
     * @param Config $config
     */
    public function __construct(UrlInterface $url, Config $config)
    {
        $this->url = $url;
        $this->config = $config;
    }

    /**
     * Append the "Blog" node to the top navigation menu.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        $menu = $observer->getEvent()->getMenu();
        $tree = $menu->getTree();

        $node = new Node(
            [
                'name' => __('Blog'),
                'id' => 'eighteentech-blog',
                'url' => $this->url->getUrl('blog'),
                'has_active' => false,
                'is_active' => false,
            ],
            'id',
            $tree,
            $menu
        );

        $menu->addChild($node);
    }
}
