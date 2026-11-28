import { formatPrice, formatRating } from '../../utils/format.js'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useCart } from '../../cart/context.js'

export default function SellerOffer({ offer, featured = false, cheapest = false }) {
  const { addOffer, prepareCheckout } = useCart()
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  async function add(buyNow) {
    setBusy(true); setMessage('')
    try {
      const result = await addOffer(offer.product_id, offer.id)
      if (!result.ok) { setMessage(result.message); return }
      if (result.price !== offer.price_cents) {
        setMessage(`Added at the updated price of ${formatPrice(result.price)}. Review your cart before continuing.`)
        if (buyNow) navigate('/cart', { state: { cartMessage: 'The offer price changed. Review the updated total before continuing.' } })
        return
      }
      if (buyNow) {
        const checkout = await prepareCheckout()
        navigate(checkout.ok ? '/checkout' : '/cart', { state: checkout.ok ? null : { cartMessage: checkout.message } })
      } else setMessage('Added to cart.')
    } finally { setBusy(false) }
  }
  return (
    <article className={`seller-offer ${featured ? 'seller-offer--featured' : ''}`} aria-label={`${featured ? 'Cheapest offer from' : 'Offer from'} ${offer.seller.name}`}>
      <div className="seller-info">
        {featured && <h2>Cheapest seller offer</h2>}
        {!featured && cheapest && <span className="offer-label">Lowest price</span>}
        <h3>{offer.seller.name}</h3>
        <p className="seller-rating"><span aria-hidden="true">★</span> Seller rating: {formatRating(offer.seller.rating)} / 5</p>
        <p className="offer-stock">{offer.available_stock} {offer.available_stock === 1 ? 'copy available' : 'copies available'}</p>
      </div>
      <strong className="offer-price">{formatPrice(offer.price_cents)}</strong>
      <div className="purchase-actions" role="group" aria-label={`Purchase options for ${offer.seller.name}`} data-offer-id={offer.id}>
        <button className="button button-secondary" type="button" disabled={busy} onClick={() => add(false)}>Add to cart</button>
        <button className="button button-primary" type="button" disabled={busy} onClick={() => add(true)}>Buy now</button>
      </div>
      {message && <p className="offer-feedback" role="status">{message} <Link to="/cart">View cart</Link></p>}
    </article>
  )
}
