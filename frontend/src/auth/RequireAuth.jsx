import { Fragment, useEffect, useState } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router'
import { useAuth } from './context.js'

export default function RequireAuth() {
  const { status, user, refresh } = useAuth()
  const location = useLocation()
  const [checkedKey, setCheckedKey] = useState(null)

  // Check the server on entry as well as initial load: an old in-memory user
  // must not make an expired session appear authenticated.
  useEffect(() => {
    let active = true
    refresh().catch(() => {}).finally(() => { if (active) setCheckedKey(location.key) })
    return () => { active = false }
  }, [refresh, location.key])

  if (checkedKey !== location.key || status === 'loading') {
    return <div className="container auth-status" role="status">Checking your session…</div>
  }
  if (status === 'error') {
    return <div className="container auth-status" role="alert"><p>We couldn’t check your session.</p><button className="button button-primary" onClick={() => refresh().catch(() => {})}>Try again</button></div>
  }
  if (!user) {
    const target = location.pathname + location.search + location.hash
    return <Navigate to={`/login?redirect=${encodeURIComponent(target)}`} replace />
  }
  // An account switch must unmount pages containing another account's keys.
  return <Fragment key={user.id}><Outlet /></Fragment>
}
