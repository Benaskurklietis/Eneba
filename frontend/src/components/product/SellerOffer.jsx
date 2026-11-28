import { formatPrice, formatRating } from '../../utils/format.js'

export default function SellerOffer({ offer, featured = false, cheapest = false }) {
  return (
    <article className={`seller-offer ${featured ? 'seller-offer--featured' : ''}`} aria-label={`${featured ? 'Cheapest offer from' : 'Offer from'} ${offer.seller.name}`}>
      <div className="seller-info">
        {featured && <h2>Cheapest seller offer</h2>}
        {!featured && cheapest && <span className="offer-label">Lowest price</span>}
        <h3>{offer.seller.name}</h3>
        <p className="seller-rating"><span aria-hidden="true">★</span> Seller rating: {formatRating(offer.seller.rating)} / 5</p>
      </div>
      <strong className="offer-price">{formatPrice(offer.price_cents)}</strong>
      <div className="purchase-actions" role="group" aria-label={`Purchase options for ${offer.seller.name}`} data-offer-id={offer.id}>
        <button className="button button-secondary" type="button" disabled aria-describedby="purchase-notice">Add to cart</button>
        <button className="button button-primary" type="button" disabled aria-describedby="purchase-notice">Buy now</button>
      </div>
    </article>
  )
}
