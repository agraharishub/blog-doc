# Blog for Adobe Commerce

Blog adds a full **blog** to Adobe Commerce: posts, categories, authors, tags and reader comments, managed from inside the Commerce Admin and shown on your storefront. It is a paid Adobe App Builder app by 18th DigiTech and works with Adobe Commerce as a Cloud Service (SaaS) and with Adobe Commerce on Cloud / on-premise (PaaS).

To install it, see [INSTALL.md](INSTALL.md).

## What it does

- **Blog in Commerce Admin.** Manage everything under **Apps → Blog**: posts, categories, authors, tags and comments. No separate login and no extra admin to maintain
- **Rich post editor.** Visual and HTML modes, images, featured image, short and full content, publish and end dates
- **Linked to your catalog.** Pick related products for each post straight from your Commerce catalog. The storefront shows them as product cards under the post
- **Store view and customer group fields.** Tag posts, categories, authors and tags with store views, and posts with customer groups, for example to keep the values from a Magefan blog you move in. The ready-made storefront shows every enabled post to all shoppers; a custom storefront can read each item's store views (`store_ids`) from the GraphQL endpoint and filter by them
- **SEO-ready.** URL key (generated from the title when left blank), meta title, meta description and meta keywords on every post
- **Comment moderation.** Readers comment from the storefront. Comments wait as _Pending_ until you approve them, and you can reply from the Admin
- **Import and export.** CSV import and export on every tab, so you can move an existing blog in. Upload your old image folder first and the CSV import links every image it finds there: post, category and in-content images, including old store URLs. Images not uploaded can still load from your old store. You can also set all post images at once, matched to posts by image path or file name
- **SaaS and PaaS from one app.** A SaaS store and a PaaS store can share one installation. Each keeps its own posts, and the Admin edits the content of the store it is opened in
- **Your data stays in your account.** Content is stored in an App Builder Database in your own Adobe organization, in the region you choose

## Example

You want to publish a recipe post that sells the products used in it.

1. In **Apps → Blog**, add a category **Recipes** and an author **Anna**
2. In **Blog Posts**, click **Add New**: title `5 summer salads`, category **Recipes**, author **Anna**, related products **Salad bowl** and **Olive oil**. Turn on **Enable Post** and click **Create**
3. A shopper opens `/blog` on your storefront. The post is listed under **Recipes**
4. They open the post. Under the text, **Salad bowl** and **Olive oil** are shown as product cards with price and **Add to Cart**
5. They leave a comment. It appears in the **Comments** tab as _Pending_ and is not shown on the storefront yet
6. You set its status to **Approved**. The comment now shows under the post

## How it works

```
Commerce Admin                     Blog app                             Storefront
──────────────                     ────────                             ──────────
1. Write a post  ────────────────► saved in the app's database
   pick related products ◄──────── loads products, categories and
                                   store views from Commerce

                                                                        shopper opens /blog
2.                                 GraphQL endpoint                   ◄─ storefront asks for posts
                                   checks the app is installed
                                   returns enabled posts for
                                   this store (SaaS or PaaS)        ──► storefront shows the posts
                                                                        and related products

3.                                 saves the comment as Pending      ◄─ shopper posts a comment

4. Approve the comment ──────────► comment marked Approved          ──► comment shows under the post
```

1. **Write a post.** The merchant writes posts in Commerce Admin. Posts are stored in the app's own database, not in Commerce. The editor loads products, categories and store views from Commerce, so related products are picked from the real catalog
2. **Show it on the storefront.** The storefront reads the blog from the app's public GraphQL endpoint. It returns only enabled posts within their publish and end dates, enabled categories and authors, and approved comments, never email addresses, and only while the app is installed and associated with your store. The SaaS store uses the endpoint as is; the PaaS store adds `?blog_store=paas`, so each store gets its own content
3. **Collect comments.** Shoppers post comments through the same endpoint. New comments are saved as _Pending_
4. **Moderate.** Comments appear on the storefront only after the merchant approves them in the **Comments** tab

The storefront part is ready-made: blocks for Edge Delivery Services storefronts, and the `Eighteentec_Blog` module for Luma on PaaS. Other storefronts call the GraphQL endpoint directly.
