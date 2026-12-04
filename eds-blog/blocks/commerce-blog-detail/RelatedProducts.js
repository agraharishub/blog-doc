import { h } from '@dropins/tools/preact.js';
import {
  Button, Icon, InLineAlert, provider as UI,
} from '@dropins/tools/components.js';
import * as cartApi from '@dropins/storefront-cart/api.js';
import { CS_FETCH_GRAPHQL, getProductLink, rootLink } from '../../scripts/commerce.js';
import { formatCurrency } from '../../scripts/locale-utils.js';
import { normalizeSku } from '../commerce-blog/blog-shared.js';
import {
  normalizeProductImageSrc,
  PRODUCT_PLACEHOLDER_IMAGE,
  applyProductImageFallback,
} from '../../scripts/product-image.js';

// Registers the cart dropin so cartApi.addProductsToCart works from this
// block even on a page where nothing else has initialized the cart yet.
import '../../scripts/initializers/cart.js';

const PRODUCTS_BY_SKUS_QUERY = /* GraphQL */ `
  query ProductsBySkus($skus: [String]) {
    products(skus: $skus) {
      __typename
      sku
      name
      urlKey
      images { url roles }
      ... on SimpleProductView {
        inStock
        price { final { amount { value currency } } }
      }
    }
  }
`;

function formatMoney(value, currency) {
  return formatCurrency(value, currency || 'USD');
}

// Same full-screen success/error toast pattern as product-list-page.js's
// add-to-cart (see its $alert / .search__alert) — one shared overlay node
// reused across every card's button rather than one per card.
let currentAlert = null;

function showAddToCartAlert($alert, product) {
  currentAlert?.remove();

  const description = h(
    'span',
    null,
    `You added ${product?.name || 'this product'} to your `,
    h('a', { href: rootLink('/cart') }, 'shopping cart'),
    '.',
  );

  UI.render(InLineAlert, {
    description,
    icon: h(Icon, { source: 'Check' }),
    'aria-live': 'polite',
    role: 'status',
    onDismiss: () => currentAlert?.remove(),
  })($alert).then((alert) => {
    currentAlert = alert;
    setTimeout(() => currentAlert?.remove(), 5000);
  });
}

function showAddToCartError($alert, error) {
  currentAlert?.remove();

  UI.render(InLineAlert, {
    heading: 'Error',
    description: error?.message,
    icon: h(Icon, { source: 'Warning' }),
    'aria-live': 'assertive',
    role: 'alert',
    onDismiss: () => currentAlert?.remove(),
  })($alert).then((alert) => {
    currentAlert = alert;
    setTimeout(() => currentAlert?.remove(), 5000);
  });
}

// These are catalog-service simple products (see PRODUCTS_BY_SKUS_QUERY) —
// no bundle option-resolution to worry about, unlike e.g. product-picks.js's
// version of this button, so this can go straight to the cart API.
function renderAddToCart(product, target, $alert) {
  const label = 'Add to Cart';
  let button = null;

  const setState = (props) => {
    if (button) button.setProps((prev) => ({ ...prev, ...props }));
  };

  UI.render(Button, {
    children: label,
    icon: Icon({ source: 'Cart' }),
    variant: 'primary',
    disabled: product.inStock === false,
    onClick: async (event) => {
      event.stopPropagation();
      setState({ children: 'Adding...', disabled: true });

      let succeeded = false;
      try {
        await cartApi.addProductsToCart([{ sku: product.sku, quantity: 1 }]);
        succeeded = true;
        setState({ children: 'Added' });
        showAddToCartAlert($alert, product);
      } catch (err) {
        // eslint-disable-next-line no-console
        console.error('commerce-blog-detail: failed to add to cart', product.sku, err);
        showAddToCartError($alert, err);
      } finally {
        if (succeeded) {
          await new Promise((resolve) => { setTimeout(resolve, 2000); });
        }
        setState({ children: label, disabled: product.inStock === false });
      }
    },
  })(target).then((btn) => {
    button = btn;
  }).catch((err) => {
    // eslint-disable-next-line no-console
    console.error('commerce-blog-detail: failed to render add-to-cart button', err);
  });
}

function renderProductCard(product, $alert) {
  const url = getProductLink(product.urlKey);
  // Images served from AEM Assets carry no roles, so asking only for the
  // "thumbnail" role came back empty and every card showed the placeholder.
  // The thumbnail is still preferred where one is set.
  const images = product.images || [];
  const thumbnail = images.find((img) => img?.roles?.includes('thumbnail')) || images[0];
  const image = normalizeProductImageSrc(thumbnail?.url) || PRODUCT_PLACEHOLDER_IMAGE;
  const amount = product.price?.final?.amount;

  const card = document.createElement('article');
  card.className = 'commerce-blog-detail__product-card';
  card.innerHTML = `
    <a class="commerce-blog-detail__product-media" href="${url}">
      <img src="${image}" alt="${product.name || ''}" loading="lazy" />
    </a>
    <div class="commerce-blog-detail__product-body">
      <h3 class="commerce-blog-detail__product-name"><a href="${url}">${product.name || ''}</a></h3>
      ${amount ? `<p class="commerce-blog-detail__product-price">${formatMoney(amount.value, amount.currency)}</p>` : ''}
      <div class="commerce-blog-detail__product-add-to-cart"></div>
    </div>
  `;

  applyProductImageFallback(card.querySelector('img'));
  renderAddToCart(product, card.querySelector('.commerce-blog-detail__product-add-to-cart'), $alert);
  return card;
}

// Matches the gap in .commerce-blog-detail__product-track (commerce-blog-detail.css)
// so the prev/next buttons scroll exactly one card at a time.
const SLIDE_GAP = 15;

function renderCarousel(products, $alert) {
  const carousel = document.createElement('div');
  carousel.className = 'commerce-blog-detail__product-carousel';

  const track = document.createElement('div');
  track.className = 'commerce-blog-detail__product-track';
  products.forEach((product) => {
    const slide = document.createElement('div');
    slide.className = 'commerce-blog-detail__product-slide';
    slide.append(renderProductCard(product, $alert));
    track.append(slide);
  });

  const makeNav = (dir, label) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `commerce-blog-detail__product-nav commerce-blog-detail__product-nav--${dir > 0 ? 'next' : 'prev'}`;
    btn.setAttribute('aria-label', label);
    btn.innerHTML = `<span aria-hidden="true">${dir > 0 ? '›' : '‹'}</span>`;
    btn.addEventListener('click', () => {
      const slide = track.querySelector('.commerce-blog-detail__product-slide');
      const amount = (slide ? slide.getBoundingClientRect().width : track.clientWidth) + SLIDE_GAP;
      track.scrollBy({ left: dir * amount, behavior: 'smooth' });
    });
    return btn;
  };

  const prev = makeNav(-1, 'Previous');
  const next = makeNav(1, 'Next');

  const updateNavState = () => {
    const scrollable = track.scrollWidth > track.clientWidth + 1;
    carousel.classList.toggle('is-scrollable', scrollable);
    prev.disabled = track.scrollLeft <= 0;
    next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 1;
  };
  track.addEventListener('scroll', updateNavState, { passive: true });
  window.addEventListener('resize', updateNavState);
  requestAnimationFrame(updateNavState);

  carousel.append(prev, track, next);
  return carousel;
}

// The Catalog Service refuses a products(skus) lookup of more than 100 SKUs
// outright ("SKU count exceeds the maximum allowed"), and a post can carry
// hundreds - region and varietal posts list 200-600 - so they are looked up
// in batches.
const SKU_BATCH_SIZE = 100;

// As on Luma: the in-stock single products (never packs), in the order the
// post lists them, at most this many.
const MAX_RELATED_PRODUCTS = 10;

async function fetchProductsBySkus(skus) {
  const batches = [];
  for (let i = 0; i < skus.length; i += SKU_BATCH_SIZE) {
    batches.push(skus.slice(i, i + SKU_BATCH_SIZE));
  }
  const results = await Promise.all(batches.map(async (batch) => {
    const res = await CS_FETCH_GRAPHQL.fetchGraphQl(PRODUCTS_BY_SKUS_QUERY, {
      method: 'POST',
      variables: { skus: batch },
    });
    if (res?.errors?.length) throw new Error(res.errors[0]?.message || 'Failed to load related products');
    return (res?.data?.products || []).filter(Boolean);
  }));
  return results.flat();
}

/**
 * Renders the "Related Products" carousel into `root` for the given post,
 * resolved from `post.related_products` via the Commerce Catalog Service
 * (the blog GraphQL only carries the SKU; name/image/price come from here).
 * Hides `root` entirely when there are no resolvable products.
 */
export async function decorateRelatedProducts(root, post) {
  root.innerHTML = '';
  root.hidden = true;

  const skus = [...new Set(
    (post?.related_products || [])
      .map((rp) => normalizeSku(rp.sku))
      .filter(Boolean),
  )];
  if (!skus.length) return;

  let products;
  try {
    const position = new Map(skus.map((sku, i) => [sku, i]));
    products = (await fetchProductsBySkus(skus))
      .filter((product) => product.__typename === 'SimpleProductView' && product.inStock)
      .sort((a, b) => (position.get(normalizeSku(a.sku)) ?? Infinity)
        - (position.get(normalizeSku(b.sku)) ?? Infinity))
      .slice(0, MAX_RELATED_PRODUCTS);
  } catch (err) {
    // eslint-disable-next-line no-console
    console.error('commerce-blog-detail: failed to load related products', err);
    return;
  }

  if (!products.length) return;

  const heading = document.createElement('h2');
  heading.className = 'commerce-blog-detail__product-heading';
  heading.textContent = 'Related Products';

  const $alert = document.createElement('div');
  $alert.className = 'commerce-blog-detail__product-alert';

  root.innerHTML = '';
  root.append(heading, renderCarousel(products, $alert), $alert);
  root.hidden = false;
}
