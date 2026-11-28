import { useEffect, useState } from 'react'
import { getApiResponse } from '../api/client.js'

export default function useApiResource(endpoint) {
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState(null)

  useEffect(() => {
    const controller = new AbortController()
    const timeout = setTimeout(() => {
      controller.abort()
      setResult({ endpoint, attempt, status: 'error' })
    }, 15000)

    getApiResponse(endpoint, controller.signal)
      .then((response) => {
        if (!controller.signal.aborted) setResult({ endpoint, attempt, status: 'success', response })
      })
      .catch((error) => {
        if (!controller.signal.aborted) setResult({ endpoint, attempt, status: 'error', error })
      })
      .finally(() => clearTimeout(timeout))

    return () => { clearTimeout(timeout); controller.abort() }
  }, [endpoint, attempt])

  // Hide previous results immediately when the URL changes. Only the request
  // matching the current URL/attempt may render, including during rapid changes.
  const current = result?.endpoint === endpoint && result.attempt === attempt
  return {
    ...(current ? result : { status: 'loading' }),
    retry: () => setAttempt((value) => value + 1),
  }
}
