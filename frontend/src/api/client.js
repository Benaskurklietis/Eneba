export async function getApiResponse(endpoint, signal) {
  const response = await fetch(endpoint, { signal })
  if (!response.ok) {
    const error = new Error('Request unavailable')
    error.status = response.status
    throw error
  }
  const result = await response.json()
  if (!result || !Object.hasOwn(result, 'data')) throw new Error('Unexpected API response')
  return result
}

export async function getCollection(endpoint, signal) {
  const { data } = await getApiResponse(endpoint, signal)
  if (!Array.isArray(data)) throw new Error('Unexpected collection response')
  return data
}
