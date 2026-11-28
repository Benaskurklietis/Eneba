import { useState } from 'react'

const filterFields = [
  ['platform', 'Platform', 'platforms'],
  ['region', 'Region', 'regions'],
  ['type', 'Product type', 'types'],
  ['genre', 'Genre', 'genres'],
]
const typeLabels = { game: 'Video games', gift_card: 'Gift cards' }

function euroInput(cents) {
  if (!cents || !/^(0|[1-9][0-9]*)$/.test(cents) || Number(cents) > 2147483647) return ''
  return `${Math.floor(Number(cents) / 100)}.${String(Number(cents) % 100).padStart(2, '0')}`
}

function centsFromEuros(value) {
  if (!value.trim()) return null
  const match = /^(\d+)(?:[.,](\d{1,2}))?$/.exec(value.trim())
  if (!match) throw new Error('Enter prices with up to two decimal places.')
  const cents = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'))
  if (!Number.isSafeInteger(cents) || cents > 2147483647) throw new Error('The price is too large.')
  return cents
}

function PriceRange({ minimum, maximum, range, onChange }) {
  const [min, setMin] = useState(euroInput(minimum))
  const [max, setMax] = useState(euroInput(maximum))
  const [error, setError] = useState('')

  function apply(event) {
    event.preventDefault()
    try {
      const low = centsFromEuros(min)
      const high = centsFromEuros(max)
      if (low !== null && high !== null && low > high) throw new Error('The minimum price must not exceed the maximum.')
      setError('')
      onChange({ min_price_cents: low, max_price_cents: high })
    } catch (problem) {
      setError(problem.message)
    }
  }

  return (
    <form className="price-filter" onSubmit={apply}>
      <fieldset>
        <legend>Price range</legend>
        <div className="price-inputs">
          <label htmlFor="minimum-price">Min (€)<input id="minimum-price" inputMode="decimal" value={min} placeholder={euroInput(String(range.min_price_cents ?? ''))} onChange={(event) => setMin(event.target.value)} aria-describedby={error ? 'price-error' : undefined} /></label>
          <label htmlFor="maximum-price">Max (€)<input id="maximum-price" inputMode="decimal" value={max} placeholder={euroInput(String(range.max_price_cents ?? ''))} onChange={(event) => setMax(event.target.value)} aria-describedby={error ? 'price-error' : undefined} /></label>
        </div>
        {error && <p id="price-error" className="filter-error" role="alert">{error}</p>}
        <button type="submit" className="button button-primary">Apply price</button>
      </fieldset>
    </form>
  )
}

export default function FilterSidebar({ options, parameters, onChange, onClear }) {
  const minimum = parameters.get('min_price_cents') ?? ''
  const maximum = parameters.get('max_price_cents') ?? ''

  return (
    <>
      <div className="filter-heading"><h2 id="filter-heading">Filters</h2><button type="button" className="text-button" onClick={onClear}>Clear filters</button></div>
      {filterFields.map(([name, label, key]) => {
        const value = parameters.get(name) ?? ''
        return (
          <label className="filter-field" key={name} htmlFor={`filter-${name}`}>
            {label}
            <select id={`filter-${name}`} value={value} onChange={(event) => onChange({ [name]: event.target.value })}>
              <option value="">All {label.toLowerCase()}s</option>
              {value && !options[key].includes(value) && <option value={value}>{value}</option>}
              {options[key].map((option) => <option key={option} value={option}>{name === 'type' ? typeLabels[option] ?? option : option}</option>)}
            </select>
          </label>
        )
      })}
      <PriceRange key={`${minimum}:${maximum}`} minimum={minimum} maximum={maximum} range={options.price_range} onChange={onChange} />
    </>
  )
}
