// Shared data + helpers for the blog blocks (listing + detail).
//
// Posts come from a custom blog GraphQL endpoint (API Mesh), NOT the Adobe
// Commerce GraphQL endpoint, so we fetch it directly instead of going through
// CORE_FETCH_GRAPHQL / CS_FETCH_GRAPHQL. The URL is configured in config.json
// as `blog-endpoint`; this is the fallback if it's missing or config isn't ready.
import { getConfigValue } from '@dropins/tools/lib/aem/configs.js';
import { formatDate } from '../../scripts/locale-utils.js';

// Set `blog-endpoint` in config.json. Left empty here on purpose so a
// missing config fails loudly instead of querying someone else's endpoint.
const DEFAULT_BLOG_ENDPOINT = '';

/** URL segment the blog lives under, e.g. /blog, /news or /journal. */
export const BLOG_BASE = 'blog';

/** Display name used in page titles, the search placeholder and fallbacks. */
export const BLOG_TITLE = 'Blog';

export function blogEndpoint() {
  let endpoint;
  try {
    endpoint = getConfigValue('blog-endpoint') || DEFAULT_BLOG_ENDPOINT;
  } catch {
    endpoint = DEFAULT_BLOG_ENDPOINT;
  }
  if (!endpoint) throw new Error('blog: `blog-endpoint` is not set in config.json');
  return endpoint;
}

const POST_FIELDS = /* GraphQL */ `
  id
  identifier
  title
  featured_img
  featured_img_alt
  status
  display_content
  publish_time
  include_in_sidebar_tree
  store_ids
  author { id name }
  categories { id title identifier }
`;

const BLOGS_QUERY = /* GraphQL */ `
  query Blogs($page: Int!, $size: Int!) {
    blogs(
      page: $page
      pageSize: $size
      sort: { field: "publish_time", direction: "DESC" }
      filter: { status: "enabled" }
    ) {
      total_count
      total_pages
      page
      items { ${POST_FIELDS} }
    }
  }
`;

const BLOGS_SEARCH_QUERY = /* GraphQL */ `
  query BlogsSearch($q: String!, $page: Int!, $size: Int!) {
    blogs(
      page: $page
      pageSize: $size
      sort: { field: "publish_time", direction: "DESC" }
      filter: { status: "enabled", title: $q }
    ) {
      total_count
      total_pages
      page
      items { ${POST_FIELDS} }
    }
  }
`;

const BLOGS_BY_CATEGORY_QUERY = /* GraphQL */ `
  query BlogsByCategory($categoryId: ID!, $page: Int!, $size: Int!) {
    blogsByCategory(
      categoryId: $categoryId
      page: $page
      pageSize: $size
      sort: { field: "publish_time", direction: "DESC" }
    ) {
      total_count
      total_pages
      page
      items { ${POST_FIELDS} }
    }
  }
`;

const BLOG_QUERY = /* GraphQL */ `
  query Blog($id: ID!) {
    blog(id: $id) {
      ${POST_FIELDS}
      content
      related_products { sku }
    }
  }
`;

const CATEGORIES_QUERY = /* GraphQL */ `
  query BlogCategories {
    blogCategories(page: 1, pageSize: 200) {
      total_count
      items { id title identifier blog_count }
    }
  }
`;

// The blog-detail page needs both the post and the sidebar categories, and
// each request against this endpoint is served serially rather than
// concurrently — two separate calls take roughly the sum of both floors
// (~10s), not the max, even when fired in parallel from the client. One
// combined request (measured against production: ~5s, vs ~10.8s for the
// two separate calls) removes that second serialized round trip.
const BLOG_WITH_CATEGORIES_QUERY = /* GraphQL */ `
  query BlogWithCategories($id: ID!) {
    blog(id: $id) {
      ${POST_FIELDS}
      content
      related_products { sku }
    }
    blogCategories(page: 1, pageSize: 200) {
      total_count
      items { id title identifier blog_count }
    }
  }
`;

// Lightweight sweep over every post — shared by resolveBlogId (slug -> id)
// and fetchRelatedPosts (SKU -> related posts), so a session pays for this
// scan at most once no matter which page triggers it first, instead of each
// having its own separate sweep of the same data.
const BLOG_REFS_QUERY = /* GraphQL */ `
  query BlogRefs($page: Int!, $size: Int!) {
    blogs(page: $page, pageSize: $size, filter: { status: "enabled" }) {
      total_pages
      items { id identifier publish_time related_products { sku } categories { identifier } }
    }
  }
`;

// A single pageSize:1000 request for this sweep reliably fails ("stream has
// been aborted") on this endpoint once the response gets large — confirmed
// directly: pageSize up to ~30 succeeds consistently, 50+ fails consistently.
// (Re-checked: raising this to 500 looked fine over plain curl calls, but
// failed with the same "stream has been aborted" error over real browser
// traffic — the curl test wasn't representative, so leave this as-is.)
// Paginating in chunks this size, with a few requests in flight at once
// rather than one huge one, trades more requests for each one actually
// succeeding (and each retries independently via gql() if it doesn't).
const BLOG_REFS_PAGE_SIZE = 25;
const BLOG_REFS_CONCURRENCY = 4;

const FOOD_CATEGORY_IDENTIFIER = 'food';
const MAX_RELATED_ITEMS_PER_TAB = 6;

// The refs sweep scans every post (hundreds) and consistently takes several
// seconds on this endpoint; TTL-scoped caching means only the first page
// (PDP or blog) visited within the TTL window pays that cost — every page
// after it, of either kind, reuses the same cached sweep. Uses localStorage
// (not sessionStorage) specifically so this is shared across tabs/windows —
// sessionStorage is per-tab, so opening a new tab to check a different post
// would otherwise re-pay the full sweep even seconds after another tab just
// paid it. Resolved post bodies are cached too since the same post (e.g. a
// feature article) often relates to many SKUs.
const CACHE_TTL_MS = 10 * 60 * 1000;
// The refs sweep is the expensive part (17+ requests of ~5s each) and only
// maps posts to products, which changes when a post is published or edited —
// so it is kept for a day rather than re-swept every ten minutes.
const BLOG_REFS_CACHE_TTL_MS = 24 * 60 * 60 * 1000;
const BLOG_REFS_CACHE_KEY = 'blog:refs';
const blogPostCacheKey = (id) => `blog:post:${id}`;

async function fetchAllBlogRefsPaged() {
  const first = await gql(BLOG_REFS_QUERY, { page: 1, size: BLOG_REFS_PAGE_SIZE });
  const items = [...(first?.blogs?.items || [])];
  const totalPages = first?.blogs?.total_pages || 1;

  const remainingPages = [];
  for (let p = 2; p <= totalPages; p += 1) remainingPages.push(p);

  let cursor = 0;
  async function worker() {
    while (cursor < remainingPages.length) {
      const page = remainingPages[cursor];
      cursor += 1;
      // eslint-disable-next-line no-await-in-loop
      const data = await gql(BLOG_REFS_QUERY, { page, size: BLOG_REFS_PAGE_SIZE });
      items.push(...(data?.blogs?.items || []));
    }
  }
  const workerCount = Math.min(BLOG_REFS_CONCURRENCY, remainingPages.length);
  await Promise.all(Array.from({ length: workerCount }, worker));

  return items;
}

async function fetchBlogRefs() {
  let refs = readCache(BLOG_REFS_CACHE_KEY, BLOG_REFS_CACHE_TTL_MS);
  if (!refs) {
    refs = await fetchAllBlogRefsPaged();
    writeCache(BLOG_REFS_CACHE_KEY, refs);
  }
  return refs;
}

function readCache(key, ttl = CACHE_TTL_MS) {
  try {
    const raw = localStorage.getItem(key);
    if (!raw) return undefined;
    const { at, value } = JSON.parse(raw);
    if (Date.now() - at > ttl) return undefined;
    return value;
  } catch {
    return undefined;
  }
}

function writeCache(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify({ at: Date.now(), value }));
  } catch {
    // localStorage unavailable (private mode, quota) — caching is best-effort.
  }
}

// This endpoint has a ~3.5-4s floor on every request regardless of query
// shape (confirmed against a trivial total_count-only query), consistent
// with an Adobe I/O Runtime action cold-starting on each call rather than
// staying warm — a backend deployment characteristic, not something tunable
// from here. During worse-than-usual periods even that baseline can fail
// outright, so retries get a bit more room than a normal fast endpoint would need.
const GQL_MAX_RETRIES = 3;
const GQL_RETRY_DELAY_MS = 500;

function delay(ms) {
  return new Promise((resolve) => { setTimeout(resolve, ms); });
}

/**
 * This endpoint intermittently returns a transient gateway error (e.g.
 * `{"errors":[{"message":"stream has been aborted"}]}` with a 200 status) on
 * large sweeps such as the related-posts and slug-resolution queries; a short
 * retry reliably succeeds, so every gql() call gets one automatically rather
 * than surfacing a one-off hiccup as a hard failure ("couldn't load this
 * post", a missing related-articles section, etc).
 */
export async function gql(query, variables, attempt = 0) {
  let res;
  try {
    res = await fetch(blogEndpoint(), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ query, variables }),
    });
  } catch (err) {
    if (attempt >= GQL_MAX_RETRIES) throw err;
    await delay(GQL_RETRY_DELAY_MS * (attempt + 1));
    return gql(query, variables, attempt + 1);
  }

  if (!res.ok) {
    if (attempt < GQL_MAX_RETRIES) {
      await delay(GQL_RETRY_DELAY_MS * (attempt + 1));
      return gql(query, variables, attempt + 1);
    }
    throw new Error(`Blog request failed: ${res.status}`);
  }

  const json = await res.json();
  if (json?.errors?.length) {
    if (attempt < GQL_MAX_RETRIES) {
      await delay(GQL_RETRY_DELAY_MS * (attempt + 1));
      return gql(query, variables, attempt + 1);
    }
    throw new Error(json.errors[0]?.message || 'Failed to load blogs');
  }
  return json?.data || null;
}

export async function fetchBlogs(page, size) {
  const data = await gql(BLOGS_QUERY, { page, size });
  return data?.blogs || null;
}

export async function searchBlogs(q, page, size) {
  const data = await gql(BLOGS_SEARCH_QUERY, { q, page, size });
  return data?.blogs || null;
}

export async function fetchBlogsByCategory(categoryId, page, size) {
  const data = await gql(BLOGS_BY_CATEGORY_QUERY, { categoryId, page, size });
  return data?.blogsByCategory || null;
}

export async function fetchCategories() {
  const data = await gql(CATEGORIES_QUERY, {});
  // Display categories in reverse of the endpoint's order.
  return (data?.blogCategories?.items || []).slice().reverse();
}

export async function fetchBlog(id) {
  const data = await gql(BLOG_QUERY, { id });
  return data?.blog || null;
}

/**
 * The post plus the sidebar categories, in a single request — see
 * BLOG_WITH_CATEGORIES_QUERY above for why this beats two separate calls.
 * @param {string} id
 * @returns {Promise<{post: object|null, categories: object[]}>}
 */
export async function fetchBlogWithCategories(id) {
  const data = await gql(BLOG_WITH_CATEGORIES_QUERY, { id });
  return {
    post: data?.blog || null,
    // Display categories in reverse of the endpoint's order (matches fetchCategories).
    categories: (data?.blogCategories?.items || []).slice().reverse(),
  };
}

// Only approved comments (status 1) are shown on the storefront. author_email
// is deliberately not requested — it must never reach the page.
const COMMENTS_QUERY = /* GraphQL */ `
  query BlogComments($postId: ID!, $page: Int!, $size: Int!) {
    comments(postId: $postId, page: $page, pageSize: $size, status: 1) {
      total_count
      items { id parent_id author_type author_nickname text created_at }
    }
  }
`;

const ADD_COMMENT_MUTATION = /* GraphQL */ `
  mutation AddBlogComment($input: AddCommentInput!) {
    addComment(input: $input) { id status }
  }
`;

const COMMENTS_PAGE_SIZE = 100;

/**
 * Approved comments for a post, oldest first.
 * @param {string} postId
 * @returns {Promise<object[]>}
 */
export async function fetchComments(postId) {
  const data = await gql(COMMENTS_QUERY, { postId, page: 1, size: COMMENTS_PAGE_SIZE });
  return data?.comments?.items || [];
}

/**
 * Submit a reader comment. The backend stores it as pending (status 2) until
 * an admin approves it. Called with retries disabled (attempt starts at the
 * max) — a retry after a slow-but-successful insert would post it twice.
 * @param {{post_id: string, parent_id?: string, author_nickname: string,
 *   author_email?: string, text: string}} input
 */
export async function addComment(input) {
  const data = await gql(ADD_COMMENT_MUTATION, { input }, GQL_MAX_RETRIES);
  return data?.addComment || null;
}

/**
 * Fetch multiple full posts in a single request via GraphQL field aliases
 * (`p0: blog(id: "...") { ... }`), instead of one `blog(id)` call per post.
 * On this endpoint a handful of individual requests in parallel still adds
 * up to several seconds; one aliased request measured ~35% faster for 6 ids.
 * @param {string[]} ids
 * @returns {Promise<Record<string, object|null>>} id -> post (or null)
 */
export async function fetchBlogsByIds(ids) {
  if (!ids.length) return {};
  const query = /* GraphQL */ `query BlogsByIds {
    ${ids.map((id, i) => `p${i}: blog(id: ${JSON.stringify(id)}) { ${POST_FIELDS} }`).join('\n')}
  }`;
  const data = await gql(query, {});
  const map = {};
  ids.forEach((id, i) => { map[id] = data?.[`p${i}`] || null; });
  return map;
}

// The migrated related_products SKUs carry stray "[" / "]" / quote characters
// on the first and last entry of each post's list, so exact-match comparisons
// need both sides normalized. Exported for commerce-blog-detail's own
// post -> related-products lookup (the reverse of fetchRelatedPosts).
export function normalizeSku(value) {
  return String(value ?? '').replace(/[[\]"' ]/g, '').trim().toLowerCase();
}

/**
 * Blog posts related to a product SKU (via each post's related_products),
 * split into the two PDP tabs. A post whose only category is "food" belongs
 * solely to `food`; if it also carries another category it counts as a
 * `articles` entry too (matches the legacy Magefan behavior this replaces).
 *
 * `externalId` is the product's legacy Magento entity_id. Posts authored
 * before the SKU migration still carry that numeric id in related_products
 * rather than the current SKU — e.g. a post may list "15514", which
 * matches no current SKU but is exactly some product's externalId. Without
 * checking it too, every post tagged this old way silently never matches any
 * current product.
 */
export async function fetchRelatedPosts(sku, externalId) {
  const targets = [normalizeSku(sku), normalizeSku(externalId)].filter(Boolean);
  if (!targets.length) return { food: [], articles: [] };

  const refs = await fetchBlogRefs();

  const matches = refs.filter((post) => (post.related_products || [])
    .some((rp) => targets.includes(normalizeSku(rp.sku))));
  if (!matches.length) return { food: [], articles: [] };

  const byDateDesc = (a, b) => new Date(b.publish_time || 0) - new Date(a.publish_time || 0);
  const foodRefs = [];
  const articleRefs = [];
  matches.forEach((ref) => {
    const categoryIds = (ref.categories || []).map((c) => c.identifier);
    const isFood = categoryIds.includes(FOOD_CATEGORY_IDENTIFIER);
    const isOther = categoryIds.length === 0
      || categoryIds.some((id) => id !== FOOD_CATEGORY_IDENTIFIER);
    if (isFood) foodRefs.push(ref);
    if (isOther) articleRefs.push(ref);
  });
  foodRefs.sort(byDateDesc);
  articleRefs.sort(byDateDesc);
  const foodIds = foodRefs.slice(0, MAX_RELATED_ITEMS_PER_TAB).map((r) => r.id);
  const articleIds = articleRefs.slice(0, MAX_RELATED_ITEMS_PER_TAB).map((r) => r.id);

  const uniqueIds = [...new Set([...foodIds, ...articleIds])];
  const postsById = {};
  const idsToFetch = [];
  uniqueIds.forEach((id) => {
    const cached = readCache(blogPostCacheKey(id));
    if (cached) postsById[id] = cached;
    else idsToFetch.push(id);
  });

  if (idsToFetch.length) {
    const fetched = await fetchBlogsByIds(idsToFetch);
    idsToFetch.forEach((id) => {
      postsById[id] = fetched[id] || null;
      if (fetched[id]) writeCache(blogPostCacheKey(id), fetched[id]);
    });
  }

  return {
    food: foodIds.map((id) => postsById[id]).filter(Boolean),
    articles: articleIds.map((id) => postsById[id]).filter(Boolean),
  };
}

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

// Listing/category/search pages already know every card's slug -> id (they
// render post.identifier and post.id directly); caching that mapping here
// lets a click-through from one of those pages skip resolveBlogId's full
// sweep entirely, instead of only benefiting from it via fetchBlogRefs's
// separate cache (which still needs the sweep to have already run once).
const SLUG_ID_CACHE_KEY = 'blog:slug-ids';

export function cacheSlugIds(posts) {
  const map = readCache(SLUG_ID_CACHE_KEY) || {};
  let changed = false;
  (posts || []).forEach((post) => {
    if (post?.identifier && post?.id && map[post.identifier] !== post.id) {
      map[post.identifier] = post.id;
      changed = true;
    }
  });
  if (changed) writeCache(SLUG_ID_CACHE_KEY, map);
}

/**
 * Resolve a URL slug (the blog identifier) to its UUID. The blog(id) query
 * only accepts the UUID, so for a slug we look it up in the full blog list.
 */
export async function resolveBlogId(slug) {
  if (!slug) return null;
  if (UUID_RE.test(slug)) return slug;
  const cachedId = readCache(SLUG_ID_CACHE_KEY)?.[slug];
  if (cachedId) return cachedId;
  const refs = await fetchBlogRefs();
  const match = refs.find((b) => b.identifier === slug);
  return match?.id || null;
}

// Re-exported so existing `import { formatDate } from './blog-shared.js'`
// call sites don't need to change — the actual implementation is shared
// project-wide (see its own doc comment) rather than duplicated here.
export { formatDate };

export function stripHtml(html) {
  const tmp = document.createElement('div');
  tmp.innerHTML = html || '';
  // display_content is Page Builder HTML with embedded <style>/<script>
  // blocks; remove them so their CSS/JS text doesn't leak into plain text.
  tmp.querySelectorAll('style, script').forEach((el) => el.remove());
  return (tmp.textContent || '').replace(/\s+/g, ' ').trim();
}

export function excerpt(content, max = 180) {
  const text = stripHtml(content);
  if (text.length <= max) return text;
  return `${text.slice(0, max).trimEnd()}…`;
}

/**
 * The blog listing path, preserving any multistore prefix in the current
 * URL (e.g. /us/blog). Falls back to /<BLOG_BASE>.
 */
export function listingPath() {
  const m = window.location.pathname.match(new RegExp(`^(.*?)/${BLOG_BASE}(?:/|$)`));
  return `${m ? m[1] : ''}/${BLOG_BASE}`;
}

/**
 * Post URL: /blog/<category>/<slug> (e.g. /blog/news/my-first-post),
 * using the post's primary category. Falls back to /blog/<slug> if the post
 * has no category.
 */
export function blogPath(post) {
  const base = listingPath();
  const slug = post.identifier || post.id;
  const category = post.categories?.[0]?.identifier;
  return category ? `${base}/${category}/${slug}` : `${base}/${slug}`;
}

/**
 * The post slug for the current detail URL — the LAST path segment, so both
 * /blog/<slug> and /blog/<category>/<slug> resolve to the post.
 */
export function currentSlug() {
  const base = listingPath();
  const path = window.location.pathname.replace(/\/$/, '');
  if (!path.startsWith(`${base}/`)) return '';
  const segments = path.slice(base.length + 1).split('/');
  return decodeURIComponent(segments[segments.length - 1]);
}

/** Category landing URL: /blog/<category-identifier>. */
export function categoryPath(categoryIdentifier) {
  return categoryIdentifier ? `${listingPath()}/${categoryIdentifier}` : listingPath();
}

/**
 * The category identifier for a category landing page, i.e. /blog/<category>
 * (exactly one segment after the listing path). Returns '' on the index or a
 * post detail page (which has two segments).
 */
export function currentCategorySlug() {
  const base = listingPath();
  const path = window.location.pathname.replace(/\/$/, '');
  if (!path.startsWith(`${base}/`)) return '';
  const segments = path.slice(base.length + 1).split('/');
  return segments.length === 1 ? decodeURIComponent(segments[0]) : '';
}

/**
 * The category identifier in a post detail url (/blog/<category>/<slug>).
 * Returns '' when the post url carries no category, or on any other page.
 */
export function currentPostCategorySlug() {
  const base = listingPath();
  const path = window.location.pathname.replace(/\/$/, '');
  if (!path.startsWith(`${base}/`)) return '';
  const segments = path.slice(base.length + 1).split('/');
  return segments.length > 1 ? decodeURIComponent(segments[0]) : '';
}

/**
 * A shimmer placeholder element. `className` carries one or more
 * `commerce-blog-shimmer--*` modifier classes (see commerce-blog.css) that
 * size/shape it to stand in for a specific piece of real content.
 * @param {string} className
 * @returns {HTMLElement}
 */
export function shimmer(className = '') {
  const el = document.createElement('span');
  el.className = `commerce-blog-shimmer ${className}`.trim();
  return el;
}

/**
 * Placeholder "Categories" sidebar list shown while `fetchCategories()` is
 * in flight, mirroring `renderCategories`' markup so nothing reflows when
 * the real list replaces it.
 * @param {Element} nav
 * @param {number} count How many placeholder rows to show
 */
export function renderCategoriesSkeleton(nav, count = 6) {
  nav.innerHTML = '';

  const heading = document.createElement('h2');
  heading.className = 'commerce-blog-sidebar__title';
  heading.textContent = 'Categories';

  const ul = document.createElement('ul');
  ul.className = 'commerce-blog-categories';

  for (let i = 0; i < count; i += 1) {
    const li = document.createElement('li');
    const row = document.createElement('span');
    row.className = 'commerce-blog-categories__link commerce-blog-categories__link--skeleton';
    row.append(shimmer('commerce-blog-shimmer--label'), shimmer('commerce-blog-shimmer--count'));
    li.append(row);
    ul.append(li);
  }

  nav.append(heading, ul);
}

/**
 * Render the "Categories" sidebar list (with per-category post counts) as links
 * to the category landing pages. `activeId` highlights the current category;
 * `onSelect(category)` is called with the category object (or null for "All").
 */
export function renderCategories(nav, categories, totalAll, activeId, onSelect) {
  nav.innerHTML = '';

  const heading = document.createElement('h2');
  heading.className = 'commerce-blog-sidebar__title';
  heading.textContent = 'Categories';

  const ul = document.createElement('ul');
  ul.className = 'commerce-blog-categories';

  const makeItem = (category, title, count) => {
    const li = document.createElement('li');
    const link = document.createElement('a');
    link.className = 'commerce-blog-categories__link';
    link.href = category ? categoryPath(category.identifier) : listingPath();
    if ((category?.id ?? null) === activeId) link.classList.add('is-active');
    link.innerHTML = `<span class="commerce-blog-categories__name">${title}</span>`
      + `<span class="commerce-blog-categories__count">${count}</span>`;
    if (onSelect) {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        onSelect(category);
      });
    }
    li.append(link);
    return li;
  };

  ul.append(makeItem(null, 'All', totalAll));
  categories.forEach((c) => ul.append(makeItem(c, c.title, c.blog_count ?? 0)));

  nav.append(heading, ul);
}

/**
 * Render a horizontal bar of category links (names only) for the top of the
 * main content. Real <a> links to /blog/<category>, so navigation works on
 * every page. `activeId` highlights the current category, if any.
 */
export function renderCategoryBar(nav, categories, activeId) {
  nav.innerHTML = '';
  categories.forEach((c) => {
    const link = document.createElement('a');
    link.className = 'commerce-blog-catbar__link';
    link.href = categoryPath(c.identifier);
    if (c.id === activeId) link.classList.add('is-active');
    link.textContent = c.title;
    nav.append(link);
  });
}

/**
 * Render the search box. On submit, navigates to the listing with
 * a ?q= query.
 */
export function renderSearch(container, initialValue = '') {
  container.innerHTML = '';
  const form = document.createElement('form');
  form.className = 'commerce-blog-search';
  form.setAttribute('role', 'search');

  const heading = document.createElement('h2');
  heading.className = 'commerce-blog-sidebar__title';
  heading.textContent = 'Search';

  const input = document.createElement('input');
  input.type = 'search';
  input.className = 'commerce-blog-search__input';
  input.name = 'q';
  input.placeholder = `Search ${BLOG_TITLE}`;
  input.value = initialValue;

  const button = document.createElement('button');
  button.type = 'submit';
  button.className = 'commerce-blog-search__button';
  button.textContent = 'Search';

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const q = input.value.trim();
    const url = q ? `${listingPath()}?q=${encodeURIComponent(q)}` : listingPath();
    window.location.assign(url);
  });

  form.append(input, button);
  container.append(heading, form);
}
