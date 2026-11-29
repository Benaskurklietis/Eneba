const prices = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' })
const percentages = new Intl.NumberFormat('en-IE', { maximumFractionDigits: 0 })
const ratings = new Intl.NumberFormat('en-IE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

export function formatPrice(cents) { return prices.format(cents / 100) }
export function formatDiscount(percent) { return percentages.format(percent) }
export function formatRating(rating) { return ratings.format(rating) }
export function formatOrderDate(value) {
  return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}
