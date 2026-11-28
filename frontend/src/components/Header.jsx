import { useEffect, useState } from 'react'
import { Link, NavLink, useLocation, useNavigate } from 'react-router'
import Brand from './Brand.jsx'
import Icon from './Icon.jsx'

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
          <Link className="icon-link" to="/cart" aria-label="Shopping cart"><Icon name="cart" /></Link>
          <Link className="login-link" to="/login"><Icon name="user" /><span>Log in</span></Link>
        </div>
      </div>
      <nav className="site-nav" aria-label="Main navigation">
        <div className="container nav-links">
          <NavLink to="/" end>Home</NavLink>
          <NavLink to="/store" end><Icon name="grid" />Store</NavLink>
          <Link to="/store?type=game&platform=Steam">Steam</Link>
          <Link to="/store?type=game&platform=PlayStation%205">PlayStation</Link>
          <Link to="/store?type=game&platform=Xbox%20Series%20X%7CS">Xbox</Link>
          <Link to="/store?type=game&platform=Nintendo%20Switch">Nintendo</Link>
          <Link to="/store?type=gift_card">Gift cards</Link>
        </div>
      </nav>
    </header>
  )
}
