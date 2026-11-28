import { Link } from 'react-router'
import useCollection from '../../hooks/useCollection.js'
import ProductCard from '../ProductCard.jsx'
import SectionState from '../SectionState.jsx'

export default function ProductSection({ id, title, endpoint, storeLink }) {
  const { status, data, retry } = useCollection(endpoint)

  return (
    <section id={id} className="product-section" aria-labelledby={`${id}-heading`} aria-busy={status === 'loading'}>
      <div className="section-heading"><h2 id={`${id}-heading`}>{title}</h2><Link to={storeLink} className="text-link">View all</Link></div>
      {status === 'loading' ? (
        <div role="status"><span className="sr-only">Loading {title.toLowerCase()}…</span>
          <div className="product-grid" aria-hidden="true">{Array.from({ length: 6 }, (_, index) => <div className="product-skeleton skeleton" key={index} />)}</div>
        </div>
      ) : status === 'error' || data.length === 0 ? (
        <SectionState status={status} retry={retry} emptyMessage={`There are no ${title.toLowerCase()} available right now.`} />
      ) : (
        <div className="product-grid">{data.map((product) => <ProductCard key={product.id} product={product} />)}</div>
      )}
    </section>
  )
}
