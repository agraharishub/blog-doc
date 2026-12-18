# Blog for Adobe Commerce - Installation Guide

Blog adds posts, categories, authors, tags and comments to your Commerce Admin, and serves them to your storefront.
For what the app does, see [README.md](README.md).

Follow these steps in order:

1. [Prerequisites](#1-prerequisites)
2. [Quick start installation](#2-quick-start-installation): all steps on one page
3. [Deploy the app](#3-deploy-the-app) from Adobe Exchange
4. [Install it in Commerce](#4-install-it-in-commerce)
5. [Show the blog on your storefront](#5-show-the-blog-on-your-storefront)
6. [Write your first post](#6-write-your-first-post), and [move an existing blog in](#61-move-an-existing-blog-in)
7. [Check it works](#7-check-it-works)

If something goes wrong, see [Troubleshooting](#8-troubleshooting). To update, remove or review data handling, see
[Updating](#9-updating), [Uninstall and data deletion](#10-uninstall) and [Privacy](#11-privacy).

---

## 1. Prerequisites

### 1.1 System Requirements

| Requirement                | SaaS (Adobe Commerce as a Cloud Service) | PaaS (Adobe Commerce 2.4.5 or later)                                                                                                             |
| -------------------------- | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| App Management             | Included                                 | Included on 2.4.8 and later. On 2.4.5 to 2.4.7, install Admin UI SDK 5.2.0 or later (`magento/commerce-backend-sdk`)                             |
| Authentication to Commerce | Adobe IMS, enabled by default            | [Adobe IMS for Adobe Commerce](https://experienceleague.adobe.com/en/docs/commerce-admin/start/admin/ims/adobe-ims-integration-overview) enabled |
| Storefront                 | Edge Delivery Services (EDS)             | Luma or headless                                                                                                                                 |

### 1.2 Access Requirements

- A **System Administrator** of your Adobe organization, to deploy the app from Adobe Exchange (section 3)
- A **Commerce Admin** user with access to **Apps → App Management**, to install the app (section 4)
- **EDS:** write access to your storefront GitHub repository (section 5)
- **Luma:** shell access to the Magento root, as the file-system owner (section 5)

### 1.3 Have These Ready

| What                  | Example                                                                                        | Notes                                                                 |
| --------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| Commerce API Base URL | SaaS: `https://na1.api.commerce.adobe.com/<tenant-id>/`<br>PaaS: `https://<your-domain>/rest/` | The API URL, **not** the Admin URL. Must end with `/`                 |
| Database Region       | `amer`, `emea`, `apac` or `aus`                                                                | Pick the one closest to your store. **It can never be changed later** |

> On SaaS, find the API URL in [Cloud Manager](https://experience.adobe.com/#/commerce/cloud-service/instances): open
> your instance and copy the **REST Endpoint**.

---

## 2. Quick Start Installation

1. Check the prerequisites, and have the Commerce API Base URL and the database region ready
   ([section 1](#1-prerequisites))
2. A System Administrator gets Blog from Adobe Exchange and deploys it to a workspace
   ([section 3](#3-deploy-the-app))
3. In Commerce Admin → **Apps → App Management**, associate, configure and install the app
   ([section 4](#4-install-it-in-commerce))
4. Get your blog endpoint URL ([section 5.1](#51-get-your-blog-endpoint)):
   - SaaS: use the URL as it is
   - PaaS: add `?blog_store=paas` to the end
5. Connect your storefront with the endpoint URL from step 4:
   - EDS (SaaS): copy `eds-blog/blocks/` and `eds-blog/scripts/` into your storefront repository, add `blog-endpoint`
     to `config.json`, register the blog route in `scripts/scripts.js` and publish
     ([section 5.2](#52-saas-edge-delivery-services))
   - Luma (PaaS): copy `Blog/` into `app/code/Eighteentec/Blog/`, enable the module and set the endpoint in
     **Stores → Configuration → Eighteentec → App Builder Blog** ([section 5.3](#53-paas-luma-or-headless))
   - Headless (PaaS): send GraphQL `POST` requests to the endpoint ([section 5.3](#53-paas-luma-or-headless))
6. Write your first post in **Apps → Blog** ([section 6](#6-write-your-first-post))
7. Open `/blog` on your storefront and check everything with the list in [section 7](#7-check-it-works)

Follow the steps in this order. Each step uses something the step before it produced:

| Step | Needs                                                                                                   |
| ---- | ------------------------------------------------------------------------------------------------------- |
| 2    | The prerequisites from step 1                                                                           |
| 3    | The app deployed in step 2                                                                              |
| 4    | The workspace from step 2, whose Runtime namespace is in the endpoint URL                               |
| 5    | The endpoint URL from step 4                                                                            |
| 6    | The app **Installed** in step 3, so **Apps → Blog** is in the menu                                      |
| 7    | The storefront connected in step 5 and an **Enabled** post from step 6, so the post can show on `/blog` |

---

## 3. Deploy the App

A System Administrator of your Adobe organization:

1. Gets **Blog** from Adobe Exchange
2. Opens **Adobe Exchange → Manage → App Builder Applications → Blog**
3. Clicks **Add environment**, picks a workspace and clicks **Deploy**

---

## 4. Install It in Commerce

In Commerce Admin, go to **Apps → App Management**.

1. Click **Associate App**, select the Blog project and workspace, and click **Associate**
2. On the **Blog** card, click **Configure** and fill in:
   - **Database Region**: choose it first. It cannot be changed after installing
   - **Commerce API Base URL**: from [1.3](#13-have-these-ready)
   - **Legacy Media URL**: leave empty. Only needed when you import posts from an old store and want images you did not upload to load from there ([6.1](#61-move-an-existing-blog-in))
3. Click **Save**
4. Click **Install** and wait until the card shows **Installed** (up to 2 minutes)

Then reload Commerce Admin. You now have the menu **Apps → Blog**.

---

## 5. Show the Blog on Your Storefront

The storefront files are in the [blog-doc repository](https://github.com/agraharishub/blog-doc). Download it once:

```bash
git clone https://github.com/agraharishub/blog-doc.git
```

Or open the repository page, click **Code → Download ZIP**, and unzip it. It has one folder per storefront:

```
blog-doc/
├── eds-blog/     → SaaS: Edge Delivery Services (section 5.2)
│   ├── blocks/
│   │   ├── commerce-blog/
│   │   └── commerce-blog-detail/
│   └── scripts/
│       ├── blog-route.js
│       ├── locale-utils.js
│       └── product-image.js
└── Blog/         → PaaS: Luma module Eighteentec_Blog (section 5.3)
    ├── registration.php
    ├── Block/  Controller/  Model/  Observer/  etc/
    └── view/
```

Copy only the folder for your storefront. Headless storefronts need neither.

### 5.1 Get Your Blog Endpoint

Every storefront reads the blog from this URL:

```
https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql
```

`<your-namespace>` is the Runtime namespace of the workspace from section 3. Find it in
[Adobe Developer Console](https://developer.adobe.com/console) → your project → workspace → **Runtime**.

**PaaS stores add `?blog_store=paas` to the end.** The PaaS store has its own posts, separate from SaaS:

```
https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql?blog_store=paas
```

Then do **5.2** or **5.3**, depending on your storefront.

### 5.2 SaaS: Edge Delivery Services

Make these changes in your EDS storefront repository (based on
[aem-boilerplate-commerce](https://github.com/hlxsites/aem-boilerplate-commerce)). The files come from the `eds-blog/`
folder of the blog-doc repository.

**Step 1: Copy the files.** Copy each item to your storefront repository:

| Copy from (blog-doc repository)         | To (your storefront repository) | What it is                                   |
| --------------------------------------- | ------------------------------- | -------------------------------------------- |
| `eds-blog/blocks/commerce-blog/`        | `blocks/commerce-blog/`         | Blog listing page, sidebar and search        |
| `eds-blog/blocks/commerce-blog-detail/` | `blocks/commerce-blog-detail/`  | Single post page, related products, comments |
| `eds-blog/scripts/blog-route.js`        | `scripts/blog-route.js`         | Sends `/blog` URLs to the blog blocks        |
| `eds-blog/scripts/locale-utils.js`      | `scripts/locale-utils.js`       | Date and price formatting                    |
| `eds-blog/scripts/product-image.js`     | `scripts/product-image.js`      | Product image fallback                       |

```bash
# from the root of your storefront repository
cp -r /path/to/blog-doc/eds-blog/blocks/commerce-blog        blocks/
cp -r /path/to/blog-doc/eds-blog/blocks/commerce-blog-detail blocks/
cp /path/to/blog-doc/eds-blog/scripts/blog-route.js          scripts/
cp /path/to/blog-doc/eds-blog/scripts/locale-utils.js        scripts/   # skip if you already have it
cp /path/to/blog-doc/eds-blog/scripts/product-image.js       scripts/   # skip if you already have it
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

Use your endpoint from 5.1, **without** `?blog_store=paas`. If you use the Configuration Service instead of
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

### 5.3 PaaS: Luma or Headless

Use the endpoint **with `?blog_store=paas`**.

**Headless:** send GraphQL `POST` requests to the endpoint. The query reference is in the **User Guide** tab of
**Apps → Blog**. You don't need anything else.

**Luma:** install the `Eighteentec_Blog` module from the `Blog/` folder of the blog-doc repository.

1. Copy the `Blog/` folder into `app/code/Eighteentec/`, from the Magento root:

   ```bash
   mkdir -p app/code/Eighteentec
   cp -r /path/to/blog-doc/Blog app/code/Eighteentec/
   ```

   Check that this file exists: `app/code/Eighteentec/Blog/registration.php`

2. From the Magento root, as the file-system owner, run:

   ```bash
   bin/magento module:enable Eighteentec_Blog
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy -f
   bin/magento cache:flush
   ```

   On Adobe Commerce Cloud, commit the folder and push instead. The deploy runs these commands for you.

3. In Commerce Admin, go to **Stores → Configuration → Eighteentec → App Builder Blog** and set:
   - **Enable Blog**: Yes
   - **GraphQL Endpoint URL**: your endpoint from [5.1](#51-get-your-blog-endpoint), **ending in `?blog_store=paas`**.
     The field is empty after install and is required; the example under it shows the format:

     ```
     https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql?blog_store=paas
     ```

   The other settings (posts per page, layouts and so on) can stay as they are. Click **Save Config**.

   You can change the endpoint here at any time, for example when you move to another workspace. It takes effect
   on the next page view, with no deploy. You can set it per website or store view, or from the command line:

   ```bash
   bin/magento config:set eighteentech_blog/general/graphql_endpoint "https://<your-namespace>.adobeioruntime.net/api/v1/web/BlogMenuId/blog-graphql?blog_store=paas"
   ```

   Adding `--lock-env` stores the value in `app/etc/env.php` and locks the field in the Admin.

4. Run `bin/magento cache:flush` and open `https://<your-store>/blog`

5. So that changes made in **Apps → Blog** show on the storefront at once, give the admin users who edit the blog
   the resource **App Builder Blog → Refresh storefront blog cache** (**System → Permissions → User Roles → Role
   Resources**; roles with **All** already have it). After each save, import or delete, the app then clears the
   module's cached blog data. Without it, changes appear once the **Cache Lifetime** has passed.

You don't need to add anything to the HTML Head. The module loads everything itself.

---

## 6. Write Your First Post

1. Go to **Apps → Blog**
2. In **Categories**, add a category
3. In **Authors**, add an author
4. In **Blog Posts**, click **Add New**, add a post with that category and author, turn on **Enable Post** and click
   **Create**

If products and categories don't load in the post editor, the Commerce API Base URL is wrong (see
[Troubleshooting](#8-troubleshooting)).

Open your storefront's `/blog` page. Your post should now show there.

What the storefront shows:

- A post shows when it is **Enabled** and today is between its **Publish Date** and **End Date** (both optional,
  both days included, in UTC). A post with a future publish date appears on that day
- A post opens only if it is in at least one category. A post without a category still appears in the post list,
  but its page can't be opened, so give every post a category
- Only **Enabled** categories and authors are listed
- Only **Approved** comments are shown. Author and commenter email addresses are never shown

Images you upload in the editor can be JPEG, PNG, GIF, WebP or AVIF, up to 1 MB each. SVG files are not accepted.

### 6.1 Move an Existing Blog In

Optional. Only needed if you are moving posts from another blog, such as a Magefan blog on Magento.

Your CSV usually refers to images by paths such as `magefan_blog/photo.jpg`. You can keep those images in the app
(step 1) or keep loading them from the old store (step 3). If you upload them, do it before the CSV import.

1. **Recommended: upload the images first.** Open **Blog Posts → Actions ▾ → Import Images** and tick
   **Upload images without a post to the server folder**. Click **Choose Folder** and pick your image folder, for
   example `magefan_blog`. Check that **Server folder** matches the folder in your CSV's image paths (`magefan_blog` for
   `magefan_blog/photo.jpg`; if you chose the `media` folder itself, leave it empty), then click **Import**. The result
   says how many images were uploaded and how many were already there. If posts already exist, an image that matches
   one of them is set as that post's image instead (step 4) and saved in the folder of its current image
2. **Import the data.** On each tab, open **Actions ▾** and click **Import CSV**, in this order: Authors →
   Categories → Tags → Blog Posts → Comments. Click **Export CSV** first to see the column format. Rows are matched by
   their `id` (as written by **Export CSV**), their original id (`legacy_id`) or their URL key, so importing the same
   file again updates those records instead of adding copies. If a post refers to an author, category or tag that
   can't be found, the import lists it as a warning.

   For every image path in the CSV (post image, category image and images inside the post text), the import looks
   for the same path among the images uploaded in step 1:
   - **Found:** the record uses the uploaded image. Paths given as an old store URL, such as
     `https://<old-store>/media/magefan_blog/photo.jpg` or `/media/magefan_blog/photo.jpg`, are matched too
   - **Not found:** a relative path is resolved against **Legacy Media URL** (step 3). If that setting is empty, or
     the path is already a full URL, it is kept as it is in the CSV

   The result counts the linked images, for example
   `Import complete: 20 added, 0 updated, 18 uploaded image(s) linked`

3. **Optional: load the remaining images from the old store.** In **App Management → Configure**, set **Legacy Media
   URL** to the base URL the CSV's relative paths should be resolved against (for example your old store's
   `https://<store>/media`), save, and import the CSV again
4. **Optional: set all post images at once.** Open **Blog Posts → Actions ▾ → Import Images** and click **Choose
   Folder** (for example your `magefan_blog` folder) or **Choose Images**. Each image is matched to the image path saved
   in the posts, or else by file name: the post's URL key, the file name of its current image, its title or its
   original id. Images are uploaded to the same folder as the post's current image. Check the list, then click
   **Import**. This sets post images only; images inside the post text are not changed
5. **Optional: upload images from the command line.** A developer with the app's source code and the Adobe I/O CLI can
   do step 1 without the browser. The script uploads the files directly inside the folder (not its subfolders) and
   keeps their path, for example `magefan_blog/photo.jpg`:

   ```bash
   export BLOG_IMS_TOKEN=$(aio login -b)
   node scripts/uploadLocalImages.js magefan_blog
   ```

   Files that were already uploaded are skipped. Import CSV then finds them by itself

6. **Optional: turn related product ids into SKUs.** If imported posts list related products by Magento product id,
   open **Blog Posts → Actions ▾ → Related → SKU**, enter the old store's **Magento Base URL** (for example
   `https://your-store.com`; it must be `https://`) and a Magento integration token as **Bearer Token**, check the
   result with **Preview SKUs**, then click **Update all posts**. The token is used for that request only
   and is never stored

Good to know about uploaded images:

- **Posts already imported?** Upload the images (step 1), then import the same CSV again. Existing posts are updated,
  not duplicated, but any edits made in the Admin since the first import are overwritten with the CSV's values
- **Existing files are kept.** Uploading a different image to a path that is already taken does not replace it; it is
  counted as _already there_. In step 4, the new image is saved under a new name instead
- **Names must match exactly**, including upper and lower case: `Photo.jpg` and `photo.jpg` are different files.
  Characters other than letters, digits, `.`, `_` and `-` are stored as `_` on both sides, so they still match
- **The file type can differ.** A PNG saved as `photo.jpg` is stored as `photo.png`, and the import still finds it
- **Images over 1 MB are not uploaded**; they are listed as skipped. Files that are not JPEG, PNG, GIF, WebP or AVIF,
  and hidden folders such as `.thumbs`, are left out of a chosen folder
- **Uploaded images are public**, like every image uploaded in the editor

---

## 7. Check It Works

- [ ] **Apps → App Management** shows Blog as **Installed**
- [ ] **Apps → Blog** opens and products load in the post editor
- [ ] Your post shows on the storefront
- [ ] A comment posted on the storefront shows in the **Comments** tab as _Pending_, and appears on the storefront once
      you set it to **Approved**

---

## 8. Troubleshooting

| Problem                                                                                      | Fix                                                                                                                                                                                     |
| -------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| App not listed in App Management                                                             | In Adobe Exchange → Manage, check the app is **Deployed** in the same organization                                                                                                      |
| **Partially Installed**, or "No blog database region selected yet"                           | In **Configure**, choose the Database Region, save, and click **Install** again                                                                                                         |
| "The blog database is locked to region '…'"                                                  | The database already exists in that region. Set the field back to that region                                                                                                           |
| No **Apps → Blog** menu                                                                      | Make sure the card says **Installed**, then reload Commerce Admin. On PaaS 2.4.5 to 2.4.7, the menu needs Admin UI SDK 5.2.0 or later ([1.1](#11-system-requirements))                  |
| "Not signed in" on the Blog page                                                             | Open the blog from **Apps → Blog** inside Commerce Admin, not from a direct link                                                                                                        |
| Products don't load in the post editor                                                       | The API Base URL must end with `/` and must not be the Admin URL. Wait 5 minutes after saving                                                                                           |
| Endpoint returns **403**                                                                     | The app is not installed or not associated. Redo section 4                                                                                                                              |
| A Blog page shows **401**                                                                    | Your Admin session has expired. Reload Commerce Admin and open **Apps → Blog** again                                                                                                    |
| Storefront shows no posts                                                                    | Check the post is **Enabled**, its Publish Date is not in the future and its End Date has not passed, and the endpoint URL matches 5.1                                                  |
| Image upload fails                                                                           | Use JPEG, PNG, GIF, WebP or AVIF, up to 1 MB. SVG is not accepted                                                                                                                       |
| Import CSV links no uploaded images, or fewer than expected                                  | Upload the images **before** importing (6.1 step 1), then import the CSV again. The **Server folder** and file names must match the CSV's paths exactly, including upper and lower case |
| Import Images says an image is "already there"                                               | A file already exists at that path and was kept. To use the new image, rename it and the path in the CSV                                                                                |
| Export download link doesn't work                                                            | Export links expire after 1 hour. Click **Export CSV** again                                                                                                                            |
| Storefront says "Too many comments"                                                          | Each visitor can post 5 comments every 10 minutes. Wait and try again                                                                                                                   |
| Related → SKU says the URL must be public https                                              | Use the store's public `https://` address. Local and private network addresses are refused                                                                                              |
| EDS: "Page not found" on `/blog`                                                             | `applyBlogRoute(main)` must be in `scripts/scripts.js` before `decorateMain(main)` (5.2 step 3)                                                                                         |
| EDS: console says ``blog: `blog-endpoint` is not set in config.json``                        | Add `blog-endpoint` to `config.json` under `public` → `default` (5.2 step 2)                                                                                                            |
| PaaS storefront shows the wrong posts, or none                                               | Add `?blog_store=paas` to the endpoint                                                                                                                                                  |
| Luma: `Module 'Eighteentec_Blog' was not found`                                              | `registration.php` must be at `app/code/Eighteentec/Blog/registration.php`                                                                                                              |
| Luma: blog shows no posts and `var/log/system.log` says "GraphQL endpoint is not configured" | Set **GraphQL Endpoint URL** in **Stores → Configuration → Eighteentec → App Builder Blog** (5.3 Luma step 3)                                                                           |
| Luma: `/blog` gives 404 or no **Blog** menu link                                             | Run the commands in 5.3 Luma step 2, set **Enable Blog** to Yes, flush the cache                                                                                                        |
| Luma: changes in **Apps → Blog** show late on the storefront                                 | Give the admin role **App Builder Blog → Refresh storefront blog cache** (5.3 step 5), or flush the cache                                                                               |
| A comment doesn't show on the storefront                                                     | New comments are _Pending_. Approve them in the **Comments** tab                                                                                                                        |

Still stuck? Contact 18th DigiTech at [support@18dapps.com](mailto:support@18dapps.com) with: SaaS or PaaS, your Commerce version, the app version
(on the App Management card), and the exact error message or a screenshot.

---

## 9. Updating

The System Administrator deploys the new version from **Adobe Exchange → Manage → App Builder Applications → Blog**.
Your posts and settings are kept.

## 10. Uninstall

1. Remove the blog from your storefront:
   - EDS: delete `blocks/commerce-blog/`, `blocks/commerce-blog-detail/` and `scripts/blog-route.js`, remove the
     `applyBlogRoute` import and call from `scripts/scripts.js` and the `blog-endpoint` line from `config.json`, then push
   - Luma: run `bin/magento module:disable Eighteentec_Blog`, delete `app/code/Eighteentec/Blog/`, then
     `bin/magento setup:upgrade && bin/magento cache:flush`
2. In **Apps → App Management**, click **Uninstall** on the Blog card, then **Unassociate**

Your blog content is **kept**. If you reinstall in the same workspace, it is all still there.

### 10.1 Delete Your Blog Data

To delete the blog content yourself, do this **before** uninstalling:

1. Open **Apps → Blog**
2. On each tab, in this order: Comments → Blog Posts → Tags → Authors → Categories, open **Actions ▾**, click
   **Delete All** and confirm. This cannot be undone, so click **Export CSV** first if you may need the data
3. If one installation serves both a SaaS and a PaaS store, repeat this in the Admin of each store. Each store's
   content is deleted separately

Also deleted or removed automatically:

- **CSV exports** are deleted 24 hours after they are created
- **Images** you uploaded stay at their public URLs. To have them removed, contact
  [support@18dapps.com](mailto:support@18dapps.com)

A developer with access to the workspace can instead clear a store's data in one step with the Adobe I/O CLI:

```bash
aio rt action invoke BlogMenuId/blog-reset -p confirm RESET -p dropCurrent true -r                  # SaaS store
aio rt action invoke BlogMenuId/blog-reset -p confirm RESET -p dropCurrent true -p blog_store paas -r  # PaaS store
```

## 11. Privacy

**Where data is stored.** All blog data is stored in an App Builder Database in your own Adobe organization, in the
region you chose. It is never moved to another region and is not sent to 18th DigiTech or any other third party.

**What is stored:**

- Blog content: posts, categories, authors, tags and their settings
- For authors: name, email, role, biography and image
- For comments: the nickname, email and text the commenter enters, the Commerce customer id if the storefront sends
  one, and a one-way hash of the commenter's IP address, used only to limit how often comments can be posted

**What is public.** The storefront endpoint needs no login, so anyone can read what it returns: enabled posts within
their publish dates, enabled categories and authors (without email), and approved comments (nickname and text only,
without email or customer id). Images you upload are served from public URLs.

**What stays private.** Draft, disabled and scheduled posts, pending and rejected comments, and all email addresses
are only visible in **Apps → Blog**. CSV exports are stored privately, downloaded through a link that expires after
1 hour, and deleted after 24 hours.

**Access to Commerce.** The app signs in to Commerce with Adobe IMS: on SaaS with the app's own service credential,
on PaaS with the session of the admin who opened **Apps → Blog**. It only reads store views, customer groups and
products (for the related-products search). You never enter Commerce passwords. The only credential you may ever
type is a Magento integration token in the optional **Related → SKU** tool ([6.1](#61-move-an-existing-blog-in));
it is used for that request only and is never stored or logged.

**Deleting data.** See [10.1 Delete your blog data](#101-delete-your-blog-data).
