import { useState } from 'react'
import { Link, Navigate, useLocation } from 'react-router'
import { useAuth } from '../auth/context.js'
import { authReturnPath } from '../auth/redirect.js'

export default function AuthPage({ mode }) {
  const registration = mode === 'register'
  const { user, status, refresh, submit } = useAuth()
  const { search } = useLocation()
  const target = authReturnPath(search)
  const [values, setValues] = useState({ email: '', password: '', password_confirmation: '' })
  const [fields, setFields] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const title = registration ? 'Create an account' : 'Log in'

  if (user) return <Navigate to={target} replace />

  async function onSubmit(event) {
    event.preventDefault()
    const invalid = {}
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email.trim())) invalid.email = 'Enter a valid email address.'
    if (!values.password) invalid.password = 'Enter your password.'
    else if (new TextEncoder().encode(values.password).length > 72) invalid.password = 'This password is too long. Try fewer characters.'
    else if (values.password.includes('\0')) invalid.password = 'This password contains an unsupported character.'
    else if (registration && Array.from(values.password).length < 12) invalid.password = 'Use at least 12 characters.'
    if (registration && values.password_confirmation !== values.password) invalid.password_confirmation = 'The passwords do not match.'
    setFields(invalid)
    setError('')
    if (Object.keys(invalid).length) return
    setBusy(true)
    try {
      await submit(mode, registration ? values : { email: values.email, password: values.password })
    } catch (failure) {
      setFields(failure.fields ?? {})
      setError(failure.status ? failure.message : 'We couldn’t connect to the account service. Please try again.')
    } finally {
      setBusy(false)
    }
  }

  function field(name, label, type, autoComplete) {
    return <div className="auth-field">
      <label htmlFor={`auth-${name}`}>{label}</label>
      <input id={`auth-${name}`} name={name} type={type} autoComplete={autoComplete} value={values[name]}
        maxLength={name === 'email' ? 254 : undefined} required aria-invalid={Boolean(fields[name])}
        aria-describedby={fields[name] ? `${name}-error` : name === 'password' && registration ? 'password-help' : undefined}
        onChange={(event) => setValues({ ...values, [name]: event.target.value })} />
      {fields[name] && <span className="field-error" id={`${name}-error`}>{fields[name]}</span>}
    </div>
  }

  return <div className="container auth-page">
    <nav aria-label="Breadcrumb" className="breadcrumb"><Link to="/">Home</Link><span>/</span><span>{title}</span></nav>
    <section className="auth-panel" aria-labelledby="auth-title">
      <span className="page-label">Benas Market account</span>
      <h1 id="auth-title">{title}</h1>
      <p>{registration ? 'One account for your next gaming adventure.' : 'Welcome back. Your next adventure awaits.'}</p>
      {status === 'loading' && <p role="status">Checking your session…</p>}
      {status === 'error' && <div className="auth-error" role="alert"><p>We couldn’t check your session.</p><button className="button button-secondary" onClick={() => refresh().catch(() => {})}>Try again</button></div>}
      <form onSubmit={onSubmit} noValidate>
        <fieldset disabled={busy || status !== 'ready'}>
          {field('email', 'Email address', 'email', 'email')}
          {field('password', 'Password', 'password', registration ? 'new-password' : 'current-password')}
          {registration && <><p className="auth-help" id="password-help">Use at least 12 characters. Spaces and symbols are welcome.</p>{field('password_confirmation', 'Confirm password', 'password', 'new-password')}</>}
          {error && <p className="auth-error" role="alert">{error}</p>}
          {Object.keys(fields).length > 0 && !error && <p className="sr-only" role="alert">Please check the highlighted fields.</p>}
          <button className="button button-primary auth-submit" type="submit">{busy ? 'Please wait…' : title}</button>
        </fieldset>
      </form>
      <p className="auth-switch">{registration ? 'Already have an account?' : 'New to Benas Market?'}{' '}
        <Link to={`/${registration ? 'login' : 'register'}${target === '/' ? '' : `?redirect=${encodeURIComponent(target)}`}`}>{registration ? 'Log in' : 'Create an account'}</Link>
      </p>
    </section>
  </div>
}
