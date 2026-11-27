import { Link, Route, Routes } from 'react-router'
import SetupPage from './pages/SetupPage.jsx'

export default function App() {
  return (
    <Routes>
      <Route path="/" element={<SetupPage />} />
      <Route
        path="*"
        element={
          <main className="panel">
            <h1>Page not found</h1>
            <Link to="/">Return to the setup check</Link>
          </main>
        }
      />
    </Routes>
  )
}
