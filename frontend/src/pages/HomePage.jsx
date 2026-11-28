import BannerSection from '../components/homepage/BannerSection.jsx'
import ProductSection from '../components/homepage/ProductSection.jsx'

export default function HomePage() {
  return (
    <div className="container homepage">
      <h1 className="sr-only">Benas Market — games and gift cards</h1>
      <BannerSection />
      <ProductSection id="best-sellers" title="Best Sellers" endpoint="/api/homepage/best-sellers?limit=6" storeLink="/store?sort=popularity_desc" />
      <ProductSection id="deals" title="Deals" endpoint="/api/homepage/deals?limit=6" storeLink="/store?sort=discount" />
    </div>
  )
}
