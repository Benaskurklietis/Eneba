import test from 'node:test'
import assert from 'node:assert/strict'
import { MAX_LINES, cartLines, cartSummary, parseCart } from '../src/cart/model.js'

const item = { offer_id: 11, product_id: 1, quantity: 2, unit_price_cents: 1 }
const encoded = (items) => JSON.stringify({ version: 1, items })
const records = { 1: { status: 'ready', product: { name: 'API product' }, offers: [
  { id: 11, price_cents: 4499, available_stock: 10, seller: { name: 'Seller one' } },
  { id: 12, price_cents: 4549, available_stock: 3, seller: { name: 'Seller two' } },
] } }

test('invalid JSON, wrong versions and oversized storage fail safely', () => {
  for (const raw of ['{broken', 'null', '[]', '{"version":2,"items":[]}', 'x'.repeat(25001)]) {
    const parsed = parseCart(raw)
    assert.deepEqual(parsed.items, [])
    assert.ok(parsed.notice)
  }
  assert.deepEqual(parseCart(null), { items: [], notice: '' })
})

test('malformed identities/quantities are discarded without numeric coercion', () => {
  for (const bad of [{ offer_id: '11' }, { product_id: -1 }, { offer_id: 2147483648 }, { quantity: 0 },
    { quantity: -5 }, { quantity: 1.5 }, { quantity: 100 }, { quantity: '2' }]) {
    assert.deepEqual(parseCart(encoded([{ ...item, ...bad }])).items, [])
  }
})

test('only whitelisted fields survive; duplicate offer IDs do not inflate quantities', () => {
  const parsed = parseCart(encoded([{ ...item, name: '<script>bad</script>', image_path: 'https://evil.example/x', total: -100 }, item]))
  assert.deepEqual(parsed.items, [item])
  assert.ok(parsed.notice)
  assert.equal(parseCart(encoded([{ ...item, unit_price_cents: -100 }])).items[0].unit_price_cents, undefined)
})

test('cart size is bounded independently of a supplied list length', () => {
  const result = parseCart(encoded(Array.from({ length: 60 }, (_, i) => ({ offer_id: i + 1, product_id: 1, quantity: 1 }))))
  assert.equal(result.items.length, MAX_LINES)
  assert.ok(result.notice)
})

test('different sellers for the same product remain distinct offer lines', () => {
  const lines = cartLines([item, { ...item, offer_id: 12, quantity: 1 }], records)
  assert.equal(lines.length, 2)
  assert.deepEqual(cartSummary(lines), { count: 3, total: 13547, valid: true })
})

test('tampered storage prices cannot affect API-priced integer-cent totals', () => {
  const lines = cartLines([item], records)
  assert.equal(lines[0].priceChanged, true)
  assert.equal(cartSummary(lines).total, 8998)
})

test('insufficient stock retains the chosen quantity and blocks proceeding', () => {
  const lines = cartLines([{ ...item, quantity: 11 }], records)
  assert.equal(lines[0].quantity, 11)
  assert.equal(lines[0].insufficient, true)
  assert.equal(cartSummary(lines).valid, false)
})

test('unavailable, unknown, failed and mismatched product/offer references never get a price', () => {
  for (const data of [{}, { 1: { status: 'error', offers: [] } }, { 1: { status: 'unavailable', offers: [] } },
    { 1: { status: 'ready', offers: [] } }]) {
    const summary = cartSummary(cartLines([item], data))
    assert.equal(summary.total, null)
    assert.equal(summary.valid, false)
  }
  assert.equal(cartSummary(cartLines([{ ...item, product_id: 2 }], records)).valid, false)
})

test('empty carts have a zero total and cannot proceed', () => {
  assert.deepEqual(cartSummary([]), { count: 0, total: 0, valid: false })
})
