# Blog for Adobe Commerce - Installation Guide

Blog adds posts, categories, authors, tags and comments to your Commerce Admin, and serves them to your storefront.
For what the app does, see [README.md](README.md).

Follow these steps in order:

1. [Prerequisites](#1-prerequisites)
2. [Deploy the app](#2-deploy-the-app) from Adobe Exchange
3. [Install it in Commerce](#3-install-it-in-commerce)
4. [Show the blog on your storefront](#4-show-the-blog-on-your-storefront)
5. [Write your first post](#5-write-your-first-post)
6. [Check it works](#6-check-it-works)

If something goes wrong, see [Troubleshooting](#7-troubleshooting).

---

## 1. Prerequisites

### 1.1 System Requirements

| Requirement                | SaaS (Adobe Commerce as a Cloud Service) | PaaS (Adobe Commerce 2.4.5 or later)                                   |
| -------------------------- | ---------------------------------------- | ---------------------------------------------------------------------- |
| App Management             | Included                                 | Included on 2.4.8 and later. On 2.4.5 to 2.4.7, install Admin UI SDK 4.2.0 or later (`magento/commerce-backend-sdk`) |
| Authentication to Commerce | Adobe IMS, enabled by default            | [Adobe IMS for Adobe Commerce](https://experienceleague.adobe.com/en/docs/commerce-admin/start/admin/ims/adobe-ims-integration-overview) enabled |
| Storefront                 | Edge Delivery Services (EDS)             | Luma or headless                                                       |

### 1.2 Access Requirements

- A **System Administrator** of your Adobe organization, to deploy the app from Adobe Exchange (step 2)
- A **Commerce Admin** user with access to **Apps → App Management**, to install the app (step 3)
- **EDS:** write access to your storefront GitHub repository (step 4)
- **Luma:** shell access to the Magento root, as the file-system owner (step 4)

### 1.3 Have These Ready

| What                  | Example                                            | Notes                                                       |
| --------------------- | -------------------------------------------------- | ----------------------------------------------------------- |
| Commerce API Base URL | SaaS: `https://na1.api.commerce.adobe.com/<tenant-id>/`<br>PaaS: `https://<your-domain>/rest/` | The API URL, **not** the Admin URL. Must end with `/` |
| Database Region       | `amer`, `emea`, `apac` or `aus`                    | Pick the one closest to your store. **It can never be changed later** |

> On SaaS, find the API URL in [Cloud Manager](https://experience.adobe.com/#/commerce/cloud-service/instances): open
> your instance and copy the **REST Endpoint**.

---

## 2. Deploy the App

A System Administrator of your Adobe organization:

1. Gets **Blog** from Adobe Exchange
2. Opens **Adobe Exchange → Manage → App Builder Applications → Blog**
3. Clicks **Add environment**, picks a workspace and clicks **Deploy**

---

## 3. Install It in Commerce

In Commerce Admin, go to **Apps → App Management**.

1. Click **Associate App**, select the Blog project and workspace, and click **Associate**
2. On the **Blog** card, click **Configure** and fill in:
   - **Database Region**: choose it first. It cannot be changed after installing
   - **Commerce API Base URL**: from [1.3](#13-have-these-ready)
   - **Legacy Media URL**: leave empty (only needed when importing posts from an old store)
3. Click **Save**
4. Click **Install** and wait until the card shows **Installed** (up to 2 minutes)

Then reload Commerce Admin. You now have the menu **Apps → Blog**.

---

## 4. Show the Blog on Your Storefront

### 4.1 Get Your Blog Endpoint

Every storefront reads the blog from this URL:

```
https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql
```

`<your-namespace>` is the Runtime namespace of the workspace from step 2. Find it in
[Adobe Developer Console](https://developer.adobe.com/console) → your project → workspace → **Runtime**.

**PaaS stores add `?blog_store=paas` to the end.** The PaaS store has its own posts, separate from SaaS:

```
https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql?blog_store=paas
```


Then do **4.2** or **4.3**, depending on your storefront.

### 4.2 SaaS: Edge Delivery Services

Make these changes in your EDS storefront repository . The 18th Digitech blog package has
two folders, `blocks/` and `scripts/`.

**Step 1: Copy the files.** Copy each item from the blog package to the same path in your storefront repository:

| Copy from (blog package)       | To (your storefront repository) | What it is                                   |
| ------------------------------ | ------------------------------- | -------------------------------------------- |
| `blocks/commerce-blog/`        | `blocks/commerce-blog/`         | Blog listing page, sidebar and search        |
| `blocks/commerce-blog-detail/` | `blocks/commerce-blog-detail/`  | Single post page, related products, comments |
| `scripts/blog-route.js`        | `scripts/blog-route.js`         | Sends `/blog` URLs to the blog blocks        |
| `scripts/locale-utils.js`      | `scripts/locale-utils.js`       | Date and price formatting                    |
| `scripts/product-image.js`     | `scripts/product-image.js`      | Product image fallback                       |

```bash
# from the root of your storefront repository
cp -r /path/to/blog-package/blocks/commerce-blog        blocks/
cp -r /path/to/blog-package/blocks/commerce-blog-detail blocks/
cp /path/to/blog-package/scripts/blog-route.js          scripts/
cp /path/to/blog-package/scripts/locale-utils.js        scripts/   # skip if you already have it
cp /path/to/blog-package/scripts/product-image.js       scripts/   # skip if you already have it
```

If `scripts/locale-utils.js` or `scripts/product-image.js` already exist in your repository, keep yours.

Keep the folder names exactly as they are. EDS loads a block by its folder name.

**Step 2: Add the endpoint to `config.json`.** Open `config.json` at the root of your storefront repository and add
the `blog-endpoint` line inside `public` → `default`:

```diff
  {
    "public": {
      "default": {
        "commerce-endpoint": "...",
+       "blog-endpoint": "https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql",
        "headers": { ... }
      }
    }
  }
```

Use your endpoint from 4.1, **without** `?blog_store=paas`. If you use the Configuration Service instead of
`config.json`, add the same `blog-endpoint` key there.

**Step 3: Register the blog route in `scripts/scripts.js`.** Add the import at the top, and call `applyBlogRoute(main)`
inside `loadEager()`, **before** `decorateMain(main)`:

```diff
  import { ... } from './aem.js';
+ import { applyBlogRoute } from './blog-route.js';

  async function loadEager(doc) {
    ...
    const main = doc.querySelector('main');
    if (main) {
+     applyBlogRoute(main);
      decorateMain(main);
      ...
```

The blog pages are built on your `404.html`. The boilerplate's `404.html` already has what they need
(`window.isErrorPage = true` and it loads `scripts/scripts.js`), so don't change it.

**Step 4: Publish.** Commit and push to your publish branch (usually `main`):

```bash
git add blocks/commerce-blog blocks/commerce-blog-detail scripts/blog-route.js scripts/locale-utils.js scripts/product-image.js scripts/scripts.js config.json
git commit -m "Add blog"
git push origin main
```

Check it on `https://main--<repo>--<owner>.aem.page/blog`, then publish to `.aem.live`.

Result in your storefront repository:

```
<storefront-repo>/
├── blocks/
│   ├── commerce-blog/            ← new
│   └── commerce-blog-detail/     ← new
├── scripts/
│   ├── blog-route.js             ← new
│   ├── locale-utils.js           ← new (if you didn't have it)
│   ├── product-image.js          ← new (if you didn't have it)
│   └── scripts.js                ← edited (step 3)
├── 404.html                      (unchanged)
└── config.json                   ← edited (step 2)
```

### 4.3 PaaS: Luma or Headless

Use the endpoint **with `?blog_store=paas`**.

**Headless:** send GraphQL `POST` requests to the endpoint. The query reference is in the **User Guide** tab of
**Apps → Blog**. You don't need anything else.

**Luma:** install the `Eighteentech_Blog` module.

1. Copy the module folder so that this file exists: `app/code/Eighteentech/Blog/registration.php`

2. From the Magento root, as the file-system owner, run:

   ```bash
   bin/magento module:enable Eighteentech_Blog
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy -f
   bin/magento cache:flush
   ```

   On Adobe Commerce Cloud, commit the folder and push instead. The deploy runs these commands for you.

3. In Commerce Admin, go to **Stores → Configuration → Eighteentech → App Builder Blog** and set:
   - **Enable Blog**: Yes
   - **GraphQL Endpoint URL**: your endpoint **ending in `?blog_store=paas`**. Replace the sample URL that is there
     by default

   The other settings (posts per page, layouts and so on) can stay as they are. Click **Save Config**.

4. Run `bin/magento cache:flush` and open `https://<your-store>/blog`

You don't need to add anything to the HTML Head. The module loads everything itself.

---

## 5. Write Your First Post

1. Go to **Apps → Blog**
2. In **Categories**, add a category
3. In **Authors**, add an author
4. In **Blog Posts**, add a post with that category and author, set it to **Enabled** and click **Save**

If products and categories don't load in the post editor, the Commerce API Base URL is wrong (see
[Troubleshooting](#7-troubleshooting)).

**Moving an old blog in?** Use **Import CSV** on each tab in this order: Authors → Categories → Tags → Posts. Click
**Export CSV** first to see the column format.

Run the `curl` test from 4.1 again. It should now list your post, and the post should show on your storefront.

---

## 6. Check It Works

- [ ] **Apps → App Management** shows Blog as **Installed**
- [ ] **Apps → Blog** opens and products load in the post editor
- [ ] The `curl` test lists your post
- [ ] Your post shows on the storefront
- [ ] A comment posted on the storefront shows in the **Comments** tab as *Pending*, and appears on the storefront once
      you set it to **Approved**

---

## 7. Troubleshooting

| Problem                                              | Fix                                                                                     |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------- |
| App not listed in App Management                     | In Adobe Exchange → Manage, check the app is **Deployed** in the same organization      |
| **Partially Installed**, or "No database region"     | In **Configure**, choose the Database Region, save, and click **Install** again         |
| "Database Region is locked to '…'"                   | The database already exists in that region. Set the field back to that region           |
| No **Apps → Blog** menu                              | Make sure the card says **Installed**, then reload Commerce Admin                       |
| "Not signed in" on the Blog page                     | Open the blog from **Apps → Blog** inside Commerce Admin, not from a direct link        |
| Products don't load in the post editor               | The API Base URL must end with `/` and must not be the Admin URL. Wait 5 minutes after saving |
| Endpoint returns **403**                             | The app is not installed or not associated. Redo step 3                                 |
| Storefront shows no posts                            | Check the post is **Enabled** and run the `curl` test                                   |
| EDS: "Page not found" on `/blog`                      | `applyBlogRoute(main)` must be in `scripts/scripts.js` before `decorateMain(main)` (4.2 step 3) |
| EDS: console says `blog-endpoint is not set`         | Add `blog-endpoint` to `config.json` under `public` → `default` (4.2 step 2)            |
| PaaS storefront shows the wrong posts, or none       | Add `?blog_store=paas` to the endpoint                                                  |
| Luma: `Module 'Eighteentech_Blog' was not found`     | `registration.php` must be at `app/code/Eighteentech/Blog/registration.php`             |
| Luma: `/blog` gives 404 or no **Blog** menu link     | Run the commands in 4.3 Luma step 2, set **Enable Blog** to Yes, flush the cache   |
| A comment doesn't show on the storefront             | New comments are *Pending*. Approve them in the **Comments** tab                        |

Still stuck? Contact 18th Digitech at `<support email>` with: SaaS or PaaS, your Commerce version, the app version
(on the App Management card), and the exact error message or a screenshot.

---

## 8. Updating

The System Administrator deploys the new version from **Adobe Exchange → Manage → App Builder Applications → Blog**.
Your posts and settings are kept.

## 9. Uninstall

1. Remove the blog from your storefront:
   - EDS: delete `blocks/commerce-blog/`, `blocks/commerce-blog-detail/` and `scripts/blog-route.js`, remove the
     `applyBlogRoute` import and call from `scripts/scripts.js` and the `blog-endpoint` line from `config.json`, then push
   - Luma: run `bin/magento module:disable Eighteentech_Blog`, delete `app/code/Eighteentech/Blog/`, then
     `bin/magento setup:upgrade && bin/magento cache:flush`
2. In **Apps → App Management**, click **Uninstall** on the Blog card, then **Unassociate**

Your blog content is **kept**. If you reinstall in the same workspace, it is all still there. To delete it for good,
contact 18th Digitech support.

## 10. Privacy

- Blog data is stored in the region you chose and never moved
- The app signs in to Commerce with Adobe IMS. You never enter Commerce passwords
- Comments store the name and email the commenter types in
