import { events } from '@dropins/tools/event-bus.js';
import { readBlockConfig, loadCSS } from '../../scripts/aem.js';
import {
  fetchBlogs,
  searchBlogs,
  fetchBlogsByCategory,
  fetchCategories,
  cacheSlugIds,
  formatDate,
  excerpt,
  blogPath,
  categoryPath,
  currentCategorySlug,
  listingPath,
  renderCategories,
  renderCategoriesSkeleton,
  renderCategoryBar,
  renderSearch,
  shimmer,
  BLOG_TITLE,
} from './blog-shared.js';

const DEFAULT_PAGE_SIZE = 12;

/**
 * A shimmer stand-in for a blog card, mirroring the real card's shape so the
 * grid doesn't jump when the posts arrive.
 * @returns {HTMLElement}
 */
function renderCardSkeleton() {
  const article = document.createElement('article');
  article.className = 'commerce-blog-card commerce-blog-card--skeleton';
  article.setAttribute('aria-hidden', 'true');

  const media = shimmer('commerce-blog-shimmer--media');

  const body = document.createElement('div');
  body.className = 'commerce-blog-card__body';
  body.append(
    shimmer('commerce-blog-shimmer--eyebrow'),
    shimmer('commerce-blog-shimmer--title'),
    shimmer('commerce-blog-shimmer--text'),
    shimmer('commerce-blog-shimmer--text'),
    shimmer('commerce-blog-shimmer--text commerce-blog-shimmer--short'),
    shimmer('commerce-blog-shimmer--meta'),
    shimmer('commerce-blog-shimmer--button'),
  );

  article.append(media, body);
  return article;
}

/**
 * Fill the list with card skeletons. Cleared by the next render.
 * @param {Element} list The list container
 * @param {number} count How many placeholders to show
 */
function renderListSkeleton(list, count) {
  list.innerHTML = '';
  for (let i = 0; i < count; i += 1) list.append(renderCardSkeleton());
}

/**
 * Shimmer chips standing in for the top category bar.
 * @param {Element} bar The category bar container
 * @param {number} count How many placeholders to show
 */
function renderCategoryBarSkeleton(bar, count = 6) {
  bar.innerHTML = '';
  for (let i = 0; i < count; i += 1) bar.append(shimmer('commerce-blog-shimmer--chip'));
}

function renderCard(post) {
  const article = document.createElement('article');
  article.className = 'commerce-blog-card';
  article.dataset.blogId = post.id;

  const url = blogPath(post);
  const categoryLinks = (post.categories || [])
    .map((c) => `<a class="commerce-blog-card__cat" href="${categoryPath(c.identifier)}">${c.title}</a>`)
    .join('');

  const meta = [
    post.publish_time
      ? `<time class="commerce-blog-card__date" datetime="${post.publish_time}">${formatDate(post.publish_time)}</time>`
      : '',
    post.author?.name ? `<span class="commerce-blog-card__author">${post.author.name}</span>` : '',
  ].filter(Boolean).join('<span class="commerce-blog-card__meta-sep" aria-hidden="true">·</span>');

  // Cards without artwork still get a media block, so every row lines up.
  article.innerHTML = `
    <a class="commerce-blog-card__media${post.featured_img ? '' : ' commerce-blog-card__media--empty'}" href="${url}" tabindex="-1" aria-hidden="true">
      ${post.featured_img ? `<img src="${post.featured_img}" alt="" loading="lazy" />` : ''}
    </a>
    <div class="commerce-blog-card__body">
      ${categoryLinks ? `<div class="commerce-blog-card__cats">${categoryLinks}</div>` : ''}
      <h2 class="commerce-blog-card__title">
        <a href="${url}">${post.title || ''}</a>
      </h2>
      <p class="commerce-blog-card__excerpt">${excerpt(post.display_content)}</p>
      <a class="commerce-blog-card__more" href="${url}">
        Read more<span class="commerce-blog-card__more-arrow" aria-hidden="true">→</span>
      </a>
      ${meta ? `<div class="commerce-blog-card__meta">${meta}</div>` : ''}
    </div>
  `;

  // A post can point at artwork that no longer exists; fall back to the same
  // placeholder an image-less post gets rather than showing a broken image.
  const img = article.querySelector('.commerce-blog-card__media img');
  if (img) {
    img.addEventListener('error', () => {
      img.remove();
      article.querySelector('.commerce-blog-card__media')?.classList.add('commerce-blog-card__media--empty');
    }, { once: true });
  }

  return article;
}

/**
 * Build a windowed list of page tokens, e.g. [1, '…', 4, 5, 6, '…', 42].
 */
function pageWindow(page, totalPages, span = 5) {
  if (totalPages <= span + 2) {
    return Array.from({ length: totalPages }, (_, i) => i + 1);
  }
  const half = Math.floor(span / 2);
  let start = Math.max(2, page - half);
  let end = Math.min(totalPages - 1, page + half);
  if (page - half < 2) end = Math.min(totalPages - 1, span);
  if (page + half > totalPages - 1) start = Math.max(2, totalPages - span + 1);

  const tokens = [1];
  if (start > 2) tokens.push('…');
  for (let p = start; p <= end; p += 1) tokens.push(p);
  if (end < totalPages - 1) tokens.push('…');
  tokens.push(totalPages);
  return tokens;
}

function renderPagination(container, info, onNavigate) {
  const {
    page, totalPages, totalCount, pageSize,
  } = info;
  container.innerHTML = '';
  if (!totalCount) return;

  const pages = document.createElement('div');
  pages.className = 'commerce-blog-pagination__pages';

  const makeBtn = (label, target, { active = false, disabled = false, cls = '' } = {}) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `commerce-blog-pagination__btn ${cls}`.trim();
    btn.textContent = label;
    if (active) btn.setAttribute('aria-current', 'page');
    if (disabled) btn.disabled = true;
    else btn.addEventListener('click', () => onNavigate(target));
    return btn;
  };

  if (totalPages > 1) {
    pageWindow(page, totalPages).forEach((token) => {
      if (token === '…') {
        const span = document.createElement('span');
        span.className = 'commerce-blog-pagination__ellipsis';
        span.textContent = '…';
        pages.append(span);
      } else {
        pages.append(makeBtn(String(token), token, { active: token === page }));
      }
    });

    pages.append(makeBtn('›', page + 1, {
      disabled: page >= totalPages,
      cls: 'commerce-blog-pagination__nav',
    }));
  }

  const from = (page - 1) * pageSize + 1;
  const to = Math.min(page * pageSize, totalCount);
  const summary = document.createElement('span');
  summary.className = 'commerce-blog-pagination__summary';
  summary.textContent = `Items ${from} to ${to} of ${totalCount} total`;

  container.append(pages, summary);
}

export default async function decorate(block) {
  const cfg = readBlockConfig(block);
  const pageSize = Number(cfg['page-size']) || DEFAULT_PAGE_SIZE;
  const params = new URLSearchParams(window.location.search);

  // Ensure styles are present even when loaded via the synthetic-route path.
  loadCSS(`${window.hlx?.codeBasePath || ''}/blocks/commerce-blog/commerce-blog.css`);

  block.textContent = '';
  block.classList.add('commerce-blog');

  // Two-column layout: search + category sidebar | main list/pagination.
  const layout = document.createElement('div');
  layout.className = 'commerce-blog__layout';

  const sidebar = document.createElement('aside');
  sidebar.className = 'commerce-blog-sidebar';

  const search = document.createElement('div');
  search.className = 'commerce-blog-sidebar__search';

  const catNav = document.createElement('nav');
  catNav.className = 'commerce-blog-sidebar__categories';
  catNav.setAttribute('aria-label', 'Blog categories');

  sidebar.append(search, catNav);

  const main = document.createElement('div');
  main.className = 'commerce-blog__main';

  const catBar = document.createElement('nav');
  catBar.className = 'commerce-blog-catbar';
  catBar.setAttribute('aria-label', 'Categories');

  const heading = document.createElement('p');
  heading.className = 'commerce-blog__heading';

  const list = document.createElement('div');
  list.className = 'commerce-blog-list';

  const makePagination = (pos) => {
    const nav = document.createElement('nav');
    nav.className = `commerce-blog-pagination commerce-blog-pagination--${pos}`;
    nav.setAttribute('aria-label', 'Blog pagination');
    return nav;
  };
  const paginationTop = makePagination('top');
  const paginationBottom = makePagination('bottom');

  main.append(catBar, heading, paginationTop, list, paginationBottom);
  layout.append(sidebar, main);
  block.append(layout);

  // Category comes from the URL path (/blog/<category>); search from ?q=.
  const categorySlug = currentCategorySlug();
  const state = {
    page: 1,
    categoryId: null, // resolved from categorySlug once categories load
    query: categorySlug ? '' : (params.get('q') || ''),
  };
  let totalAll = 0;
  let categories = [];

  async function load() {
    list.setAttribute('aria-busy', 'true');
    renderListSkeleton(list, pageSize);
    paginationTop.innerHTML = '';
    paginationBottom.innerHTML = '';

    if (state.query) heading.textContent = `Search results for “${state.query}”`;
    else heading.textContent = '';

    try {
      let data;
      if (state.query) {
        data = await searchBlogs(state.query, state.page, pageSize);
      } else if (state.categoryId) {
        data = await fetchBlogsByCategory(state.categoryId, state.page, pageSize);
      } else {
        data = await fetchBlogs(state.page, pageSize);
      }

      const items = data?.items || [];
      list.removeAttribute('aria-busy');
      list.innerHTML = '';

      if (!items.length) {
        list.innerHTML = '<p class="commerce-blog-empty">No blog posts found.</p>';
        return;
      }

      items.forEach((post) => list.append(renderCard(post)));
      cacheSlugIds(items);

      // The unfiltered total is the authoritative "All" count (a post may
      // belong to several categories, so summing blog_count overcounts).
      if (!state.categoryId && !state.query && data.total_count && data.total_count !== totalAll) {
        totalAll = data.total_count;
        renderCategories(catNav, categories, totalAll, state.categoryId, selectCategory);
      }

      const info = {
        page: data.page || state.page,
        totalPages: data.total_pages || 1,
        totalCount: data.total_count || items.length,
        pageSize,
      };
      const onNavigate = (target) => {
        state.page = target;
        load();
        main.scrollIntoView({ behavior: 'smooth', block: 'start' });
      };
      renderPagination(paginationTop, info, onNavigate);
      renderPagination(paginationBottom, info, onNavigate);
    } catch (err) {
      // eslint-disable-next-line no-console
      console.error('commerce-blog: failed to load blogs', err);
      list.removeAttribute('aria-busy');
      list.innerHTML = '<p class="commerce-blog-error">Sorry, we couldn’t load the blog right now.</p>';
    }
  }

  // Selecting a category navigates to its landing page (/blog/<category>);
  // "All" (null) goes back to the listing index.
  function selectCategory(category) {
    window.location.assign(category ? categoryPath(category.identifier) : listingPath());
  }

  renderSearch(search, state.query);

  // Paint the placeholders for both columns before any request goes out.
  renderCategoriesSkeleton(catNav);
  renderCategoryBarSkeleton(catBar);
  renderListSkeleton(list, pageSize);
  catNav.setAttribute('aria-busy', 'true');

  async function init() {
    try {
      categories = await fetchCategories();
    } catch (err) {
      // eslint-disable-next-line no-console
      console.error('commerce-blog: failed to load categories', err);
    }
    catNav.removeAttribute('aria-busy');

    // Resolve the URL category slug to its id and reflect it in the page heading.
    if (categorySlug) {
      const cat = categories.find((c) => c.identifier === categorySlug);
      if (cat) {
        state.categoryId = cat.id;
        document.title = `${cat.title} – ${BLOG_TITLE}`;
        const sectionHeading = block.closest('.section')?.querySelector('h1');
        if (sectionHeading) sectionHeading.textContent = cat.title;
        // The breadcrumb renders above this block off the url slug; hand it the
        // authored title so it doesn't have to query this endpoint itself.
        events.emit('blog/breadcrumb', { category: cat.title });
      }
    }

    // totalAll for "All" is the authoritative unfiltered blog count, which the
    // first load() fills in from the blogs query total_count.
    renderCategories(catNav, categories, totalAll, state.categoryId, selectCategory);
    // Top category bar only on the all-posts index (not category/search pages).
    if (!state.categoryId && !state.query) {
      renderCategoryBar(catBar, categories, null);
    } else {
      catBar.innerHTML = '';
    }

    // When the first load is filtered (category/search), it won't carry the global
    // total, so fetch it cheaply in the background to fix the "All" count.
    if (state.categoryId || state.query) {
      fetchBlogs(1, 1).then((d) => {
        if (d?.total_count) {
          totalAll = d.total_count;
          renderCategories(catNav, categories, totalAll, state.categoryId, selectCategory);
        }
      }).catch(() => { /* non-critical */ });
    }

    await load();
  }

  // Deliberately not awaited. `loadBlock` keeps the whole section at
  // `display: none` until decorate() resolves, so awaiting the blog API here
  // would hide the skeleton and leave the page blank until the data landed.
  init();
}
