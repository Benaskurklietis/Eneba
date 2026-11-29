import { useState } from 'react'
import { Link } from 'react-router'
import { formatPrice } from '../../utils/format.js'

function DeliveredKey({ code, number }) {
  const [copied, setCopied] = useState(false)
  const [error, setError] = useState('')
  async function copy() {
    try {
      await navigator.clipboard.writeText(code)
      setCopied(true); setError('')
    } catch { setError('Copy is unavailable. Select the key text and copy it manually.') }
  }
  return <li className="delivered-key"><code tabIndex="0" aria-label={`Digital key ${number}`}>{code}</code>
    <button className="button button-secondary" type="button" onClick={copy} aria-label={`Copy key ${number}`}>{copied ? 'Copied' : 'Copy key'}</button>
    {copied && <span className="sr-only" role="status">Key {number} copied.</span>}
    {error && <p className="cart-warning" role="status">{error}</p>}
  </li>
}

export default function PurchaseItems({ items, showKeys = false }) {
  return <div className="purchase-items">{items.map((item, index) => <article className="purchase-item" key={`${item.offer_id}-${index}`}>
    <Link className="cart-cover" to={`/products/${item.product_id}`}><img src={item.image_path} alt={item.product_name} width="72" height="96" /></Link>
    <div className="purchase-item-info"><h3><Link to={`/products/${item.product_id}`}>{item.product_name}</Link></h3>
      <p>{item.platform} · {item.region}</p><p>Seller: {item.seller_name}</p>
      <p>{item.quantity} × {formatPrice(item.unit_price_cents)}</p>
    </div><strong className="purchase-line-total">{formatPrice(item.line_total_cents)}</strong>
    {showKeys && <div className="delivered-keys"><h4>Your digital {item.keys.length === 1 ? 'key' : 'keys'}</h4>
      <ul>{item.keys.map((code, keyIndex) => <DeliveredKey key={code} code={code} number={keyIndex + 1} />)}</ul>
    </div>}
  </article>)}</div>
}
