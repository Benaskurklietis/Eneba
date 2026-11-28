export default function SectionState({ status, emptyMessage, retry }) {
  if (status === 'error') {
    return (
      <div className="section-state" role="alert">
        <p>This section is unavailable right now.</p>
        <button className="button button-primary" type="button" onClick={retry}>Try again</button>
      </div>
    )
  }
  return <div className="section-state" role="status"><p>{emptyMessage}</p></div>
}
