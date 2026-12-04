<?php
namespace Eighteentec\Blog\Controller\Post;

use Eighteentec\Blog\Model\Config;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Result\PageFactory;

/**
 * Single blog post page: /appblog/post/view/id/{id}
 */
class View implements HttpGetActionInterface
{
    /** @var PageFactory */
    private $resultPageFactory;
    /** @var ResultFactory */
    private $resultFactory;
    /** @var RequestInterface */
    private $request;
    /** @var Config */
    private $config;

    /**
     * @param PageFactory $resultPageFactory
     * @param ResultFactory $resultFactory
     * @param RequestInterface $request
     * @param Config $config
     */
    public function __construct(
        PageFactory $resultPageFactory,
        ResultFactory $resultFactory,
        RequestInterface $request,
        Config $config
    ) {
        $this->resultPageFactory = $resultPageFactory;
        $this->resultFactory = $resultFactory;
        $this->request = $request;
        $this->config = $config;
    }

    /**
     * Render the single post page, or forward to noroute when disabled or unidentified.
     *
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $key = (string)$this->request->getParam('key');
        $id = (string)$this->request->getParam('id');
        if (!$this->config->isEnabled() || ($key === '' && $id === '')) {
            $forward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);
            return $forward->forward('noroute');
        }

        $page = $this->resultPageFactory->create();
        $page->getConfig()->setPageLayout($this->config->getPostLayout());
        return $page;
    }
}
