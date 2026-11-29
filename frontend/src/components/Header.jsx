import { useEffect, useState } from 'react'
import { Link, NavLink, useLocation, useNavigate } from 'react-router'
import Brand from './Brand.jsx'
import Icon from './Icon.jsx'
import { useAuth } from '../auth/context.js'
import { useCart } from '../cart/context.js'

function SearchForm() {
  const { pathname, search } = useLocation()
  const initialQuery = new URLSearchParams(search).get('q') ?? ''
  const [query, setQuery] = useState(initialQuery)
  const navigate = useNavigate()

  function submit(event) {
    event.preventDefault()
    const parameters = new URLSearchParams(pathname === '/store' ? search : '')
    if (query.trim()) parameters.set('q', query.trim())
    else parameters.delete('q')
    parameters.delete('page')
    navigate(`/store${parameters.size ? `?${parameters}` : ''}`)
  }

  return (
    <form className="search-form" role="search" onSubmit={submit}>
      <label className="sr-only" htmlFor="global-search">Search games and gift cards</label>
      <input id="global-search" name="q" type="search" maxLength="200" placeholder="Search games, gift cards and more…" value={query} onChange={(event) => setQuery(event.target.value)} />
      <button type="submit" className="search-submit" aria-label="Search"><Icon name="search" /></button>
    </form>
  )
}

export default function Header() {
  const location = useLocation()
  const { user, status, submit } = useAuth()
  const { count, storageWarning } = useCart()
  const [loggingOut, setLoggingOut] = useState(false)
  const [logoutError, setLogoutError] = useState('')
  async function logout() {
    setLoggingOut(true)
    setLogoutError('')
    try {
      await submit('logout', {})
    } catch {
      setLogoutError('Logout failed. Please try again.')
    } finally {
      setLoggingOut(false)
    }
  }
  useEffect(() => {
    if (location.hash) {
      document.getElementById(location.hash.slice(1))?.scrollIntoView()
    } else {
      window.scrollTo(0, 0)
    }
  }, [location.pathname, location.hash])

  return (
    <header className="site-header">
      <div className="container header-main">
        <Brand />
        <SearchForm key={location.search} />
        <div className="header-actions">
          <span className="currency-label">EUR</span>
          <Link className="icon-link cart-link" to="/cart" aria-label="Shopping cart" aria-describedby="cart-count-description"><Icon name="cart" />
            {count > 0 && <span className="cart-count" aria-hidden="true">{count > 99 ? '99+' : count}</span>}
            <span className="sr-only" id="cart-count-description">{count} {count === 1 ? 'item' : 'items'} in your cart</span>
          </Link>
          {user ? <>
            <Link className="login-link account-link" to="/orders" aria-label={`Order history for ${user.email}`} title={user.email}><Icon name="user" /><span>{user.display_name}</span></Link>
            <button className="logout-button" onClick={logout} disabled={loggingOut}>{loggingOut ? 'Wait…' : 'Log out'}</button>
          </> : status === 'loading' ? <span className="account-check" role="status">Checking…</span>
            : <Link className="login-link" to="/login"><Icon name="user" /><span>Log in</span></Link>}
        </div>
      </div>
      {logoutError && <p className="container logout-error" role="alert">{logoutError}</p>}
      {storageWarning && <p className="container cart-warning" role="alert">{storageWarning}</p>}
      <nav className="site-nav" aria-label="Main navigation">
        <div className="container nav-links">
          <NavLink to="/" end>Home</NavLink>
          <NavLink to="/store" end><Icon name="grid" />Store</NavLink>
          <Link to="/store?type=game&platform=Steam">Steam</Link>
          <Link to="/store?type=game&platform=PlayStation%205">PlayStation</Link>
          <Link to="/store?type=game&platform=Xbox%20Series%20X%7CS">Xbox</Link>
          <Link to="/store?type=game&platform=Nintendo%20Switch">Nintendo</Link>
          <Link to="/store?type=gift_card">Gift cards</Link>
          {user && <NavLink to="/orders">My orders</NavLink>}
        </div>
      </nav>
    </header>
  )
}
