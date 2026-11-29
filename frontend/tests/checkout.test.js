import test from 'node:test'
import assert from 'node:assert/strict'
import { parsePendingCheckout, removePurchasedItems } from '../src/cart/model.js'
import { selectionKey, validOrder, validQuote, validQuoteToken } from '../src/checkout/model.js'
import { authReturnPath } from '../src/auth/redirect.js'

const token = 'a'.repeat(64)
const item = { offer_id: 11, product_id: 1, quantity: 2, unit_price_cents: 4499, line_total_cents: 8998,
  product_name: 'Example', seller_name: 'Seller', platform: 'Steam', region: 'Global', image_path: '/images/products/example.svg' }
const quote = { token, currency: 'EUR', items: [{ ...item, available_stock: 10, is_available: true }], can_purchase: true, total_cents: 8998, expires_at: 100, order_id: null }
const order = { id: 1, currency: 'EUR', created_at: '2026-11-28T12:00:00Z', items: [{ ...item, keys: ['demo-one', 'demo-two'] }], total_cents: 8998, item_count: 2 }

test('checkout sends a canonical selection containing only offer IDs and quantities', () => {
  assert.equal(selectionKey([{ ...item, offer_id: 12 }, { ...item, price: -5 }]), '[{"offer_id":11,"quantity":2},{"offer_id":12,"quantity":2}]')
})
test('pending markers contain no prices/keys and malformed storage cannot create a purchase intent', () => {
  assert.deepEqual(parsePendingCheckout(JSON.stringify({ version: 1, pending_checkout: { token, user_id: 1, keys: ['ignored'] } })), { token, user_id: 1 })
  for (const raw of [null, '{bad', '{}', JSON.stringify({ version: 1, pending_checkout: { token: 'bad', user_id: 1 } }), JSON.stringify({ version: 1, pending_checkout: { token, user_id: '1' } })]) assert.equal(parsePendingCheckout(raw), null)
})
test('completing a purchase removes only bought quantities and preserves additional seller offers', () => {
  const items = [{ offer_id: 11, quantity: 4 }, { offer_id: 12, quantity: 1 }, { offer_id: 21, quantity: 3 }]
  assert.deepEqual(removePurchasedItems(items, [{ offer_id: 11, quantity: 2 }, { offer_id: 12, quantity: 1 }]), [{ offer_id: 11, quantity: 2 }, { offer_id: 21, quantity: 3 }])
  assert.equal(items[0].quantity, 4)
})
test('completion tolerates removed items and groups the same offer across purchase rows', () => {
  assert.deepEqual(removePurchasedItems([{ offer_id: 11, quantity: 2 }], [{ offer_id: 11, quantity: 1 }, { offer_id: 11, quantity: 2 }, { offer_id: 12, quantity: 1 }]), [])
})
test('quotes require consistent prices, stock, safe image paths and exact integer totals', () => {
  assert.equal(validQuote(quote), true)
  for (const bad of [{ ...quote, total_cents: 1 }, { ...quote, token: 'bad' }, { ...quote, items: [{ ...quote.items[0], available_stock: 1 }] },
    { ...quote, items: [{ ...quote.items[0], image_path: 'https://evil.example/image.png' }] }]) assert.equal(Boolean(validQuote(bad)), false)
  assert.equal(validQuoteToken(token), true)
  assert.equal(validQuoteToken('a'.repeat(65)), false)
})
test('order details validate delivered key counts; summary responses need no keys', () => {
  assert.equal(validOrder(order), true)
  assert.equal(Boolean(validOrder({ ...order, items: [{ ...item, keys: ['only-one'] }] })), false)
  assert.equal(validOrder({ ...order, items: [item] }, false), true)
  assert.equal(Boolean(validOrder({ ...order, total_cents: 1 })), false)
})
test('login restores private order/checkout URLs and refuses external or malformed destinations', () => {
  assert.equal(authReturnPath('?redirect=' + encodeURIComponent('/orders/42')), '/orders/42')
  assert.equal(authReturnPath('?redirect=' + encodeURIComponent(`/checkout?quote=${token}`)), `/checkout?quote=${token}`)
  for (const path of ['https://evil.example', '//evil.example', '/orders/42/extra', '/orders/../store', '/orders/1\n']) assert.equal(authReturnPath('?redirect=' + encodeURIComponent(path)), '/')
})
