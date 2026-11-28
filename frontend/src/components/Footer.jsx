import { Link } from 'react-router'
import Brand from './Brand.jsx'

const currentYear = new Date().getFullYear()

export default function Footer() {
  return (
    <footer className="site-footer">
      <div className="container footer-main">
        <div className="footer-brand"><Brand /><p>Demo marketplace.<br />No real payments or redeemable keys.</p></div>
        <div className="footer-links"><h2>Explore</h2><Link to="/store">Store</Link><Link to="/store?type=gift_card">Gift cards</Link><Link to="/#best-sellers">Best Sellers</Link><Link to="/#deals">Deals</Link></div>
        <div className="footer-links"><h2>Your account</h2><Link to="/login">Log in</Link><Link to="/register">Register</Link><Link to="/orders">Order history</Link><Link to="/cart">Shopping cart</Link></div>
      </div>
      <div className="container footer-bottom"><span>© {currentYear} Benas Market</span><span>Independent internship project · Unofficial demo</span></div>
    </footer>
  )
}
