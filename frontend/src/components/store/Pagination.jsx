import { Link } from 'react-router'

export default function Pagination({ meta, parameters }) {
  if (meta.total_pages < 2) return null
  const start = Math.max(1, Math.min(meta.page - 2, meta.total_pages - 4))
  const pages = Array.from({ length: Math.min(5, meta.total_pages) }, (_, index) => start + index)

  function pageLink(page) {
    const next = new URLSearchParams(parameters)
    next.set('page', String(page))
    return `/store?${next}`
  }
  function scrollToResults() { document.getElementById('store-results')?.scrollIntoView() }

  return (
    <nav className="pagination" aria-label="Catalog pagination">
      {meta.page > 1 ? <Link to={pageLink(meta.page - 1)} onClick={scrollToResults}>Previous</Link> : <span className="pagination-disabled">Previous</span>}
      <div className="pagination-pages">
        {pages.map((page) => <Link key={page} to={pageLink(page)} aria-current={page === meta.page ? 'page' : undefined} aria-label={`Page ${page}`} onClick={scrollToResults}>{page}</Link>)}
      </div>
      {meta.page < meta.total_pages ? <Link to={pageLink(meta.page + 1)} onClick={scrollToResults}>Next</Link> : <span className="pagination-disabled">Next</span>}
    </nav>
  )
}
