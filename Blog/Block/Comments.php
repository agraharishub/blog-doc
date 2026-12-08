<?php
namespace Eighteentec\Blog\Block;

use Eighteentec\Blog\Model\BlogClient;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;

/**
 * Renders the approved comments for a post and the "leave a comment" form.
 *
 * The owning post id is provided by the parent post block via setPostId().
 */
class Comments extends Template
{
    use FormatsDate;

    /** @var BlogClient */
    private $client;
    /** @var FormKey */
    private $formKey;
    /** @var array|null */
    private $result;

    /**
     * @param Template\Context $context
     * @param BlogClient $client
     * @param FormKey $formKey
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        BlogClient $client,
        FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->client = $client;
        $this->formKey = $formKey;
    }

    /**
     * Id of the post the comments belong to (set by the parent block).
     *
     * @return string
     */
    public function getPostId(): string
    {
        return (string)$this->getData('post_id');
    }

    /**
     * Approved comments for the current post (cached for the request).
     *
     * @return array[]
     */
    public function getComments(): array
    {
        return $this->getResult()['items'] ?? [];
    }

    /**
     * Number of approved comments.
     *
     * @return int
     */
    public function getCommentCount(): int
    {
        return (int)($this->getResult()['total_count'] ?? 0);
    }

    /**
     * Form key for the comment submission form.
     *
     * @return string
     */
    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * Action URL of the comment submission controller.
     *
     * @return string
     */
    public function getFormAction(): string
    {
        return $this->getUrl('blog/comment/post');
    }

    /**
     * URL of the live comments endpoint for the current post (called by the browser).
     *
     * @return string
     */
    public function getLoadUrl(): string
    {
        return $this->getUrl('blog/comment/load', ['_query' => ['post_id' => $this->getPostId()]]);
    }

    /**
     * CommentList payload for the current post (cached for the request).
     *
     * @return array
     */
    private function getResult(): array
    {
        if ($this->result === null) {
            $postId = $this->getPostId();
            $this->result = $postId === ''
                ? ['items' => [], 'total_count' => 0]
                : $this->client->getComments($postId);
        }
        return $this->result;
    }
}
