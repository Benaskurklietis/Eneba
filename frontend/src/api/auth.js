export async function authRequest(path, { body, token } = {}) {
  const response = await fetch(`/api/auth/${path}`, {
    method: body === undefined ? 'GET' : 'POST',
    credentials: 'same-origin',
    headers: body === undefined ? {} : { 'Content-Type': 'application/json', 'X-CSRF-Token': token ?? '' },
    body: body === undefined ? undefined : JSON.stringify(body),
    signal: AbortSignal.timeout(15000),
  })
  const payload = await response.json()
  return { status: response.status, payload, token: response.headers.get('X-CSRF-Token') }
}

export function authError(result) {
  const error = new Error(result.payload?.error?.message ?? 'Account service is unavailable. Please try again.')
  error.status = result.status
  error.fields = result.payload?.error?.details?.fields ?? {}
  return error
}
