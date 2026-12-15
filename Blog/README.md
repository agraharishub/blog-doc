# Eighteentec_Blog

A Magento 2 (Luma) storefront for the **Adobe App Builder blog**. Blog content is
authored in the App Builder admin extension and stored in App Builder DB; this
module reads it over the blog **GraphQL** API and renders it on the Magento
storefront.

**No blog data is stored in Magento** — Magento is purely the presentation layer.
The only Magento data it touches is the product catalog (to render related-product
cards by SKU).

- Magento 2.4.x (tested on 2.4.8, PHP 8.x), Commerce or Open Source.
- No Composer dependencies beyond Magento core.
- Coding standard: passes `phpcs --standard=Magento2` (0 errors / 0 warnings).

---

## Features

- **Listing / category** page — grid & list view toggle, search, native pagination.
- **Post detail** page — editorial layout, featured image, body (Page Builder HTML),
  byline, tags, "Published in {category}".
- **Comments** — approved comments list + a "Leave a comment" form
  (Magento `mage/validation`); submissions are stored as *pending* for moderation.
- **Related products carousel** — resolves the post's related **SKUs** against the
  Magento catalog and renders real product cards (image / price / add-to-cart).
- **Sidebar** (2-column layouts) — search (with Clear), category list (optional
  counts), and the post's tags (clickable).
- **Clean URLs** — `/blog/{category}/{post}` via a custom router.
- **"Blog"** link injected into the main top navigation.
- **Backend-driven display** — layout (1 / 2 column), and per-feature toggles.

---

## Installation

The module lives in `app/code/Eighteentec/Blog`.

```bash
php bin/magento module:enable Eighteentec_Blog
php bin/magento setup:upgrade
php bin/magento setup:di:compile          # production / default mode
php bin/magento cache:flush
php bin/magento setup:static-content:deploy   # production mode only
```

> **Note:** the blocks use constructor DI. After pulling changes that alter a block
> constructor, clear `generated/` (or re-run `setup:di:compile`) or you'll get a
> "type error / array given" on a stale signature.

---

## Configuration

**Admin → Stores → Configuration → Eighteentec → App Builder Blog**

### General

| Field | Description | Default |
|-------|-------------|---------|
| Enable Blog | Storefront blog + top-menu link on/off. | Yes |
| GraphQL Endpoint URL | App Builder blog GraphQL action / API Mesh endpoint, e.g. `https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql?blog_store=paas`. | empty (required) |
| Posts Per Page | Listing page size / pagination. | 10 |
| Listing Excerpt Length | Max chars of the listing excerpt (0 = no limit). | 220 |
| Request Timeout (seconds) | Max wait for the GraphQL endpoint. | 15 |

### Display

| Field | Description | Default |
|-------|-------------|---------|
| Blog List Page Layout | `1column` or `2columns-left` for listing/category. | 2 columns |
| Blog Detail Page Layout | `1column` or `2columns-left` for the post page. | 2 columns |
| Show Related Products | Related-products carousel on the post page. | Yes |
| Show Category Post Count | `(N)` next to each sidebar category. | Yes |
| Show Post Tags | Tags card in the sidebar on the post page. | No |

Config scope is per **store view** — different store views can point at different
endpoints, page sizes, layouts, etc. Defaults live in `etc/config.xml`; field
definitions in `etc/adminhtml/system.xml`. Typed access via `Model/Config.php`.

---

## Storefront URLs

| Page | URL |
|------|-----|
| Blog listing | `/blog` |
| Category listing | `/blog/{categoryIdentifier}/` |
| Single post | `/blog/{categoryIdentifier}/{postIdentifier}/` |
| Listing, page N | `/blog?p=2` |
| List view | `/blog?mode=list` (grid is default) |
| Search | `/blog?q=wine` |
| Comment submit (POST) | `/blog/comment/post` |

The pretty `/blog/{cat}/{post}` URLs are produced by `Controller/Router.php`
(registered in `etc/frontend/di.xml`). Legacy id routes
(`/blog/post/view/id/{uuid}`) still work via the standard router.

---

## Architecture

```
Controller/Router.php          → maps clean URLs onto the controllers below
Controller/Index/Index.php     → /blog                 (listing / category)
Controller/Post/View.php       → post detail
Controller/Comment/Post.php    → POST comment submit (CSRF / form-key protected)

Block/PostList.php             → list + grid/list mode + native Pager
Block/Sidebar.php              → search + categories + post tags
Block/Post.php                 → single post, SEO meta, breadcrumbs, page H1
Block/Comments.php             → approved comments + comment form
Block/RelatedProducts.php      → resolves related SKUs against the catalog
Block/FormatsDate.php          → trait: formatBlogDate() → "12 Mar 2025"

Model/Config.php               → typed system-config access
Model/BlogClient.php           → GraphQL client (Magento HTTP\Client\Curl)
Model/PostCollection.php       → size = remote total_count, for the native Pager
Model/Config/Source/Layout.php → 1column / 2columns-left option source

Observer/AddTopMenuLink.php    → adds "Blog" to the top navigation
```

### GraphQL operations used (`Model/BlogClient.php`)

| Method | Operation |
|--------|-----------|
| `getPosts(page, pageSize, filter)` | `blogs(...)` — listing/search/category (`is_active: true`) |
| `getPost(id)` | `blog(id)` — full post + relations |
| `getPostByIdentifier(key, catKey)` | resolve a post by url key **within its category** |
| `getCategories()` | `blogCategories(...)` — sidebar (request-memoized) |
| `getComments(postId)` | `comments(... status: 1)` — approved only |
| `addComment(input)` | `addComment(...)` — creates a pending comment |

---

## Key design decisions / gotchas

These are non-obvious and easy to break — read before changing routing or the client.

1. **Router must set the route name.** `Controller/Router.php` calls
   `$request->setRouteName('blog')` (not just `setModuleName`). The page layout
   handle and title are built from `getFullActionName()`; without the route name
   the handle becomes `_index_index` and **no blog block renders**.

2. **`BlogFilter` has no `identifier` field.** A post can't be filtered by its url
   key. `getPostByIdentifier()` therefore lists the posts in the post's **category**
   (the category key is in the URL) using a lightweight `id`+`identifier` query,
   matches the key, then fetches the full post by id.

3. **~1 MB App Builder response limit.** Never request full `content` for a whole
   category at once — it returns HTTP 400 `"Response is not valid 'message/http'"`.
   Keep list queries to the fields you actually need.

4. **`BlogFilter` has no `tag` field** either. Sidebar tags therefore link to the
   blog **search** (`/blog?q={tag}`, matches titles), not a true tag filter. Real
   tag filtering needs a backend (App Builder) change.

5. **H1 vs `<title>`.** The visible H1 uses the post **`title`** (via
   `page.main.title->setPageTitle()`); the SEO `<title>` uses `meta_title ?: title`.
   `meta_title` is often a long marketing sentence — don't use it for the H1.

6. **Related products are catalog-resolved by SKU.** `RelatedProducts` extends
   `Catalog\Block\Product\AbstractProduct` and loads enabled/visible products by
   SKU; malformed/duplicate SKUs are filtered. If a SKU isn't a real product in
   this store, that card simply doesn't appear (the carousel hides when empty).

7. **Comments are moderated.** `addComment` stores `status: 2` (pending); the list
   query only returns `status: 1` (approved). New comments won't show until approved
   in the App Builder admin. The page renders the cached comment list, then the browser
   calls `/blog/comment/load?post_id=…` (`Controller/Comment/Load.php`), which reads the
   list live and swaps it in, so an approved comment shows on the next view with no flush.
   That URL is dispatched by `Controller/Router.php`, so it works in production mode
   without `setup:di:compile`.

9. **Pages never wait for App Builder once data is cached (stale-while-revalidate).**
   `BlogClient::query()` keeps responses for 7 days. Younger than the Cache Lifetime:
   served as is. Older: still served at once, and refreshed after the response has been
   sent (`fastcgi_finish_request()` in a shutdown function; a cache lock stops concurrent
   requests refreshing the same entry). Only a missing entry (first view, or right after
   Flush Magento Cache) waits for the action. A failed refresh keeps the last good copy.

10. **Changes show at once: the app clears the blog cache.** After every save, import or
    delete in the App Builder admin, the app calls `POST /rest/V1/eighteentec-blog/cache/clean`
    (`Api/CacheManagementInterface`, `etc/webapi.xml`) with the admin user's token. It clears
    only the `EIGHTEENTEC_BLOG` cache tag. The admin role needs the ACL resource
    `Eighteentec_Blog::cache_clean` (**App Builder Blog → Refresh storefront blog cache**).

11. **One request per listing page.** `BlogClient::getListing()` loads the posts and the
    sidebar categories in one GraphQL request; a category page passes its url key as
    `filter: { category_identifier }`, so it needs no categories request first. Against an
    App Builder app without that filter it falls back to the categories request plus posts.

8. **Sidebar gets post tags without an extra fetch.** The content column renders
   before the sidebar (`div.sidebar.main` is `after="main"`), so `view.phtml` hands
   `$post['tags']` to the sidebar block via `setData('post_tags', …)`.

---

## Customization

- **Styling:** `view/frontend/web/css/blog.css` (CSS variables at the top control
  the accent colour, ink/body greys, and rules).
- **Templates:** `view/frontend/templates/{list,view,sidebar,comments,related}.phtml`.
- **Layout:** `view/frontend/layout/blog_index_index.xml`, `blog_post_view.xml`
  (page layout is set from config in the controllers, not the XML `layout` attr).
- **Behaviour / endpoint / page size / layout / toggles:** admin config — no code.

---

## Performance

- Each page makes several **remote** GraphQL calls (~1s each); the App Builder
  runtime latency is variable and dominates TTFB.
- `getCategories()` is **memoized per request** (`Model/BlogClient.php`) so the post
  category, sidebar, and breadcrumb share one fetch.
- The blocks are `cacheable="false"`, so blog pages skip Full Page Cache; they are fast
  because of the stale-while-revalidate data cache (see note 9).

---

## Troubleshooting

- **Empty listing / "not available"** — confirm the **GraphQL Endpoint URL** is
  reachable and check `var/log/system.log` for `Eighteentec_Blog` errors:
  ```bash
  curl -X POST <endpoint> -H 'Content-Type: application/json' \
       -d '{"query":"{blogs(page:1,pageSize:1){total_count}}"}'
  ```
- **No blog block on the page** — usually the router route-name issue (gotcha #1) or
  a stale layout cache; `cache:flush`.
- **Type error "array given" on a block** — stale DI after a constructor change;
  clear `generated/` and `cache:flush`.
- **Old styles after CSS edits** — `cache:flush`, clear
  `pub/static/frontend` + `var/view_preprocessed` (production: re-deploy static),
  hard-refresh.

---

## Related backend project

The blog **data + admin UI** (authoring, comment moderation, the GraphQL action)
live in a separate Adobe App Builder project, typically at
`/var/www/html/appstratedket/blog`. That project owns the schema; this Magento
module only consumes its GraphQL API.
