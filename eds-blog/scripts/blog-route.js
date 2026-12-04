/**
 * Client-side routing for the blog.
 *
 * Blog pages have no documents in the content source: /blog, /blog/<category>
 * and /blog/<category>/<slug> are served the site's 404.html, and this module
 * swaps the error content for the right blog block before the page is
 * decorated. Call applyBlogRoute(main) in loadEager() before decorateMain().
 */
import { BLOG_BASE, BLOG_TITLE } from '../blocks/commerce-blog/blog-shared.js';

const PAGE_SIZE = 12;

/**
 * Number of path segments after the blog base, or -1 if the path isn't a blog
 * path. e.g. /blog -> 0, /blog/news -> 1, /blog/news/my-first-post -> 2.
 * A store prefix in front of the base (/us/blog) is allowed.
 * @param {string} path
 * @returns {number}
 */
export function blogDepth(path) {
  const m = path.match(new RegExp(`/${BLOG_BASE}(/.*)?$`));
  if (!m) return -1;
  const rest = (m[1] || '').replace(/^\/|\/$/g, '');
  return rest ? rest.split('/').length : 0;
}

function listingSection() {
  return `<div>
    <h1>${BLOG_TITLE}</h1>
    <div class="commerce-blog"><div><div>page-size</div><div>${PAGE_SIZE}</div></div></div>
  </div>`;
}

function detailSection() {
  return '<div><div class="commerce-blog-detail"></div></div>';
}

/**
 * Rewrites <main> to hold the blog block when the current url is a blog url
 * and the server answered with 404.html.
 * @param {Element} main
 * @returns {boolean} true when the page was turned into a blog page
 */
export function applyBlogRoute(main) {
  const depth = blogDepth(window.location.pathname);
  if (depth < 0 || depth > 2) return false;
  // An authored page at the same path wins over the generated one.
  if (!window.isErrorPage && !main.classList.contains('error')) return false;

  main.classList.remove('error');
  main.innerHTML = depth === 2 ? detailSection() : listingSection();
  document.title = BLOG_TITLE;
  window.isErrorPage = false;
  window.errorCode = undefined;
  return true;
}
