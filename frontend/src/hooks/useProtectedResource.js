import { useEffect, useState } from 'react'
import { useAuth } from '../auth/context.js'

export default function useProtectedResource(endpoint) {
  const { request, user } = useAuth()
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState(null)
  const owner = user?.id
  useEffect(() => {
    let active = true
    request(endpoint).then((response) => {
      if (active) setResult({ endpoint, owner, attempt, status: 'success', response })
    }).catch((error) => {
      if (active) setResult({ endpoint, owner, attempt, status: 'error', error })
    })
    return () => { active = false }
  }, [endpoint, owner, attempt, request])
  return {
    ...(result?.endpoint === endpoint && result.owner === owner && result.attempt === attempt ? result : { status: 'loading' }),
    retry: () => setAttempt((value) => value + 1),
  }
}
