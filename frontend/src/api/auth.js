export async function authRequest(path, { body, token } = {}) {
  return sessionRequest(`/api/auth/${path}`, { body, token })
}

export async function sessionRequest(endpoint, { body, token } = {}) {
  const response = await fetch(endpoint, {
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
  error.details = result.payload?.error?.details ?? {}
  error.code = result.payload?.error?.code
  return error
}
