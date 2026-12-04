/**
 * Locale helpers used by the blog blocks.
 *
 * The locale comes from `locale` in config.json, then the document language,
 * then `en-US`. If your project already has a scripts/locale-utils.js, keep
 * yours and make sure it exports `formatDate` and `formatCurrency`.
 */
import { getConfigValue } from '@dropins/tools/lib/aem/configs.js';

const DEFAULT_LOCALE = 'en-US';

/**
 * @returns {string} BCP 47 locale tag
 */
export function getStoreLocale() {
  let configured;
  try {
    configured = getConfigValue('locale');
  } catch {
    configured = null;
  }
  return configured || document.documentElement.lang || DEFAULT_LOCALE;
}

/**
 * Formats a monetary amount in the store locale.
 * @param {number|string} value amount to format
 * @param {string} [currency] ISO 4217 currency code (defaults to USD)
 * @param {Intl.NumberFormatOptions} [options] extra `Intl.NumberFormat` options
 * @returns {string} formatted amount, or '' when the value is not a number
 */
export function formatCurrency(value, currency, options = {}) {
  const amount = Number(value);
  if (value === null || value === undefined || value === '' || !Number.isFinite(amount)) return '';

  try {
    return new Intl.NumberFormat(getStoreLocale(), {
      style: 'currency',
      currency: currency || 'USD',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
      ...options,
    }).format(amount);
  } catch {
    return `${currency || '$'}${amount.toFixed(2)}`;
  }
}

/**
 * Formats a date as dd/mm/yyyy. Change the order here for another format.
 * @param {string} value An ISO date/datetime string, or "YYYY-MM-DD HH:MM:SS"
 * @returns {string} "dd/mm/yyyy", or the original value if it doesn't parse
 */
export function formatDate(value) {
  if (!value) return '';
  const date = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return value;
  const day = String(date.getDate()).padStart(2, '0');
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const year = date.getFullYear();
  return `${day}/${month}/${year}`;
}
