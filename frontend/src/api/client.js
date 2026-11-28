export async function getCollection(endpoint, signal) {
  const response = await fetch(endpoint, { signal })
  if (!response.ok) throw new Error('Section unavailable')

  const { data } = await response.json()
  if (!Array.isArray(data)) throw new Error('Unexpected collection response')
  return data
}
