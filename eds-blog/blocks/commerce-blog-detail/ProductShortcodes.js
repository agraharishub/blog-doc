// Product shortcodes in post content: an author writes the SKU in square
// brackets on a line of its own - `[ABC12345]`, or several, `[ABC12345]
// [XYZ6789]` / `[ABC12345, XYZ6789]` - and that line is replaced by the same
// product cards as the site's other product sliders (product-picks): image,
// "% OFF RRP" badge on packs, pack summary, prices, Add to Cart, wishlist.
// Four or more become a slider, as the PDP packs section does.
//
// Only a line made up entirely of SKU tokens is treated as a shortcode, so
// bracketed asides in the copy ("…[and will lead to]…") are left alone.
import { loadCSS } from '../../scripts/aem.js';
import { fetchPlaceholders } from '../../scripts/commerce.js';
import {
  PRODUCTS_BY_SKUS_QUERY, buildSlider, fetchCatalog, renderCard, toItem,
} from '../product-picks/product-picks.js';

const SKU = '[A-Za-z]{2,4}\\d{3,}[A-Za-z0-9-]*';
const TOKEN_RE = new RegExp(`\\[\\s*(${SKU}(?:\\s*,\\s*${SKU})*)\\s*\\]`, 'g');
const LINE_RE = new RegExp(`^(?:\\[\\s*${SKU}(?:\\s*,\\s*${SKU})*\\s*\\][\\s,]*)+$`);
const SLIDER_THRESHOLD = 4;

// Luma's Page Builder text keeps a run of &nbsp; for centring; collapse it.
const normalize = (text) => text.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();

function skusIn(text) {
  return [...text.matchAll(TOKEN_RE)]
    .flatMap((match) => match[1].split(','))
    .map((sku) => sku.trim())
    .filter(Boolean);
}

// The innermost elements whose whole text is SKU tokens.
function findShortcodeLines(root) {
  const lines = new Set();
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
  let node = walker.nextNode();
  while (node) {
    if (TOKEN_RE.test(node.nodeValue)) {
      const line = node.parentElement;
      if (line && line !== root && LINE_RE.test(normalize(line.textContent))) lines.add(line);
    }
    TOKEN_RE.lastIndex = 0;
    node = walker.nextNode();
  }
  return [...lines];
}

async function renderProducts(line, skus, labels) {
  const data = await fetchCatalog(PRODUCTS_BY_SKUS_QUERY, {
    skus: skus.map((sku) => sku.toLowerCase()),
  });
  const bySku = new Map((data?.products || []).filter(Boolean)
    .map((product) => [product.sku.toLowerCase(), toItem(product)]));
  const products = skus.map((sku) => bySku.get(sku.toLowerCase())).filter(Boolean);
  // An unknown or disabled SKU leaves nothing behind, never the raw "[SKU]".
  if (!products.length) {
    line.remove();
    return;
  }

  const section = document.createElement('div');
  section.className = 'product-picks commerce-blog-detail__product-shortcode';
  const list = document.createElement('div');
  list.className = 'product-picks__list';
  list.dataset.count = products.length;
  products.forEach((product) => list.append(renderCard(product, labels)));
  section.append(products.length >= SLIDER_THRESHOLD ? buildSlider(list) : list);
  line.replaceWith(section);
}

/**
 * Replaces the product shortcodes in a post body with product cards, and
 * drops the empty Page Builder "Products" elements Luma filled in on the
 * server (they render nothing here).
 * @param {HTMLElement} body - The post body
 */
export default async function decorateProductShortcodes(body) {
  body.querySelectorAll('[data-content-type="products"]').forEach((el) => {
    if (!normalize(el.textContent) && !el.querySelector('img, a')) el.remove();
  });

  const lines = findShortcodeLines(body);
  if (!lines.length) return;

  // Hidden until the cards replace them, so "[ABC12345]" never flashes up.
  lines.forEach((line) => { line.hidden = true; });
  loadCSS(`${window.hlx.codeBasePath}/blocks/product-picks/product-picks.css`);
  const labels = await fetchPlaceholders();

  await Promise.all(lines.map((line) => renderProducts(line, skusIn(line.textContent), labels)
    .catch((error) => {
      // eslint-disable-next-line no-console
      console.error('commerce-blog-detail: failed to load shortcode products', error);
      line.remove();
    })));
}
