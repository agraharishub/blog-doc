<?php
namespace Eighteentec\Blog\Controller\Index;

use Eighteentec\Blog\Model\Config;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Result\PageFactory;

/**
 * Blog listing page: /appblog
 */
class Index implements HttpGetActionInterface
{
    /** @var PageFactory */
    private $resultPageFactory;
    /** @var ResultFactory */
    private $resultFactory;
    /** @var Config */
    private $config;

    /**
     * @param PageFactory $resultPageFactory
     * @param ResultFactory $resultFactory
     * @param Config $config
     */
    public function __construct(
        PageFactory $resultPageFactory,
        ResultFactory $resultFactory,
        Config $config
    ) {
        $this->resultPageFactory = $resultPageFactory;
        $this->resultFactory = $resultFactory;
        $this->config = $config;
    }

    /**
     * Render the blog listing page, or forward to noroute when disabled.
     *
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        if (!$this->config->isEnabled()) {
            $forward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);
            return $forward->forward('noroute');
        }

        $page = $this->resultPageFactory->create();
        $page->getConfig()->setPageLayout($this->config->getListLayout());
        $page->getConfig()->getTitle()->set(__('Blog'));
        return $page;
    }
}
