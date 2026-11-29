import { useCallback, useEffect, useRef, useState } from 'react'
import { CartContext } from './context.js'
import { CART_KEY, MAX_LINES, MAX_QUANTITY, cartLines, cartSummary, parseCart, parsePendingCheckout, removePurchasedItems, validId } from './model.js'
import { loadCartProduct } from './api.js'

const storageMessage = 'Your browser cannot save the cart. It will only last while this page stays open.'
function initialCart() {
  try {
    const raw = localStorage.getItem(CART_KEY)
    return { ...parseCart(raw), pendingCheckout: parsePendingCheckout(raw), storageWarning: '' }
  } catch { return { items: [], pendingCheckout: null, notice: '', storageWarning: storageMessage } }
}

export function CartProvider({ children }) {
  const [initial] = useState(initialCart)
  const [items, setItems] = useState(initial.items)
  const [records, setRecords] = useState({})
  const [checking, setChecking] = useState(initial.items.length > 0)
  const [pending, setPending] = useState(0)
  const [notice, setNotice] = useState(initial.notice)
  const [storageWarning, setStorageWarning] = useState(initial.storageWarning)
  const [pendingCheckout, setPendingCheckout] = useState(initial.pendingCheckout)
  const pendingCheckoutRef = useRef(initial.pendingCheckout)
  const itemsRef = useRef(items)
  const recordsRef = useRef(records)
  const revision = useRef(0)
  const editEpoch = useRef(0)
  const flight = useRef(null)
  const addQueue = useRef(Promise.resolve())
  const pendingRef = useRef(0)

  const save = useCallback((next, { external = false, cancelAdds = true } = {}) => {
    itemsRef.current = next
    revision.current++
    if (cancelAdds) editEpoch.current++
    setItems(next)
    if (!external) {
      try {
        localStorage.setItem(CART_KEY, JSON.stringify({ version: 1, items: next,
          ...(pendingCheckoutRef.current ? { pending_checkout: pendingCheckoutRef.current } : {}) }))
        setStorageWarning('')
      }
      catch { setStorageWarning(storageMessage) }
    }
  }, [])

  const refresh = useCallback(() => {
    const ids = [...new Set(itemsRef.current.map((item) => item.product_id))].sort((a, b) => a - b)
    const key = ids.join(',')
    if (flight.current?.key === key) return flight.current.promise
    flight.current?.controller.abort()
    if (ids.length === 0) {
      flight.current = null
      recordsRef.current = {}
      setRecords({}); setChecking(false)
      return Promise.resolve({})
    }
    const job = { key, controller: new AbortController() }
    flight.current = job
    setChecking(true)
    job.promise = (async () => {
      const timeout = setTimeout(() => job.controller.abort(), 15000)
      try {
        const results = await Promise.all(ids.map(async (id) => [id, await loadCartProduct(id, job.controller.signal)]))
        if (flight.current !== job) return null
        const next = Object.fromEntries(results)
        recordsRef.current = next; setRecords(next)
        return next
      } catch {
        if (flight.current !== job) return null
        const next = Object.fromEntries(ids.map((id) => [id, { status: 'error', offers: [] }]))
        recordsRef.current = next; setRecords(next)
        return next
      } finally {
        clearTimeout(timeout)
        if (flight.current === job) { flight.current = null; setChecking(false) }
      }
    })()
    return job.promise
  }, [])

  const productKey = [...new Set(items.map((item) => item.product_id))].sort((a, b) => a - b).join(',')
  useEffect(() => { refresh() }, [refresh, productKey])
  useEffect(() => {
    const onFocus = () => { refresh() }
    const onStorage = (event) => {
      try { if (event.storageArea !== localStorage) return }
      catch { setStorageWarning(storageMessage); return }
      if (event.key !== CART_KEY && event.key !== null) return
      const loaded = parseCart(event.key === null ? null : event.newValue)
      pendingCheckoutRef.current = parsePendingCheckout(event.key === null ? null : event.newValue)
      setPendingCheckout(pendingCheckoutRef.current)
      setNotice(loaded.notice)
      save(loaded.items, { external: true })
      refresh()
    }
    window.addEventListener('focus', onFocus)
    window.addEventListener('storage', onStorage)
    return () => {
      window.removeEventListener('focus', onFocus)
      window.removeEventListener('storage', onStorage)
      flight.current?.controller.abort()
      flight.current = null
    }
  }, [save, refresh])

  const beginCheckout = useCallback((token, userId) => {
    const previous = pendingCheckoutRef.current
    if (previous && (previous.token !== token || previous.user_id !== userId)) return false
    pendingCheckoutRef.current = { token, user_id: userId }
    setPendingCheckout(pendingCheckoutRef.current)
    save(itemsRef.current)
    return true
  }, [save])

  const finishCheckout = useCallback((order, token, userId) => {
    const previous = pendingCheckoutRef.current
    if (previous?.token !== token || previous?.user_id !== userId) return
    // The pending marker and deducted quantities are persisted in ONE write.
    // Reloading an old completed quote must not clear newly added cart items.
    pendingCheckoutRef.current = null; setPendingCheckout(null)
    save(removePurchasedItems(itemsRef.current, order.items))
    refresh()
  }, [save, refresh])

  const abandonCheckout = useCallback((token, userId) => {
    if (pendingCheckoutRef.current?.token !== token || pendingCheckoutRef.current?.user_id !== userId) return
    pendingCheckoutRef.current = null; setPendingCheckout(null)
    save(itemsRef.current)
  }, [save])

  const addOffer = useCallback((productId, offerId) => {
    const epoch = editEpoch.current
    pendingRef.current++
    setPending((value) => value + 1)
    const task = addQueue.current.then(async () => {
      if (!validId(productId) || !validId(offerId)) return { ok: false, message: 'Choose a valid seller offer.' }
      if (epoch !== editEpoch.current) return { ok: false, message: 'Your cart changed. Please try again.' }
      const record = await loadCartProduct(productId, AbortSignal.timeout(15000))
      if (epoch !== editEpoch.current) return { ok: false, message: 'Your cart changed. Please try again.' }
      const nextRecords = { ...recordsRef.current, [productId]: record }
      recordsRef.current = nextRecords; setRecords(nextRecords)
      if (record.status === 'error') return { ok: false, message: 'We couldn’t check this offer. Please try again.' }
      const offer = record.offers.find((candidate) => candidate.id === offerId)
      if (!offer) return { ok: false, message: 'This seller offer is no longer available.' }
      const existing = itemsRef.current.find((item) => item.offer_id === offerId)
      const quantity = existing?.product_id === productId ? existing.quantity + 1 : 1
      const limit = Math.min(offer.available_stock, MAX_QUANTITY)
      if (quantity > limit) return { ok: false, message: `You can add up to ${limit} ${limit === 1 ? 'copy' : 'copies'} from this seller. Check your cart quantity.` }
      if (!existing && itemsRef.current.length >= MAX_LINES) return { ok: false, message: `Your cart can contain up to ${MAX_LINES} different offers.` }
      const entry = { offer_id: offerId, product_id: productId, quantity,
        unit_price_cents: existing?.product_id === productId ? existing.unit_price_cents ?? offer.price_cents : offer.price_cents }
      const next = existing ? itemsRef.current.map((item) => item.offer_id === offerId ? entry : item) : [...itemsRef.current, entry]
      save(next, { cancelAdds: false })
      return { ok: true, price: offer.price_cents }
    }).catch(() => ({ ok: false, message: 'We couldn’t check this offer. Please try again.' }))
      .finally(() => { pendingRef.current--; setPending((value) => value - 1) })
    addQueue.current = task
    return task
  }, [save])

  function setQuantity(offerId, quantity) {
    const existing = itemsRef.current.find((item) => item.offer_id === offerId)
    if (!existing || !Number.isInteger(quantity) || quantity < 1 || quantity > MAX_QUANTITY) return false
    if (quantity === existing.quantity) return true
    if (quantity > existing.quantity) {
      const line = cartLines([existing], recordsRef.current)[0]
      if (!line.offer || quantity > line.offer.available_stock) return false
    }
    save(itemsRef.current.map((item) => item.offer_id === offerId ? { ...item, quantity } : item))
    return true
  }

  async function prepareCheckout() {
    if (pendingRef.current > 0) return { ok: false, message: 'Please wait for items to finish being added.' }
    const before = cartLines(itemsRef.current, recordsRef.current)
    const version = revision.current
    const updated = await refresh()
    if (!updated || version !== revision.current) return { ok: false, message: 'Your cart changed. Review it and try again.' }
    const after = cartLines(itemsRef.current, updated)
    if (!cartSummary(after).valid) return { ok: false, message: 'Resolve unavailable items or quantities before continuing.' }
    if (after.some((line) => before.find((old) => old.offer_id === line.offer_id)?.offer?.price_cents !== line.offer.price_cents)) {
      return { ok: false, message: 'Prices have changed. Review the updated total and proceed again.' }
    }
    save(itemsRef.current.map((item) => ({ ...item, unit_price_cents: updated[item.product_id].offers.find((offer) => offer.id === item.offer_id).price_cents })))
    return { ok: true }
  }

  const lines = cartLines(items, records)
  return <CartContext.Provider value={{ lines, ...cartSummary(lines), checking, pending, notice, storageWarning, pendingCheckout,
    beginCheckout, finishCheckout, abandonCheckout,
    addOffer, setQuantity, refresh, prepareCheckout,
    remove: (id) => save(itemsRef.current.filter((item) => item.offer_id !== id)),
    clear: () => { save([]); setNotice(''); refresh() },
  }}>{children}</CartContext.Provider>
}
