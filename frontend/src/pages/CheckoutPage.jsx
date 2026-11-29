import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router'
import { useAuth } from '../auth/context.js'
import { useCart } from '../cart/context.js'
import { selectionKey, validOrder, validQuote, validQuoteToken } from '../checkout/model.js'
import PurchaseItems from '../components/orders/PurchaseItems.jsx'
import { formatPrice } from '../utils/format.js'

export default function CheckoutPage() {
  const { user, request } = useAuth()
  const { lines, pending, pendingCheckout, beginCheckout, finishCheckout, abandonCheckout } = useCart()
  const [parameters, setParameters] = useSearchParams()
  const navigate = useNavigate()
  const token = parameters.get('quote')
  const selection = selectionKey(lines)
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState(null)
  const [processing, setProcessing] = useState(false)
  const [message, setMessage] = useState('')
  const [uncertain, setUncertain] = useState(false)
  const submitting = useRef(false)
  const mounted = useRef(false)
  const key = `${token ?? 'new'}:${selection}:${attempt}`
  const otherPending = Boolean(pendingCheckout && (pendingCheckout.user_id !== user.id || (token && pendingCheckout.token !== token)))
  const cannotLoad = (!token && Boolean(pendingCheckout)) || otherPending || (Boolean(token) && !validQuoteToken(token)) || (!token && lines.length === 0)

  useEffect(() => { mounted.current = true; return () => { mounted.current = false } }, [])
  useEffect(() => {
    let active = true
    if (cannotLoad) return () => { active = false }
    async function load() {
      try {
        const response = token ? await request(`/api/checkout/quote/${token}`)
          : await request('/api/checkout/quote', { body: { items: JSON.parse(selection) } })
        if (!active) return
        const quote = response.data?.quote
        if (!validQuote(quote)) throw new Error('Invalid checkout response')
        if (quote.order_id !== null) {
          const completed = await request(`/api/orders/${quote.order_id}`)
          if (!active) return
          if (!validOrder(completed.data?.order)) throw new Error('Invalid order response')
          finishCheckout(completed.data.order, quote.token, user.id)
          navigate(`/orders/${quote.order_id}`, { replace: true, state: { confirmed: true } })
        } else if (!token) setParameters({ quote: quote.token }, { replace: true })
        else setResult({ key, status: 'ready', quote })
      } catch (error) {
        if (!active) return
        if ([404, 409, 410].includes(error.status) && token) abandonCheckout(token, user.id)
        setResult({ key, status: 'error', error })
      }
    }
    load()
    return () => { active = false }
  }, [token, selection, key, request, user.id, finishCheckout, abandonCheckout, navigate, setParameters, cannotLoad])

  if (!token && pendingCheckout?.user_id === user.id) return <Navigate to={`/checkout?quote=${pendingCheckout.token}`} replace />
  const current = result?.key === key ? result : null
  const quote = current?.quote
  const sameSelection = quote && selectionKey(quote.items) === selection
  const resuming = pendingCheckout?.token === token && pendingCheckout?.user_id === user.id
  const changedFromCart = quote && quote.items.some((item) => {
    const previous = lines.find((line) => line.offer_id === item.offer_id)
    return (previous?.unit_price_cents !== undefined && previous.unit_price_cents !== item.unit_price_cents)
      || (previous?.offer && previous.offer.available_stock !== item.available_stock)
  })
  const needsReview = !resuming && (!sameSelection || changedFromCart)

  async function confirm() {
    if (submitting.current || !quote) return
    if (!beginCheckout(quote.token, user.id)) { setMessage('Resolve your earlier confirmation before starting another purchase.'); return }
    submitting.current = true; setProcessing(true); setMessage(''); setUncertain(false)
    try {
      const response = await request('/api/checkout', { body: { quote_token: quote.token } })
      if (!mounted.current) return
      if (!validOrder(response.data?.order)) throw new Error('Invalid order response')
      finishCheckout(response.data.order, quote.token, user.id)
      navigate(`/orders/${response.data.order.id}`, { replace: true, state: { confirmed: true } })
    } catch (error) {
      if (!mounted.current) return
      if ([404, 409, 410, 422].includes(error.status)) {
        abandonCheckout(quote.token, user.id)
        setResult({ key, status: 'error', error })
      } else {
        setMessage(error.status ? error.message : 'We couldn’t confirm the result. Retry this confirmation to check your order safely.')
        setUncertain(true)
      }
    } finally {
      submitting.current = false
      if (mounted.current) setProcessing(false)
    }
  }

  return <div className="container checkout-page">
    <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><Link to="/cart">Cart</Link><span>/</span><span>Checkout</span></nav>
    <h1>Checkout</h1>
    <div className="simulation-notice"><strong>Simulated payment only</strong><p>No money will be charged. No card or banking details are needed. All delivered keys are invalid demo keys.</p></div>
    {otherPending ? <div className="section-state" role="alert"><p>An earlier confirmation needs to be resolved before starting another purchase.</p>
      {pendingCheckout.user_id === user.id ? <Link className="button button-primary" to={`/checkout?quote=${pendingCheckout.token}`}>Resume confirmation</Link>
        : <p>Sign in with the account that started the earlier confirmation to recover its result.</p>}</div>
      : token && !validQuoteToken(token) ? <div className="section-state" role="alert"><p>Invalid checkout link.</p><Link to="/cart" className="button button-primary">Review cart</Link></div>
        : !token && lines.length === 0 ? <div className="section-state"><h2>Your cart is empty</h2><Link className="button button-primary" to="/store">Continue shopping</Link></div>
          : current?.status === 'error' ? <div className="section-state" role="alert">
            <p>{current.error.status ? current.error.message : 'Checkout could not be loaded. Please try again.'}</p>
            <div className="state-actions"><Link className="button button-primary" to="/cart">Review updated cart</Link>
              {![404, 409, 410, 422].includes(current.error.status) && <button className="button button-secondary" onClick={() => setAttempt((value) => value + 1)}>Try again</button>}</div>
          </div>
            : !quote ? <div className="section-state" role="status">Preparing your order summary…</div>
              : <div className="cart-layout checkout-layout"><section aria-label="Checkout items"><PurchaseItems items={quote.items} />
                <Link className="text-link" to="/cart">Back to cart</Link></section>
                <aside className="cart-summary"><h2>Order summary</h2><p>{quote.items.reduce((sum, item) => sum + item.quantity, 0)} items</p>
                  <dl><div><dt>Subtotal</dt><dd>{formatPrice(quote.total_cents)}</dd></div><div className="cart-total"><dt>Total</dt><dd data-testid="checkout-total">{formatPrice(quote.total_cents)}</dd></div></dl>
                  <p className="cart-summary-note">EUR · Simulated payment. Items are not reserved. Prices and availability are validated again when you confirm.</p>
                  {needsReview && <p className="cart-warning" role="alert">Your cart, prices or availability changed. Return to the cart and review it before continuing.</p>}
                  {resuming && !sameSelection && <p className="cart-warning">This confirmation covers the items shown above. Your current cart has changed.</p>}
                  {message && <p className="cart-warning" role="alert">{message}</p>}
                  <button className="button button-primary" disabled={processing || pending > 0 || needsReview} onClick={confirm}>{processing ? 'Processing simulated payment…' : uncertain || resuming ? 'Retry confirmation' : 'Confirm simulated payment'}</button>
                  <p className="cart-summary-note">Your demo keys will be available immediately in your order details.</p>
                </aside></div>}
  </div>
}
