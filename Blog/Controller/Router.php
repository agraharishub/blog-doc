<?php
namespace Eighteentec\Blog\Controller;

use Eighteentec\Blog\Model\Config;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\UrlInterface;

/**
 * Maps clean blog URLs onto the blog controllers:
 *   /blog                       -> blog/index/index   (handled by standard router)
 *   /blog/{categoryIdentifier}  -> blog/index/index    + param cat_key
 *   /blog/{categoryIdentifier}/{postIdentifier} -> blog/post/view + params cat_key, key
 *
 * Identifiers (url keys) are resolved to ids by the blocks via GraphQL.
 */
class Router implements RouterInterface
{
    /** Controller path segments owned by the standard router (must not be treated as a category). */
    private const RESERVED = ['index', 'post', 'comment'];

    /** @var ActionFactory */
    private $actionFactory;
    /** @var Config */
    private $config;

    /**
     * @param ActionFactory $actionFactory
     * @param Config $config
     */
    public function __construct(ActionFactory $actionFactory, Config $config)
    {
        $this->actionFactory = $actionFactory;
        $this->config = $config;
    }

    /**
     * Match a clean blog URL and dispatch the matching blog controller action.
     *
     * @param RequestInterface $request
     * @return \Magento\Framework\App\ActionInterface|null
     */
    public function match(RequestInterface $request)
    {
        if (!$this->config->isEnabled()) {
            return null;
        }

        $path = trim($request->getPathInfo(), '/');
        if ($path === '') {
            return null;
        }

        $parts = explode('/', $path);
        if ($parts[0] !== 'blog') {
            return null;
        }

        $segments = array_slice($parts, 1);

        // Live comments JSON: /blog/comment/load. Dispatched here rather than by the standard
        // router so it works without regenerating the compiled action list (setup:di:compile).
        if ($segments === ['comment', 'load']) {
            $request->setRouteName('blog')->setModuleName('blog');
            $request->setControllerName('comment')->setActionName('load');
            return $this->actionFactory->create(\Eighteentec\Blog\Controller\Comment\Load::class);
        }

        // Nothing after /blog, or a literal controller route -> let the standard router handle it.
        if (count($segments) === 0 || in_array($segments[0], self::RESERVED, true)) {
            return null;
        }

        // Set the route name as well as the module name: the page layout handle and
        // title are built from getFullActionName() (routeName_controller_action), so
        // without the route name the handle would be "_index_index" and the blog
        // layout/block would never be applied.
        $request->setRouteName('blog');
        $request->setModuleName('blog');
        // Keep the pretty path for pager/mode links built with _use_rewrite.
        $request->setAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS, $path);

        // Return the target action directly (not a Forward) so the request is
        // dispatched once — a Forward would re-route on the unchanged path and loop.
        if (count($segments) === 1) {
            // Category listing: /blog/{categoryIdentifier}
            $request->setControllerName('index')->setActionName('index');
            $request->setParam('cat_key', $segments[0]);
            return $this->actionFactory->create(\Eighteentec\Blog\Controller\Index\Index::class);
        }

        // Post detail: /blog/{categoryIdentifier}/{postIdentifier}
        $request->setControllerName('post')->setActionName('view');
        $request->setParam('cat_key', $segments[0]);
        $request->setParam('key', $segments[1]);
        return $this->actionFactory->create(\Eighteentec\Blog\Controller\Post\View::class);
    }
}
