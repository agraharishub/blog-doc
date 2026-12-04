import { events } from '@dropins/tools/event-bus.js';
import { loadCSS } from '../../scripts/aem.js';
import {
  fetchCategories,
  fetchBlogWithCategories,
  resolveBlogId,
  formatDate,
  currentSlug,
  currentPostCategorySlug,
  listingPath,
  categoryPath,
  renderCategories,
  renderCategoriesSkeleton,
  renderSearch,
  shimmer,
  BLOG_TITLE,
} from '../commerce-blog/blog-shared.js';
import { decorateRelatedProducts } from './RelatedProducts.js';
import decorateComments from './BlogComments.js';

/**
 * Shimmer stand-in for the article, mirroring the real post's shape (round
 * featured image floated beside the copy, then the meta footer) so nothing
 * shifts when the post lands.
 * @param {Element} content The article container
 */
function renderDetailSkeleton(content) {
  content.innerHTML = '';
  content.setAttribute('aria-hidden', 'true');

  const body = document.createElement('div');
  body.className = 'commerce-blog-detail__body commerce-blog-detail__body--skeleton';

  const media = document.createElement('div');
  media.className = 'commerce-blog-detail__media';
  media.append(shimmer('commerce-blog-detail__shimmer-avatar'));

  // Two groups: the first sits beside the floated image (it establishes its own
  // block formatting context, so it can't run under it), the second clears it
  // and runs the full width — the same shape the real copy takes.
  const makeLines = (count, className) => {
    const lines = document.createElement('div');
    lines.className = className;
    for (let i = 0; i < count; i += 1) {
      const isLast = i === count - 1;
      lines.append(shimmer(`commerce-blog-detail__shimmer-line${isLast ? ' commerce-blog-detail__shimmer-line--short' : ''}`));
    }
    return lines;
  };

  const meta = document.createElement('div');
  meta.className = 'commerce-blog-detail__meta';
  meta.append(shimmer('commerce-blog-detail__shimmer-meta'));

  body.append(
    media,
    makeLines(6, 'commerce-blog-detail__shimmer-lines'),
    makeLines(4, 'commerce-blog-detail__shimmer-lines commerce-blog-detail__shimmer-lines--full'),
  );
  content.append(body, meta);
}

function renderCategoriesInto(catNav, categories) {
  const totalAll = categories.reduce((sum, c) => sum + (c.blog_count || 0), 0);
  renderCategories(catNav, categories, totalAll, null, (category) => {
    window.location.assign(category ? categoryPath(category.identifier) : listingPath());
  });
}

// Fallback path only (post-not-found / fetch error) — the happy path gets
// categories bundled into fetchBlogWithCategories instead of a separate call.
function loadCategoriesFallback(catNav) {
  fetchCategories()
    .then((categories) => renderCategoriesInto(catNav, categories))
    .catch((err) => {
      // eslint-disable-next-line no-console
      console.error('commerce-blog-detail: failed to load categories', err);
      // Drop the placeholder rows rather than shimmering forever.
      catNav.innerHTML = '';
    });
}

function renderMeta(post) {
  const meta = document.createElement('div');
  meta.className = 'commerce-blog-detail__meta';

  const cats = (post.categories || [])
    .map((c) => `<a class="commerce-blog-detail__cat" href="${categoryPath(c.identifier)}">${c.title}</a>`)
    .join('<span class="commerce-blog-detail__cat-sep">,</span> ');

  const parts = [];
  if (cats) parts.push(`<span class="commerce-blog-detail__published"><strong>Published in</strong> ${cats}</span>`);
  if (post.publish_time) {
    parts.push(`<span class="commerce-blog-detail__date"><strong>on</strong> <time datetime="${post.publish_time}">${formatDate(post.publish_time)}</time></span>`);
  }
  if (post.author?.name) parts.push(`<span class="commerce-blog-detail__author"><strong>By</strong> ${post.author.name}</span>`);

  meta.innerHTML = parts.join('<span class="commerce-blog-detail__meta-sep">|</span> ');
  return meta;
}

// Split out from decorate() so the slow part (the post fetch, ~5-10s on this
// endpoint) isn't something decorate() itself awaits. EDS's loadSection()
// keeps the whole section `display: none` until every block's decorate()
// promise resolves — if this awaited the fetch inline, the skeleton rendered
// by decorate() would sit invisible for that entire wait instead of showing
// as a loading state, which is the point of rendering it up front.
async function loadPost(block, title, content, catNav) {
  // Main content: resolve the slug to a blog and render it. Categories are
  // fetched together with the post (fetchBlogWithCategories) rather than as
  // their own eager call — this endpoint serves requests serially rather
  // than concurrently, so two separate calls cost roughly the sum of both,
  // not the max; bundling them saves one full round trip on every load.
  try {
    const id = await resolveBlogId(currentSlug());

    if (!id) {
      loadCategoriesFallback(catNav);
      title.removeAttribute('aria-busy');
      content.removeAttribute('aria-busy');
      title.textContent = 'Post not found';
      content.innerHTML = `<p class="commerce-blog-detail__error">We couldn’t find that post. <a href="${listingPath()}">Back to ${BLOG_TITLE}</a>.</p>`;
      return;
    }

    const { post, categories } = await fetchBlogWithCategories(id);
    renderCategoriesInto(catNav, categories);

    title.removeAttribute('aria-busy');
    content.removeAttribute('aria-busy');
    content.removeAttribute('aria-hidden');
    content.innerHTML = '';

    if (!post) {
      title.textContent = 'Post not found';
      content.innerHTML = `<p class="commerce-blog-detail__error">We couldn’t find that post. <a href="${listingPath()}">Back to ${BLOG_TITLE}</a>.</p>`;
      return;
    }

    title.textContent = post.title || '';
    document.title = post.title || BLOG_TITLE;

    // The breadcrumb renders above this block off the url slugs; hand it the
    // real titles so it doesn't have to query this endpoint itself. The url
    // category is the post's primary one (see blogPath), but match it anyway in
    // case the post was reached through one of its other categories.
    const cats = post.categories || [];
    const urlCategory = currentPostCategorySlug();
    const category = (urlCategory && cats.find((c) => c.identifier === urlCategory)) || cats[0];
    events.emit('blog/breadcrumb', { category: category?.title || '', post: post.title || '' });

    const body = document.createElement('div');
    body.className = 'commerce-blog-detail__body';
    // `content` is the full Page Builder HTML; `display_content` is only a
    // 400-char teaser, so prefer content and fall back if it's missing.
    body.innerHTML = post.content || post.display_content || '';

    // Featured image floated beside the intro copy.
    if (post.featured_img) {
      const figure = document.createElement('figure');
      figure.className = 'commerce-blog-detail__media';
      figure.innerHTML = `<img src="${post.featured_img}" alt="${post.featured_img_alt || post.title || ''}" loading="lazy" />`;
      body.prepend(figure);
    }

    const relatedProducts = document.createElement('div');
    relatedProducts.className = 'commerce-blog-detail__related-products';
    relatedProducts.hidden = true;

    const comments = document.createElement('section');
    comments.className = 'commerce-blog-comments';
    comments.setAttribute('aria-label', 'Comments');

    content.append(body, renderMeta(post), comments);
    decorateComments(comments, post);
    // Optional: [SKU] shortcodes in the post body become product cards. Needs
    // the product-picks block; without it the import fails and is ignored.
    import('./ProductShortcodes.js')
      .then(({ default: decorateProductShortcodes }) => decorateProductShortcodes(body))
      .catch(() => {});
    // Below the whole sidebar + post layout, as a full-width band, not
    // inside the post column.
    block.querySelector(':scope > .commerce-blog-detail__related-products')?.remove();
    block.append(relatedProducts);
    decorateRelatedProducts(relatedProducts, post);
  } catch (err) {
    // eslint-disable-next-line no-console
    console.error('commerce-blog-detail: failed to load post', err);
    loadCategoriesFallback(catNav);
    title.removeAttribute('aria-busy');
    content.removeAttribute('aria-busy');
    content.removeAttribute('aria-hidden');
    title.textContent = BLOG_TITLE;
    content.innerHTML = '<p class="commerce-blog-detail__error">Sorry, we couldn’t load this post right now.</p>';
  }
}

export default async function decorate(block) {
  // Ensure styles are present even when loaded via the synthetic-route path.
  // commerce-blog.css carries the shared sidebar/search/category styles.
  const base = window.hlx?.codeBasePath || '';
  loadCSS(`${base}/blocks/commerce-blog/commerce-blog.css`);
  loadCSS(`${base}/blocks/commerce-blog-detail/commerce-blog-detail.css`);

  block.textContent = '';
  block.classList.add('commerce-blog-detail');

  const title = document.createElement('h1');
  title.className = 'commerce-blog-detail__title';
  title.setAttribute('aria-busy', 'true');
  title.append(shimmer('commerce-blog-detail__shimmer-title'));

  // Two-column layout: search + categories sidebar | post content.
  const layout = document.createElement('div');
  layout.className = 'commerce-blog-detail__layout';

  const sidebar = document.createElement('aside');
  sidebar.className = 'commerce-blog-sidebar';

  const search = document.createElement('div');
  search.className = 'commerce-blog-sidebar__search';

  const catNav = document.createElement('nav');
  catNav.className = 'commerce-blog-sidebar__categories';
  catNav.setAttribute('aria-label', 'Blog categories');

  sidebar.append(search, catNav);

  const content = document.createElement('article');
  content.className = 'commerce-blog-detail__content';
  content.setAttribute('aria-busy', 'true');

  layout.append(sidebar, content);
  block.append(title, layout);

  renderDetailSkeleton(content);

  // Sidebar: search box + categories (clicking a category opens its landing page).
  renderSearch(search, '');
  renderCategoriesSkeleton(catNav);

  // decorate() returns as soon as the skeleton above is in place, instead of
  // awaiting loadPost() — see loadPost's comment for why: EDS won't reveal
  // this block's section until decorate() resolves, so awaiting the slow
  // fetch here would keep the skeleton hidden instead of showing it.
  loadPost(block, title, content, catNav).catch((err) => {
    // eslint-disable-next-line no-console
    console.error('commerce-blog-detail: unhandled error loading post', err);
  });

  return block;
}
