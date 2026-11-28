import { Link } from 'react-router'

export default function ProductState({ title, children, retry }) {
  return (
    <div className="container product-page">
      <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><Link to="/store">Store</Link><span>/</span><span aria-current="page">Product details</span></nav>
      <div className="placeholder-panel product-state" role={retry ? 'alert' : 'status'}>
        <h1>{title}</h1>
        <p>{children}</p>
        <div className="state-actions">
          {retry && <button className="button button-primary" type="button" onClick={retry}>Try again</button>}
          <Link className={`button ${retry ? 'button-secondary' : 'button-primary'}`} to="/store">Browse the Store</Link>
        </div>
      </div>
    </div>
  )
}
