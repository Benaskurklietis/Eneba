import { Route, Routes } from 'react-router'
import Layout from './components/Layout.jsx'
import HomePage from './pages/HomePage.jsx'
import PlaceholderPage from './pages/PlaceholderPage.jsx'
import StorePage from './pages/StorePage.jsx'
import ProductPage from './pages/ProductPage.jsx'

export default function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<HomePage />} />
        <Route path="store" element={<StorePage />} />
        <Route path="products/:id" element={<ProductPage />} />
        <Route path="login" element={<PlaceholderPage kind="login" />} />
        <Route path="register" element={<PlaceholderPage kind="register" />} />
        <Route path="cart" element={<PlaceholderPage kind="cart" />} />
        <Route path="orders" element={<PlaceholderPage kind="orders" />} />
        <Route path="checkout" element={<PlaceholderPage kind="checkout" />} />
        <Route path="*" element={<PlaceholderPage kind="missing" />} />
      </Route>
    </Routes>
  )
}
