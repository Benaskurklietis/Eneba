import { validId, validPrice } from '../cart/model.js'

export const validQuoteToken = (value) => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value)
export const selectionKey = (items) => JSON.stringify(items.map(({ offer_id, quantity }) => ({ offer_id, quantity })).sort((a, b) => a.offer_id - b.offer_id))

function validPurchaseItem(item) {
  return item && validId(item.offer_id) && validId(item.product_id)
    && Number.isSafeInteger(item.quantity) && item.quantity > 0
    && validPrice(item.unit_price_cents) && Number.isSafeInteger(item.line_total_cents)
    && item.line_total_cents === item.quantity * item.unit_price_cents
    && ['product_name', 'seller_name', 'platform', 'region'].every((key) => typeof item[key] === 'string')
    && typeof item.image_path === 'string' && item.image_path.startsWith('/images/products/')
    && !/[?#\\]/.test(item.image_path) && !item.image_path.includes('..')
}

export function validQuote(quote) {
  return quote && validQuoteToken(quote.token) && quote.currency === 'EUR' && quote.can_purchase === true
    && Number.isInteger(quote.expires_at) && (quote.order_id === null || validId(quote.order_id))
    && Array.isArray(quote.items) && quote.items.length > 0 && quote.items.length <= 50
    && quote.items.every((item) => validPurchaseItem(item) && item.quantity <= 99 && Number.isSafeInteger(item.available_stock) && item.available_stock >= item.quantity && item.is_available === true)
    && Number.isSafeInteger(quote.total_cents) && quote.total_cents === quote.items.reduce((sum, item) => sum + item.line_total_cents, 0)
}

export function validOrder(order, includeKeys = true) {
  return order && validId(order.id) && order.currency === 'EUR' && typeof order.created_at === 'string' && Number.isFinite(Date.parse(order.created_at))
    && Array.isArray(order.items) && order.items.every((item) => validPurchaseItem(item)
      && (!includeKeys || (Array.isArray(item.keys) && item.keys.length === item.quantity && item.keys.every((key) => typeof key === 'string' && key.length > 0))))
    && Number.isSafeInteger(order.total_cents) && order.total_cents === order.items.reduce((sum, item) => sum + item.line_total_cents, 0)
    && order.item_count === order.items.reduce((sum, item) => sum + item.quantity, 0)
}
