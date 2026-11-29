import { useCallback, useEffect, useRef, useState } from 'react'
import { authError, authRequest, sessionRequest } from '../api/auth.js'
import { AuthContext } from './context.js'

export function AuthProvider({ children }) {
  const [session, setSession] = useState({ status: 'loading', user: null })
  const token = useRef(null)
  const queue = useRef(Promise.resolve())

  // Serialize requests so session/cookie rotation cannot race another auth call,
  // including React StrictMode's development-only repeated mount effect.
  const enqueue = useCallback((task) => {
    const operation = queue.current.then(task)
    queue.current = operation.catch(() => {})
    return operation
  }, [])

  const readSession = useCallback(async () => {
    try {
      const result = await authRequest('me')
      token.current = result.token
      if (result.status !== 200 && result.status !== 401) throw authError(result)
      const user = result.status === 200 ? result.payload.data.user : null
      setSession({ status: 'ready', user })
      return user
    } catch (error) {
      setSession({ status: 'error', user: null })
      throw error
    }
  }, [])

  const refresh = useCallback(() => enqueue(readSession), [enqueue, readSession])
  const submit = useCallback((action, body) => enqueue(async () => {
    if (!token.current) await readSession()
    const result = await authRequest(action, { body, token: token.current })
    // Even a CSRF rejection supplies the fresh token for the next explicit try.
    if (result.token) token.current = result.token
    if (result.status < 200 || result.status >= 300) throw authError(result)
    setSession({ status: 'ready', user: result.payload.data.user })
    return result.payload.data.user
  }), [enqueue, readSession])

  // Reuse the in-memory CSRF token and cookie queue for private purchase APIs.
  const request = useCallback((endpoint, options = {}) => enqueue(async () => {
    if (!token.current) await readSession()
    const result = await sessionRequest(endpoint, { ...options, token: token.current })
    if (result.token) token.current = result.token
    if (result.status === 401) setSession({ status: 'ready', user: null })
    if (result.status < 200 || result.status >= 300) throw authError(result)
    return result.payload
  }), [enqueue, readSession])

  useEffect(() => {
    refresh().catch(() => {})
    const onFocus = () => { refresh().catch(() => {}) }
    window.addEventListener('focus', onFocus)
    return () => window.removeEventListener('focus', onFocus)
  }, [refresh])

  return <AuthContext.Provider value={{ ...session, refresh, submit, request }}>{children}</AuthContext.Provider>
}
