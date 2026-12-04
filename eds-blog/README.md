# EDS Commerce Blog

Two Edge Delivery Services (EDS) blocks that render a blog from a GraphQL API on an
Adobe Commerce storefront built on the
[aem-boilerplate-commerce](https://github.com/hlxsites/aem-boilerplate-commerce) template:

- **commerce-blog**: the listing page. It has a sidebar with search and categories, a grid
  of post cards, and pagination.
- **commerce-blog-detail**: a single post. It shows the post body, its meta (categories,
  date, author) and a "Related Products" carousel. It can also turn `[SKU]` shortcodes in
  the post into product cards.

You don't need any documents in the content source for these pages. Blog URLs fall through
to `404.html`, and a small router swaps the error content for the right block.

## Package contents

```
blocks/
  commerce-blog/
    commerce-blog.js        listing block
    commerce-blog.css       listing styles + shared sidebar/search/category styles
    blog-shared.js          GraphQL queries, caching, URL helpers, shared renderers
  commerce-blog-detail/
    commerce-blog-detail.js detail block
    commerce-blog-detail.css
    RelatedProducts.js      related products carousel (Catalog Service + cart drop-in)
    ProductShortcodes.js    optional [SKU] shortcodes (needs the product-picks block)
    BlogComments.js         approved comments thread + "Leave a comment" form
scripts/
  blog-route.js             maps /blog URLs to the blocks
  locale-utils.js           formatDate / formatCurrency helpers
  product-image.js          product image fallback used by RelatedProducts
```

## Requirements

- A project based on `aem-boilerplate-commerce`. The blocks import these files from it:
  - `scripts/aem.js` (`loadCSS`, `readBlockConfig`)
  - `scripts/commerce.js` (`CS_FETCH_GRAPHQL`, `getProductLink`, `rootLink`, `fetchPlaceholders`)
  - `scripts/initializers/cart.js`
  - `@dropins/tools` (event bus, preact, components, `getConfigValue`)
  - `@dropins/storefront-cart` (Add to Cart in Related Products)
- A blog GraphQL endpoint (for example an API Mesh or App Builder action) that implements
  the queries listed in [GraphQL contract](#graphql-contract).

## Installation

### 1. Copy the files

Copy `blocks/commerce-blog` and `blocks/commerce-blog-detail` into your project's `blocks/`
folder. Then copy the files in `scripts/` into your project's `scripts/` folder.

If your project already has `scripts/locale-utils.js` or `scripts/product-image.js`, keep
your own versions. The blocks only need these exports:

- `locale-utils.js`: `formatDate`, `formatCurrency`
- `product-image.js`: `normalizeProductImageSrc`, `PRODUCT_PLACEHOLDER_IMAGE`,
  `applyProductImageFallback`

`product-image.js` points to `/images/product-placeholder.jpeg`. Add an image at that path,
or change `PRODUCT_PLACEHOLDER_IMAGE`.

### 2. Configure the endpoint

Add `blog-endpoint` to the `public.default` section of `config.json`:

```json
{
  "public": {
    "default": {
      "locale": "en-US",
      "blog-endpoint": "https://<your-mesh-or-action-host>/graphql"
    }
  }
}
```

If `blog-endpoint` is missing, the blocks show an error and log
`blog-endpoint is not set` in the console.

`locale` is optional. It controls how prices are formatted. Dates are always shown as
`dd/mm/yyyy`; to change that, edit `formatDate` in `scripts/locale-utils.js`.

### 3. Set the URL base and title

At the top of `blocks/commerce-blog/blog-shared.js`:

```js
export const BLOG_BASE = 'blog';   // URL segment: /blog, /news, /journal ...
export const BLOG_TITLE = 'Blog';  // page titles, search placeholder, "Back to ..." link
```

### 4. Register the route

In `scripts/scripts.js`, call `applyBlogRoute` in `loadEager()` **before** `decorateMain()`:

```js
import { applyBlogRoute } from './blog-route.js';

async function loadEager(doc) {
  // ...
  const main = doc.querySelector('main');
  if (main) {
    applyBlogRoute(main);   // turns a 404 on a blog URL into the blog page
    decorateMain(main);
    // ...
  }
}
```

`applyBlogRoute` only runs when the server returned `404.html` (`window.isErrorPage`) and
the path is a blog URL. If an authored page exists at the same path, that page is used
instead.

Make sure your `404.html` loads `scripts/scripts.js` and sets `window.isErrorPage = true`.
The boilerplate's `404.html` already does both.

> **SEO:** these pages are served with HTTP status 404, because they are built on the
> 404 page. If search engines need to index them, see
> [Alternative: authored pages](#alternative-authored-pages).

## URLs

The examples below use `BLOG_BASE = 'blog'`. A store prefix such as `/us/blog/...` also works.

| URL | Renders |
| --- | --- |
| `/blog` | Listing of all posts |
| `/blog?q=<text>` | Search results (matches the post title) |
| `/blog/<category-identifier>` | Listing filtered to one category |
| `/blog/<category-identifier>/<post-identifier>` | Single post |

The first path segment after the base decides which page you get: 0 or 1 segments show the
listing, and 2 segments show the post. Post links are built from the post's first category
(see `blogPath()`).

## Alternative: authored pages

You can author the listing page as a normal document instead of using the router. Create a
page at `/blog` that contains this block table:

| Commerce Blog |   |
| --- | --- |
| page-size | 12 |

Post detail pages still need the router, because there is one URL per post and no document
for each one. You can combine the two approaches: author `/blog` and keep `applyBlogRoute`
for the deeper URLs. The router skips any path that has an authored page.

## Block options

**commerce-blog**

| Key | Default | Description |
| --- | --- | --- |
| `page-size` | `12` | Number of posts per page |

**commerce-blog-detail** has no options. It reads the post from the URL.

## GraphQL contract

The endpoint is called with a plain `fetch` POST (`{ query, variables }`). It does not go
through the Commerce GraphQL helpers. These are the queries it must support:

```graphql
# Listing, search (filter.title) and the slug -> id lookup
blogs(page: Int!, pageSize: Int!, sort: { field, direction }, filter: { status, title })
  { total_count total_pages page items { ...Post } }

# Category listing
blogsByCategory(categoryId: ID!, page: Int!, pageSize: Int!, sort: { field, direction })
  { total_count total_pages page items { ...Post } }

# Single post
blog(id: ID!) { ...Post content related_products { sku } }

# Sidebar
blogCategories(page: Int!, pageSize: Int!)
  { total_count items { id title identifier blog_count } }

# Comments: only approved ones (status 1) are shown
comments(postId: ID!, page: Int!, pageSize: Int!, status: Int)
  { total_count items { id parent_id author_type author_nickname text created_at } }

# New comments are stored as pending (status 2) until approved in the Admin
addComment(input: { post_id, parent_id, author_nickname, author_email, text, store_id })
  { id status }
```

The `Post` fields used are:

```graphql
id identifier title featured_img featured_img_alt status display_content
publish_time include_in_sidebar_tree store_ids
author { id name }
categories { id title identifier }
```

Notes on these fields:

- `blog(id)` takes the post's **id** (a UUID), not its identifier. To turn a URL slug into
  an id, `resolveBlogId()` scans the post list once. It caches the result in `localStorage`
  under the keys `blog:refs` and `blog:slug-ids`.
- `content` is the full post HTML. `display_content` is used for excerpts, and as a
  fallback when `content` is empty.
- `related_products.sku` is looked up in the Commerce Catalog Service
  (`CS_FETCH_GRAPHQL`) to get the name, image, price and stock status.

## Optional features

### Product shortcodes

In a post, put one or more SKUs in square brackets on a line of their own, for example
`[ABC12345]` or `[ABC12345, XYZ6789]`. That line is replaced with product cards, and 4 or
more cards are shown as a slider. This feature reuses the `product-picks` block
(`PRODUCTS_BY_SKUS_QUERY`, `buildSlider`, `fetchCatalog`, `renderCard`, `toItem`).

The detail block loads `ProductShortcodes.js` with a dynamic import. If your project has no
`product-picks` block, the import fails silently and the post renders without the cards. You
can also delete the file.

### Breadcrumb

The blocks emit a `blog/breadcrumb` event on the drop-ins event bus. Your breadcrumb block can
listen for it and show the real titles instead of URL slugs:

```js
import { events } from '@dropins/tools/event-bus.js';

events.on('blog/breadcrumb', ({ category, post }) => {
  // category: category title (listing filtered by category, or the post's category)
  // post: post title (detail page only)
}, { eager: true });
```

### Related posts on the product page

`blog-shared.js` also exports `fetchRelatedPosts(sku, externalId)`. It returns the posts
whose `related_products` include a given product, split into `{ food, articles }` by the
`food` category identifier. Use it to show related posts on the PDP.

## Customising

- **Styles:** all class names use the `commerce-blog*` prefix. The listing CSS also contains
  the shared sidebar, search and category styles, and the detail block loads it too.
- **Text:** "Search", "Categories", "Published in", "Post not found" and similar labels are
  set in the JS files. Search for them to translate them or change the wording.
- **Caching:** `CACHE_TTL_MS` (10 minutes) and `BLOG_REFS_CACHE_TTL_MS` (24 hours) in
  `blog-shared.js`.
- **Currency fallback:** `RelatedProducts.js` uses `USD` when the catalog returns no currency.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| "Page not found" on `/blog` | `applyBlogRoute(main)` must run before `decorateMain`, and `404.html` must load `scripts.js` |
| Error message in the listing | `blog-endpoint` in `config.json`, CORS on the endpoint, and the Network tab |
| "Post not found" | The URL's last segment must match a post `identifier` with `status: enabled` |
| Old data after publishing | Clear the `blog:*` keys in `localStorage`, or wait for the TTL to expire |
| No Related Products | The post's `related_products` SKUs must exist in the Catalog Service and be in stock |
