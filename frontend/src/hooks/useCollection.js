import { useEffect, useState } from 'react'
import { getCollection } from '../api/client.js'

export default function useCollection(endpoint) {
  const [result, setResult] = useState({ status: 'loading', data: [] })
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    const timeout = setTimeout(() => {
      controller.abort()
      setResult({ status: 'error', data: [] })
    }, 15000)

    getCollection(endpoint, controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setResult({ status: 'success', data })
      })
      .catch(() => {
        if (!controller.signal.aborted) setResult({ status: 'error', data: [] })
      })
      .finally(() => clearTimeout(timeout))

    return () => {
      clearTimeout(timeout)
      controller.abort()
    }
  }, [endpoint, attempt])

  function retry() {
    setResult({ status: 'loading', data: [] })
    setAttempt((value) => value + 1)
  }

  return { ...result, retry }
}
