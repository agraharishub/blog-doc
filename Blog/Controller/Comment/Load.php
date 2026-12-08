<?php
namespace Eighteentec\Blog\Controller\Comment;

use Eighteentec\Blog\Block\FormatsDate;
use Eighteentec\Blog\Model\BlogClient;
use Eighteentec\Blog\Model\Config;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Live approved comments of a post, as JSON: /blog/comment/load?post_id={id} (GET).
 *
 * Called by the post page after it has rendered, so the page itself never waits for the
 * App Builder action, yet a comment appears as soon as it is approved. The live result also
 * refreshes the cached list that the next page render uses.
 */
class Load implements HttpGetActionInterface
{
    use FormatsDate;

    /** @var RequestInterface */
    private $request;
    /** @var JsonFactory */
    private $jsonFactory;
    /** @var BlogClient */
    private $client;
    /** @var Config */
    private $config;

    /**
     * @param RequestInterface $request
     * @param JsonFactory $jsonFactory
     * @param BlogClient $client
     * @param Config $config
     */
    public function __construct(
        RequestInterface $request,
        JsonFactory $jsonFactory,
        BlogClient $client,
        Config $config
    ) {
        $this->request = $request;
        $this->jsonFactory = $jsonFactory;
        $this->client = $client;
        $this->config = $config;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);

        $postId = trim((string)$this->request->getParam('post_id'));
        if (!$this->config->isEnabled() || $postId === '') {
            return $result->setData(['ok' => false]);
        }

        $list = $this->client->getComments($postId, 1, 100, true);
        $items = [];
        foreach ($list['items'] ?? [] as $comment) {
            $items[] = [
                'author' => (string)($comment['author_nickname'] ?? ''),
                'date' => $this->formatBlogDate($comment['created_at'] ?? ''),
                'text' => (string)($comment['text'] ?? ''),
            ];
        }
        return $result->setData([
            'ok' => isset($list['items']),
            'total_count' => (int)($list['total_count'] ?? count($items)),
            'items' => $items,
        ]);
    }
}
