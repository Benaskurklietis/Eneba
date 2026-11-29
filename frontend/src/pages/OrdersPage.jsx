import { Link, useSearchParams } from 'react-router'
import useProtectedResource from '../hooks/useProtectedResource.js'
import { validOrder } from '../checkout/model.js'
import { formatPrice, formatOrderDate } from '../utils/format.js'

export default function OrdersPage() {
  const [parameters] = useSearchParams()
  const page = parameters.get('page') ?? '1'
  const resource = useProtectedResource(`/api/orders?page=${encodeURIComponent(page)}&per_page=10`)
  const orders = resource.response?.data
  const meta = resource.response?.meta
  const loaded = resource.status === 'success' && Array.isArray(orders) && orders.every((order) => validOrder(order, false)) && Number.isInteger(meta?.total_pages)
  return <div className="container orders-page">
    <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><span>Order history</span></nav>
    <h1>Order history</h1><p className="page-intro">Your completed demo purchases. Open an order to retrieve its digital keys.</p>
    {resource.status === 'loading' ? <div className="section-state" role="status">Loading your orders…</div>
      : !loaded ? <div className="section-state" role="alert"><p>Your orders could not be loaded.</p>
        {resource.error?.status === 400 ? <Link to="/orders" className="button button-primary">Reset history</Link>
          : <button className="button button-primary" onClick={resource.retry}>Try again</button>}</div>
        : orders.length === 0 ? <div className="section-state"><h2>{meta.total === 0 ? 'No orders yet' : 'No orders on this page'}</h2><p>Completed purchases will appear here.</p>
          <Link className="button button-primary" to={meta.total === 0 ? '/store' : '/orders'}>{meta.total === 0 ? 'Browse the Store' : 'First page'}</Link></div>
          : <><div className="order-history">{orders.map((order) => <article className="order-card" key={order.id}>
            <div className="order-card-heading"><div><h2><Link to={`/orders/${order.id}`}>Order #{order.id}</Link></h2><time dateTime={order.created_at}>{formatOrderDate(order.created_at)}</time></div>
              <strong>{formatPrice(order.total_cents)}</strong></div>
            <ul className="order-product-list">{order.items.map((item, index) => <li key={`${item.offer_id}-${index}`}><span>{item.product_name} × {item.quantity}<small>{item.seller_name}</small></span><strong>{formatPrice(item.line_total_cents)}</strong></li>)}</ul>
            <Link className="button button-secondary" to={`/orders/${order.id}`}>View order and keys</Link>
          </article>)}</div>
            {meta.total_pages > 1 && <nav className="pagination" aria-label="Order history pages">
              {meta.page > 1 && <Link className="button button-secondary" to={`/orders?page=${meta.page - 1}`}>Previous</Link>}
              <span>Page {meta.page} of {meta.total_pages}</span>
              {meta.page < meta.total_pages && <Link className="button button-secondary" to={`/orders?page=${meta.page + 1}`}>Next</Link>}
            </nav>}</>}
  </div>
}
