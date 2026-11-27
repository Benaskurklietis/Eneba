import { useEffect, useState } from 'react'
import { getHealth } from '../api/health.js'

export default function SetupPage() {
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState({ state: 'loading' })

  useEffect(() => {
    const controller = new AbortController()

    getHealth(controller.signal)
      .then((data) => setResult({ state: 'success', data }))
      .catch((error) => {
        if (!controller.signal.aborted) {
          setResult({ state: 'error', message: error.message })
        }
      })

    return () => controller.abort()
  }, [attempt])

  return (
    <main className="panel">
      <p className="eyebrow">ENEBA INTERNSHIP PROJECT · STEP 1</p>
      <h1>Development setup</h1>
      <p>React frontend, PHP REST API and SQLite database.</p>

      <section className="status" aria-live="polite" aria-busy={result.state === 'loading'}>
        <h2>Connection check</h2>
        {result.state === 'loading' && <p>Connecting to the backend…</p>}
        {result.state === 'success' && (
          <>
            <p className="success">{result.data.message}</p>
            <p>SQLite: {result.data.database.status}</p>
          </>
        )}
        {result.state === 'error' && (
          <>
            <p className="error">Connection failed: {result.message}</p>
            <p>Start the PHP server on port 8000, then try again.</p>
          </>
        )}
      </section>

      <button
        type="button"
        disabled={result.state === 'loading'}
        onClick={() => {
          setResult({ state: 'loading' })
          setAttempt((previous) => previous + 1)
        }}
      >
        Check again
      </button>
    </main>
  )
}
