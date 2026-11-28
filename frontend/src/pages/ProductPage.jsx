import { Link, useParams } from 'react-router'
import useApiResource from '../hooks/useApiResource.js'
import Icon from '../components/Icon.jsx'
import SellerOffer from '../components/product/SellerOffer.jsx'
import ProductState from '../components/product/ProductState.jsx'
import { formatPrice, formatDiscount } from '../utils/format.js'

function validProduct(product, id) {
  return product && product.id === Number(id)
    && ['name', 'description', 'platform', 'region', 'image_path'].every((key) => typeof product[key] === 'string')
    && ['game', 'gift_card'].includes(product.type)
    && (product.genre === null || typeof product.genre === 'string')
    && Number.isSafeInteger(product.original_price_cents) && product.original_price_cents > 0
    && typeof product.is_available === 'boolean'
    && (product.lowest_price_cents === null || (Number.isSafeInteger(product.lowest_price_cents) && product.lowest_price_cents > 0))
    && (product.discount_cents === null || (Number.isSafeInteger(product.discount_cents) && product.discount_cents >= 0))
    && (product.discount_percent === null || (Number.isFinite(product.discount_percent) && product.discount_percent >= 0))
}

function validOffers(offers, id) {
  return Array.isArray(offers) && offers.every((offer, index) => offer && offer.product_id === Number(id)
    && Number.isSafeInteger(offer.id) && offer.id > 0
    && Number.isSafeInteger(offer.price_cents) && offer.price_cents > 0
    && Number.isSafeInteger(offer.available_stock) && offer.available_stock > 0
    && typeof offer.seller?.name === 'string' && Number.isFinite(offer.seller.rating) && offer.seller.rating >= 0 && offer.seller.rating <= 5
    && (index === 0 || offers[index - 1].price_cents <= offer.price_cents))
}

function ProductLoading() {
  return (
    <div className="container product-page" role="status" aria-busy="true">
      <h1 className="sr-only">Loading product details…</h1>
      <div className="product-layout" aria-hidden="true"><div className="product-cover skeleton" /><div className="product-copy-loading skeleton" /><div className="product-price-loading skeleton" /></div>
    </div>
  )
}

function ProductDetails({ id }) {
  const details = useApiResource(`/api/products/${id}`)
  const offers = useApiResource(`/api/products/${id}/offers`)
  const product = details.response?.data
  const availableOffers = offers.response?.data
  const offersReady = offers.status === 'success' && validOffers(availableOffers, id)
  const offersFailed = offers.status === 'error' || (offers.status === 'success' && !offersReady)

  function refresh() { details.retry(); offers.retry() }

  if (details.status === 'loading') return <ProductLoading />
  if (details.error?.status === 404) return <ProductState title="Product not found">This product does not exist or is no longer listed.</ProductState>
  if (details.error?.status === 400) return <ProductState title="Invalid product link">Choose a product from the Store to continue.</ProductState>
  if (details.status === 'error' || !validProduct(product, id)) {
    return <ProductState title="Product could not be loaded" retry={refresh}>The product page is unavailable right now. Please try again.</ProductState>
  }

  const soldOut = offersReady ? availableOffers.length === 0 : !product.is_available
  const cheapest = offersReady && !soldOut ? availableOffers[0] : null
  // These endpoints are separate snapshots. If stock changed between requests,
  // refresh instead of inventing a discount or combining mismatched prices.
  const changed = cheapest && (!product.is_available || product.lowest_price_cents !== cheapest.price_cents)
  const showPrice = !soldOut && !changed && product.is_available && product.lowest_price_cents !== null
  const discounted = showPrice && product.discount_cents > 0

  return (
    <div className="container product-page">
      <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><Link to="/store">Store</Link><span>/</span><span aria-current="page">{product.name}</span></nav>
      <div className="product-layout">
        <div className="product-cover"><img src={product.image_path} alt={product.name} width="480" height="640" fetchPriority="high" /></div>
        <div className="product-copy">
          <span className="page-label">{product.type === 'game' ? 'Video game' : 'Digital gift card'}</span>
          <h1>{product.name}</h1>
          <dl className="product-specs">
            <div><dt>Platform</dt><dd>{product.platform}</dd></div>
            <div><dt>Region</dt><dd><Icon name="globe" />{product.region}</dd></div>
            <div><dt>Product type</dt><dd>{product.type === 'game' ? 'Video game' : 'Digital gift card'}</dd></div>
            {product.type === 'game' && product.genre && <div><dt>Genre</dt><dd>{product.genre}</dd></div>}
          </dl>
          <section className="product-description" aria-labelledby="description-heading"><h2 id="description-heading">Description</h2><p>{product.description}</p></section>
        </div>
        <aside className="product-price-panel" aria-label="Price and cheapest offer">
          <div className="product-price-summary">
            <p className="price-label">{showPrice ? 'Lowest available price' : 'Availability'}</p>
            <p className="detail-original-price">Original price: {discounted ? <s>{formatPrice(product.original_price_cents)}</s> : formatPrice(product.original_price_cents)}</p>
            {showPrice && <div className="detail-price-line"><strong>{formatPrice(product.lowest_price_cents)}</strong>{discounted && <span className="detail-discount">−{formatDiscount(product.discount_percent)}%</span>}</div>}
            {soldOut && <div className="sold-out-message" role="status"><h2>Currently sold out</h2><p>No purchasable offers are available right now.</p><button className="text-button" type="button" onClick={refresh}>Refresh availability</button></div>}
            {changed && <div className="availability-changed" role="status"><p>Availability has changed. Refresh to see the latest price and discount.</p><button className="text-button" type="button" onClick={refresh}>Refresh availability</button></div>}
          </div>
          {cheapest && <SellerOffer offer={cheapest} featured />}
          {offers.status === 'loading' && <div className="best-offer-loading skeleton" role="status"><span className="sr-only">Loading cheapest seller…</span></div>}
          {offersFailed && <p className="offer-summary-note">Seller offers could not be loaded. Retry in the offers section below.</p>}
          <p className="purchase-notice">Add an individual seller offer to your cart. Login is required to continue to checkout. Checkout processing is coming later.</p>
        </aside>
      </div>

      <section className="seller-section" aria-labelledby="offers-heading" aria-busy={offers.status === 'loading'}>
        <div className="section-heading"><h2 id="offers-heading">Available seller offers{offersReady ? ` (${availableOffers.length})` : ''}</h2>{offersReady && availableOffers.length > 0 && <span className="offer-sort-note">Lowest price first</span>}</div>
        {offers.status === 'loading' ? <div className="section-state" role="status"><p>Loading seller offers…</p></div>
          : offersFailed ? <div className="section-state" role="alert"><p>Seller offers are unavailable right now.</p><button className="button button-primary" type="button" onClick={offers.retry}>Retry offers</button></div>
            : availableOffers.length === 0 ? <div className="section-state"><p>No seller offers are available for this product.</p><Link className="button button-primary" to="/store">Browse other products</Link></div>
              : <div className="seller-list">{availableOffers.map((offer, index) => <SellerOffer key={offer.id} offer={offer} cheapest={index === 0} />)}</div>}
      </section>
    </div>
  )
}

export default function ProductPage() {
  const { id } = useParams()
  if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647) {
    return <ProductState title="Invalid product link">Choose a product from the Store to continue.</ProductState>
  }
  return <ProductDetails key={id} id={id} />
}
