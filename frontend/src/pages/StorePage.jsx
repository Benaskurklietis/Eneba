import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import useApiResource from '../hooks/useApiResource.js'
import ProductCard from '../components/ProductCard.jsx'
import FilterSidebar from '../components/store/FilterSidebar.jsx'
import Pagination from '../components/store/Pagination.jsx'

const sortOptions = [
  ['popularity_desc', 'Popularity: highest first'], ['popularity_asc', 'Popularity: lowest first'],
  ['price_asc', 'Price: low to high'], ['price_desc', 'Price: high to low'],
  ['name_asc', 'Name: A–Z'], ['name_desc', 'Name: Z–A'], ['discount', 'Discount: highest first'],
]

function validCatalog(response) {
  return Array.isArray(response?.data) && response.meta && ['page', 'per_page', 'total', 'total_pages'].every((key) => Number.isInteger(response.meta[key]))
    && response.meta.page > 0 && response.meta.per_page > 0 && response.meta.total >= 0 && response.meta.total_pages >= 0
}

export default function StorePage() {
  const [parameters, setParameters] = useSearchParams()
  const [filtersOpen, setFiltersOpen] = useState(false)
  const queryString = parameters.toString()
  const catalog = useApiResource(`/api/products${queryString ? `?${queryString}` : ''}`)
  const filters = useApiResource('/api/filters')
  const options = filters.response?.data
  const validFilters = options && ['platforms', 'regions', 'types', 'genres'].every((key) => Array.isArray(options[key])) && options.price_range
  const ready = catalog.status === 'success' && validCatalog(catalog.response)
  const failed = catalog.status === 'error' || (catalog.status === 'success' && !ready)
  const products = ready ? catalog.response.data : []
  const meta = ready ? catalog.response.meta : null
  const query = parameters.get('q')
  const selectedSort = parameters.get('sort') ?? 'popularity_desc'

  function changeOptions(changes) {
    const next = new URLSearchParams(parameters)
    for (const [key, value] of Object.entries(changes)) {
      if (value === '' || value === null) next.delete(key)
      else next.set(key, String(value))
    }
    next.delete('page')
    setParameters(next)
  }
  function clearOptions() { setParameters({}) }

  let count = 'Loading products…'
  if (failed) count = 'Results unavailable'
  if (ready) {
    const first = (meta.page - 1) * meta.per_page + 1
    count = products.length ? `Showing ${first}–${first + products.length - 1} of ${meta.total} products` : `${meta.total} products`
  }

  return (
    <div className="container store-page">
      <nav className="breadcrumb" aria-label="Breadcrumb"><Link to="/">Home</Link><span>/</span><span>Store</span></nav>
      <div className="store-heading"><h1>Store</h1>{query && <p>Search results for <strong>“{query}”</strong><button type="button" className="text-button" onClick={() => changeOptions({ q: '' })}>Clear search</button></p>}</div>
      <button type="button" className="button filter-toggle" aria-expanded={filtersOpen} aria-controls="store-filters" onClick={() => setFiltersOpen((open) => !open)}>{filtersOpen ? 'Hide filters' : 'Show filters'}</button>
      <div className="store-layout">
        <aside id="store-filters" className={`store-sidebar ${filtersOpen ? 'is-open' : ''}`} aria-label="Catalog filters" aria-busy={filters.status === 'loading'}>
          {filters.status === 'loading' ? <div className="filters-loading" role="status"><h2>Filters</h2><p>Loading filters…</p></div>
            : filters.status === 'error' || !validFilters ? <div className="filter-load-error" role="alert"><h2>Filters</h2><p>Filter options are unavailable.</p><button type="button" className="button button-primary" onClick={filters.retry}>Retry filters</button><button type="button" className="text-button" onClick={clearOptions}>Clear filters</button></div>
              : <FilterSidebar options={options} parameters={parameters} onChange={changeOptions} onClear={clearOptions} />}
        </aside>
        <section id="store-results" className="store-results" aria-label="Product catalog" aria-busy={catalog.status === 'loading'}>
          <h2 className="sr-only">Products</h2>
          <div className="catalog-toolbar"><p className="result-count" role="status">{count}</p>
            <label className="sort-control" htmlFor="catalog-sort">Sort by<select id="catalog-sort" value={selectedSort} onChange={(event) => changeOptions({ sort: event.target.value })}>
              {!sortOptions.some(([value]) => value === selectedSort) && <option value={selectedSort}>Invalid sort</option>}
              {sortOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select></label>
          </div>
          {catalog.status === 'loading' ? <div role="status"><span className="sr-only">Loading catalog…</span><div className="product-grid" aria-hidden="true">{Array.from({ length: 8 }, (_, index) => <div key={index} className="product-skeleton skeleton" />)}</div></div>
            : failed ? <div className="section-state" role="alert"><p>{catalog.error?.status === 400 ? 'Some search or filter settings are invalid. Reset the catalog and try again.' : 'The catalog is unavailable right now. Please try again.'}</p><div className="state-actions"><button className="button button-primary" type="button" onClick={catalog.retry}>Try again</button><button className="button button-secondary" type="button" onClick={clearOptions}>Reset catalog</button></div></div>
              : products.length === 0 ? <div className="section-state"><h2>{meta.total > 0 ? 'No products on this page' : 'No products found'}</h2><p>{meta.total > 0 ? 'Return to the first page to see the matching products.' : 'Try a different search or change your filters.'}</p>{meta.total > 0 ? <button className="button button-primary" type="button" onClick={() => changeOptions({})}>Go to first page</button> : <button className="button button-primary" type="button" onClick={clearOptions}>Reset search and filters</button>}</div>
                : <><div className="product-grid">{products.map((product) => <ProductCard key={product.id} product={product} />)}</div><Pagination meta={meta} parameters={parameters} /></>}
        </section>
      </div>
    </div>
  )
}
