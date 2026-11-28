import { getApiResponse } from '../api/client.js'
import { validId, validPrice } from './model.js'

export async function loadCartProduct(id, signal) {
  try {
    const [details, listing] = await Promise.all([
      getApiResponse(`/api/products/${id}`, signal), getApiResponse(`/api/products/${id}/offers`, signal),
    ])
    const product = details.data
    const offers = listing.data
    if (!product || product.id !== id || !['name', 'platform', 'region', 'image_path'].every((key) => typeof product[key] === 'string')
      || !product.image_path.startsWith('/images/products/') || /[?#\\]/.test(product.image_path) || product.image_path.includes('..')
      || !Array.isArray(offers) || new Set(offers.map((offer) => offer?.id)).size !== offers.length
      || !offers.every((offer) => offer && validId(offer.id) && offer.product_id === id && validPrice(offer.price_cents)
        && offer.currency === 'EUR' && Number.isSafeInteger(offer.available_stock) && offer.available_stock > 0
        && typeof offer.seller?.name === 'string')) throw new Error('Invalid cart response')
    return { status: 'ready', product, offers }
  } catch (error) {
    if (signal?.aborted) throw error
    return { status: error.status === 404 ? 'unavailable' : 'error', offers: [] }
  }
}
