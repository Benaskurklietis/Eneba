import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { useCart } from '../cart/context.js'
import { MAX_QUANTITY } from '../cart/model.js'
import { formatPrice } from '../utils/format.js'

function CartItem({ line, checking }) {
  const { remove, setQuantity } = useCart()
  const [message, setMessage] = useState('')
  const { product, offer } = line
  const name = product?.name ?? `Product ${line.product_id}`
  const description = `${name}${offer ? ` from ${offer.seller.name}` : `, offer ${line.offer_id}`}`
  const limit = Math.min(offer?.available_stock ?? 0, MAX_QUANTITY)
  function change(quantity) {
    setMessage(setQuantity(line.offer_id, quantity) ? '' : `Choose a whole quantity between 1 and ${Math.max(1, limit)}.`)
  }
  return <article className="cart-item" data-offer-id={line.offer_id} aria-label={description}>
    {product && <Link className="cart-cover" to={`/products/${line.product_id}`}><img src={product.image_path} alt={name} width="90" height="120" /></Link>}
    <div className="cart-item-info">
      <h2>{product ? <Link to={`/products/${line.product_id}`}>{name}</Link> : 'Product unavailable'}</h2>
      {product && <p>{product.platform} · {product.region}</p>}
      <p>{offer ? `Seller: ${offer.seller.name}` : `Seller offer #${line.offer_id}`}</p>
      {offer && <p>Unit price: <strong>{formatPrice(offer.price_cents)}</strong></p>}
      {line.status === 'loading' && <p role="status">Loading current offer…</p>}
      {line.status === 'error' && <p className="cart-warning" role="alert">This offer could not be checked. Refresh the cart to try again.</p>}
      {line.status === 'unavailable' && <p className="cart-warning">This offer is no longer available. Remove it or choose another seller.</p>}
      {line.insufficient && <p className="cart-warning">Only {offer.available_stock} {offer.available_stock === 1 ? 'copy is' : 'copies are'} available. Reduce the quantity or remove this item.</p>}
      {line.priceChanged && <p className="cart-warning">Price updated from {formatPrice(line.unit_price_cents)} to {formatPrice(offer.price_cents)} per item.</p>}
      {message && <p className="cart-warning" role="alert">{message}</p>}
      <button className="text-button" onClick={() => remove(line.offer_id)} aria-label={`Remove ${description}`}>Remove</button>
    </div>
    <div className="cart-item-controls">
      <div className="quantity-control">
        <button type="button" disabled={line.quantity <= 1} onClick={() => change(line.quantity - 1)} aria-label={`Decrease quantity for ${description}`}>−</button>
        <input type="number" inputMode="numeric" min="1" max={limit || MAX_QUANTITY} value={line.quantity}
          aria-label={`Quantity for ${description}`} disabled={!offer || checking}
          onChange={(event) => change(Number(event.target.value))} />
        <button type="button" disabled={!offer || checking || line.quantity >= limit} onClick={() => change(line.quantity + 1)} aria-label={`Increase quantity for ${description}`}>+</button>
      </div>
      <strong className="cart-line-total">{offer ? formatPrice(offer.price_cents * line.quantity) : '—'}</strong>
    </div>
  </article>
}

export default function CartPage() {
  const { lines, count, total, valid, checking, pending, notice, refresh, clear, prepareCheckout } = useCart()
  const navigate = useNavigate()
  const location = useLocation()
  const [message, setMessage] = useState(location.state?.cartMessage ?? '')
  const [proceeding, setProceeding] = useState(false)
  useEffect(() => { refresh() }, [refresh])
  async function proceed() {
    setProceeding(true); setMessage('')
    try {
      const result = await prepareCheckout()
      if (result.ok) navigate('/checkout')
      else setMessage(result.message)
    } finally { setProceeding(false) }
  }
  return <div className="container cart-page">
    <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><span>Shopping cart</span></nav>
    <div className="section-heading"><h1>Shopping cart</h1>{lines.length > 0 && <button className="text-button" onClick={() => { clear(); setMessage('') }}>Clear cart</button>}</div>
    {notice && <p className="cart-warning" role="status">{notice}</p>}
    {lines.length === 0 ? <section className="section-state cart-empty"><h2>Your cart is empty</h2><p>Find your next game or digital gift card in the Store.</p><Link className="button button-primary" to="/store">Continue shopping</Link></section>
      : <div className="cart-layout">
        <section className="cart-items" aria-label="Cart items" aria-busy={checking}>
          {lines.map((line) => <CartItem key={line.offer_id} line={line} checking={checking} />)}
          <Link className="text-link" to="/store">← Continue shopping</Link>
        </section>
        <aside className="cart-summary" aria-labelledby="cart-summary-heading">
          <h2 id="cart-summary-heading">Order summary</h2>
          <p>{count} {count === 1 ? 'item' : 'items'} · {lines.length} seller {lines.length === 1 ? 'offer' : 'offers'}</p>
          <dl><div><dt>Subtotal</dt><dd data-testid="cart-subtotal">{total === null ? '—' : formatPrice(total)}</dd></div>
            <div className="cart-total"><dt>Total</dt><dd data-testid="cart-total">{total === null ? '—' : formatPrice(total)}</dd></div></dl>
          <p className="cart-summary-note">EUR · No additional fees in this demo. Prices and stock are checked again before continuing. Items are not reserved.</p>
          {checking && <p role="status">Updating prices and availability…</p>}
          {!checking && !valid && <p className="cart-warning">Resolve unavailable items or quantities before continuing.</p>}
          {message && <p className="cart-warning" role="alert">{message}</p>}
          <button className="button button-primary" disabled={!valid || checking || pending > 0 || proceeding} onClick={proceed}>{proceeding ? 'Checking cart…' : 'Proceed to checkout'}</button>
          <button className="button button-secondary" disabled={checking || proceeding} onClick={() => { setMessage(''); refresh() }}>Refresh cart</button>
          <p className="cart-summary-note">Sign in at checkout to complete your simulated purchase. No money will be charged.</p>
        </aside>
      </div>}
  </div>
}
