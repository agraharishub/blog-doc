<?php
namespace Eighteentec\Blog\Controller\Comment;

use Eighteentec\Blog\Model\BlogClient;
use Eighteentec\Blog\Model\Config;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Handles blog comment submissions: /blog/comment/post (POST).
 *
 * Stores the comment via the App Builder mutation (created as pending) and
 * redirects back to the originating post with a status message.
 */
class Post implements HttpPostActionInterface
{
    /** @var RequestInterface */
    private $request;
    /** @var ResultFactory */
    private $resultFactory;
    /** @var ManagerInterface */
    private $messageManager;
    /** @var BlogClient */
    private $client;
    /** @var Config */
    private $config;
    /** @var LoggerInterface */
    private $logger;

    /**
     * @param RequestInterface $request
     * @param ResultFactory $resultFactory
     * @param ManagerInterface $messageManager
     * @param BlogClient $client
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        RequestInterface $request,
        ResultFactory $resultFactory,
        ManagerInterface $messageManager,
        BlogClient $client,
        Config $config,
        LoggerInterface $logger
    ) {
        $this->request = $request;
        $this->resultFactory = $resultFactory;
        $this->messageManager = $messageManager;
        $this->client = $client;
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Validate and store the submitted comment, then redirect back.
     *
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setRefererUrl();

        if (!$this->config->isEnabled()) {
            return $redirect;
        }

        $postId = trim((string)$this->request->getParam('post_id'));
        $nickname = trim((string)$this->request->getParam('author_nickname'));
        $email = trim((string)$this->request->getParam('author_email'));
        $text = trim((string)$this->request->getParam('text'));

        if ($postId === '' || $nickname === '' || $text === '') {
            $this->messageManager->addErrorMessage(__('Please provide your name and a comment.'));
            return $redirect;
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->messageManager->addErrorMessage(__('Please enter a valid email address.'));
            return $redirect;
        }

        $input = [
            'post_id' => $postId,
            'author_nickname' => $nickname,
            'text' => $text,
        ];
        if ($email !== '') {
            $input['author_email'] = $email;
        }

        try {
            $comment = $this->client->addComment($input);
            if (!empty($comment['id'])) {
                $this->messageManager->addSuccessMessage(
                    __('Thank you! Your comment has been submitted and is awaiting moderation.')
                );
            } else {
                $this->messageManager->addErrorMessage(
                    __('Sorry, your comment could not be submitted. Please try again later.')
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('Eighteentec_Blog: comment submission failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(
                __('Sorry, your comment could not be submitted. Please try again later.')
            );
        }

        return $redirect;
    }
}
