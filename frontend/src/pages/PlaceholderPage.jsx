import { Link } from 'react-router'

const pageContent = {
  login: ['Log in', 'Account sign-in is coming soon.'],
  register: ['Create an account', 'Registration is coming soon.'],
  cart: ['Shopping cart', 'Your shopping cart is coming soon.'],
  orders: ['Order history', 'Your past purchases will appear here once accounts and checkout are available.'],
  checkout: ['Checkout', 'Simulated checkout is coming soon.'],
  missing: ['Page not found', 'We couldn’t find the page you’re looking for.'],
}

export default function PlaceholderPage({ kind }) {
  const [title, description] = pageContent[kind]

  return (
    <div className="container placeholder-page">
      <nav aria-label="Breadcrumb" className="breadcrumb"><Link to="/">Home</Link><span>/</span><span>{title}</span></nav>
      <div className="placeholder-panel">
        <span className="page-label">{kind === 'missing' ? '404' : 'Coming soon'}</span>
        <h1>{title}</h1>
        <p>{description}</p>
        <Link className="button button-primary" to="/">Back to homepage</Link>
      </div>
    </div>
  )
}
