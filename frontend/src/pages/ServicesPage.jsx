import Footer from '../components/Footer.jsx'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import Navbar from '../components/Navbar.jsx'
import ServicesSection from '../components/ServicesSection.jsx'

export default function ServicesPage() {
  return <div className="public-page"><FloatingBubbles /><Navbar /><main><ServicesSection fullPage /></main><Footer /></div>
}
