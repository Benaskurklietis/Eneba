import { Link } from 'react-router'

export default function Brand() {
  return (
    <Link className="brand" to="/" aria-label="Benas Market home">
      <svg className="brand-mark" width="36" height="40" viewBox="0 0 36 40" aria-hidden="true">
        <path d="M0 8 18 0l18 8-18 9Z" fill="var(--color-yellow)" />
        <path d="m0 19 18 9 18-9v9l-18 9L0 28Z" fill="var(--color-accent)" />
        <path d="m0 9 18 9 18-9v8l-18 9L0 17Z" fill="var(--color-text)" />
      </svg>
      <span>benas<span className="brand-light">market</span></span>
    </Link>
  )
}
