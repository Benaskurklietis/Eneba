import { Link } from 'react-router'
import useCollection from '../../hooks/useCollection.js'
import SectionState from '../SectionState.jsx'

export default function BannerSection() {
  const { status, data, retry } = useCollection('/api/homepage/banners')

  return (
    <section className="promotions" aria-label="Promotions" aria-busy={status === 'loading'}>
      {status === 'loading' ? (
        <div className="banner-loading skeleton" role="status"><span className="sr-only">Loading promotions…</span></div>
      ) : status === 'error' || data.length === 0 ? (
        <SectionState status={status} retry={retry} emptyMessage="There are no promotions at the moment. Check back soon." />
      ) : (
        <div className="banner-grid">
          {data.map((banner, index) => (
            <article key={banner.id} className={`promo-banner ${index === 0 ? 'promo-banner--featured' : ''}`}>
              <img src={banner.image_path} alt="" className="banner-art" />
              <div className="banner-content">
                <h2>{banner.title}</h2>
                <p>{banner.subtitle}</p>
                <Link className="button button-primary" to={banner.link_path}>{banner.button_text}</Link>
              </div>
            </article>
          ))}
        </div>
      )}
    </section>
  )
}
