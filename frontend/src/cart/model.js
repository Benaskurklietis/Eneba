export const CART_KEY = 'benas-market-cart-v1'
export const MAX_LINES = 50
export const MAX_QUANTITY = 99
const MAX_INTEGER = 2147483647
export const validId = (value) => Number.isInteger(value) && value > 0 && value <= MAX_INTEGER
export const validPrice = validId

// localStorage is only a list of selections. Discard all unrecognized data;
// even the optional price reference is never used to calculate a total.
export function parseCart(raw) {
  if (raw === null) return { items: [], notice: '' }
  const notice = 'Some saved cart data was invalid and has been discarded.'
  try {
    if (typeof raw !== 'string' || raw.length > 25000) throw new Error('Invalid cart size')
    const value = JSON.parse(raw)
    if (value?.version !== 1 || !Array.isArray(value.items)) throw new Error('Invalid cart format')
    const items = []
    const ids = new Set()
    let discarded = false
    for (const item of value.items) {
      if (!item || !validId(item.offer_id) || !validId(item.product_id)
        || !Number.isInteger(item.quantity) || item.quantity < 1 || item.quantity > MAX_QUANTITY
        || ids.has(item.offer_id) || items.length >= MAX_LINES) { discarded = true; continue }
      ids.add(item.offer_id)
      const clean = { offer_id: item.offer_id, product_id: item.product_id, quantity: item.quantity }
      if (validPrice(item.unit_price_cents)) clean.unit_price_cents = item.unit_price_cents
      items.push(clean)
    }
    return { items, notice: discarded ? notice : '' }
  } catch {
    return { items: [], notice }
  }
}

export function cartLines(items, records) {
  return items.map((item) => {
    const record = records[item.product_id]
    const offer = record?.status === 'ready' ? record.offers.find((candidate) => candidate.id === item.offer_id) : null
    const status = !record ? 'loading' : record.status === 'error' ? 'error' : offer ? 'ready' : 'unavailable'
    return { ...item, product: record?.product, offer, status,
      insufficient: Boolean(offer && item.quantity > offer.available_stock),
      priceChanged: Boolean(offer && validPrice(item.unit_price_cents) && item.unit_price_cents !== offer.price_cents) }
  })
}

export function cartSummary(lines) {
  const priced = lines.every((line) => line.offer)
  return {
    count: lines.reduce((sum, line) => sum + line.quantity, 0),
    total: priced ? lines.reduce((sum, line) => sum + line.offer.price_cents * line.quantity, 0) : null,
    valid: lines.length > 0 && lines.every((line) => line.status === 'ready' && !line.insufficient),
  }
}
