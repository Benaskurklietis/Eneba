export async function getHealth(signal) {
  const response = await fetch('/api/health', { signal })

  if (!response.ok) {
    throw new Error(`API returned HTTP ${response.status}. Check the PHP server terminal.`)
  }

  const { data } = await response.json()

  if (data?.status !== 'ok' || data.database?.status !== 'connected') {
    throw new Error('The API responded, but the database check did not pass.')
  }

  return data
}
