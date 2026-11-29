import { Link, useLocation, useParams } from 'react-router'
import useProtectedResource from '../hooks/useProtectedResource.js'
import { validOrder } from '../checkout/model.js'
import PurchaseItems from '../components/orders/PurchaseItems.jsx'
import { formatPrice, formatOrderDate } from '../utils/format.js'

function OrderDetails({ id }) {
  const resource = useProtectedResource(`/api/orders/${id}`)
  const order = resource.response?.data?.order
  const location = useLocation()
  const loaded = resource.status === 'success' && validOrder(order) && order.id === Number(id)
  return <div className="container orders-page">
    <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><Link to="/orders">Order history</Link><span>/</span><span>Order #{id}</span></nav>
    <h1>Order #{id}</h1>
    {resource.status === 'loading' ? <div className="section-state" role="status">Loading your order…</div>
      : resource.error?.status === 404 ? <div className="section-state"><h2>Order not found</h2><p>This order is unavailable for your account.</p><Link className="button button-primary" to="/orders">Order history</Link></div>
        : !loaded ? <div className="section-state" role="alert"><p>Your order could not be loaded.</p><button className="button button-primary" onClick={resource.retry}>Try again</button></div>
          : <>{location.state?.confirmed && <div className="order-confirmation" role="status"><h2>Order confirmed</h2><p>Your simulated payment succeeded. Your digital keys are ready below.</p></div>}
            <div className="order-details-heading"><time dateTime={order.created_at}>{formatOrderDate(order.created_at)}</time><strong>Total: {formatPrice(order.total_cents)}</strong></div>
            <p className="simulation-notice">Simulated payment · No money charged. These are invalid demo keys and cannot be redeemed.</p>
            <PurchaseItems items={order.items} showKeys />
            <div className="order-actions"><Link className="button button-primary" to="/store">Continue shopping</Link><Link className="button button-secondary" to="/orders">Order history</Link></div>
          </>}
  </div>
}

export default function OrderPage() {
  const { id } = useParams()
  if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647) return <div className="container orders-page"><h1>Invalid order link</h1><Link className="button button-primary" to="/orders">Order history</Link></div>
  return <OrderDetails key={id} id={id} />
}
