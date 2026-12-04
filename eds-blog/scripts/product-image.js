/**
 * Shared image fallback for product cards.
 *
 * Catalog Service happily returns products with no image at all (`images: []`),
 * and a URL it does return can still 404. Both cases used to leave a broken
 * image in the card: the responsive URL builders run `new URL(src, origin)`, so
 * a missing src resolves to `/undefined` and is requested as if it were a real
 * image.
 *
 * Used by the PLP/Search results (blocks/product-list-page), the header's
 * search dropdown (blocks/header), the Product Recommendations carousel
 * (blocks/product-recommendations), the Product Picks block
 * (blocks/product-picks) and the blog's related products
 * (blocks/commerce-blog-detail).
 */

/** Static asset, served from the repo root and not localized. */
export const PRODUCT_PLACEHOLDER_IMAGE = '/images/product-placeholder.jpeg';

/** Intrinsic size of that file, used as the aspect-ratio hint. */
const PLACEHOLDER_WIDTH = 1200;
const PLACEHOLDER_HEIGHT = 1200;

/**
 * Whether the catalog actually gave us an image to render.
 * @param {string} [src] image url from the catalog
 * @returns {boolean}
 */
export function hasProductImage(src) {
  return typeof src === 'string' && src.trim() !== '';
}

/**
 * Normalizes a catalog image url, which Catalog Service returns
 * protocol-relative for some stores. Returns '' when there is no image.
 * @param {string} [src] image url from the catalog
 * @returns {string}
 */
export function normalizeProductImageSrc(src) {
  if (!hasProductImage(src)) return '';
  const trimmed = src.trim();
  return trimmed.startsWith('//') ? `https:${trimmed}` : trimmed;
}

/**
 * Points an image at the placeholder. Any responsive candidates are dropped
 * first, otherwise the browser keeps picking from srcset over src.
 * @param {HTMLImageElement} image
 */
export function setProductPlaceholder(image) {
  image.removeAttribute('srcset');
  image.removeAttribute('sizes');
  image.src = PRODUCT_PLACEHOLDER_IMAGE;
  image.width = PLACEHOLDER_WIDTH;
  image.height = PLACEHOLDER_HEIGHT;
}

/**
 * Swaps in the placeholder if the catalog image fails to load. The listener
 * removes itself before swapping, so a placeholder that is itself missing
 * cannot loop.
 * @param {HTMLImageElement} image
 */
export function applyProductImageFallback(image) {
  if (!image) return;

  image.addEventListener('error', function onProductImageError() {
    image.removeEventListener('error', onProductImageError);
    setProductPlaceholder(image);
  });
}

/**
 * Shows the placeholder behind a lazy product image until the real one has
 * loaded, so a card never sits blank while its image is on the way. The
 * placeholder is a background on the image element itself: no extra markup,
 * no layout shift, and it disappears as soon as the image paints (or is
 * swapped for the placeholder by applyProductImageFallback on error).
 * @param {HTMLImageElement} image
 */
export function showPlaceholderWhileLoading(image) {
  if (!image || (image.complete && image.naturalWidth > 0)) return;
  // Product images are square, like the placeholder: the size hint makes the
  // browser reserve the box now, so the placeholder is visible (an unloaded
  // image is otherwise zero-height) and the card does not jump when it loads.
  if (!image.getAttribute('width') && !image.getAttribute('height')) {
    image.width = PLACEHOLDER_WIDTH;
    image.height = PLACEHOLDER_HEIGHT;
  }
  image.classList.add('product-image--loading');
  // Card CSS sizes images `width/height: auto`, which ignores the hint until
  // the file arrives - so size the box explicitly while loading.
  image.style.width = '100%';
  image.style.aspectRatio = `${image.width || PLACEHOLDER_WIDTH} / ${image.height || PLACEHOLDER_HEIGHT}`;
  image.style.objectFit = 'contain';
  image.style.backgroundImage = `url('${PRODUCT_PLACEHOLDER_IMAGE}')`;
  image.style.backgroundSize = 'contain';
  image.style.backgroundPosition = 'center';
  image.style.backgroundRepeat = 'no-repeat';
  const done = () => {
    image.classList.remove('product-image--loading');
    image.style.removeProperty('width');
    image.style.removeProperty('aspect-ratio');
    image.style.removeProperty('object-fit');
    image.style.removeProperty('background-image');
    image.style.removeProperty('background-size');
    image.style.removeProperty('background-position');
    image.style.removeProperty('background-repeat');
  };
  image.addEventListener('load', done, { once: true });
  image.addEventListener('error', done, { once: true });
}
