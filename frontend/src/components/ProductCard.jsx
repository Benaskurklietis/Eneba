import { Link } from 'react-router'
import Icon from './Icon.jsx'
import { formatPrice, formatDiscount } from '../utils/format.js'

export default function ProductCard({ product }) {
  const available = product.is_available && Number.isInteger(product.lowest_price_cents)
  const discounted = available && product.discount_cents > 0

  return (
    <Link className="product-card" to={`/products/${product.id}`} aria-label={`${product.name}, ${product.platform}, ${product.region}`}>
      <div className="product-image">
        <img src={product.image_path} alt={product.name} width="480" height="640" loading="lazy" />
        {discounted && <span className="discount-badge">−{formatDiscount(product.discount_percent)}%</span>}
      </div>
      <div className="product-info">
        <span className="product-platform">{product.platform}</span>
        <h3>{product.name}</h3>
        <span className="product-region"><Icon name="globe" />{product.region}</span>
        <div className="product-pricing">
          <span className="original-price">{discounted ? <s>{formatPrice(product.original_price_cents)}</s> : <>Original {formatPrice(product.original_price_cents)}</>}</span>
          {available ? <span className="current-price"><span>From</span> {formatPrice(product.lowest_price_cents)}</span> : <span className="unavailable-label">Currently unavailable</span>}
        </div>
      </div>
    </Link>
  )
}
