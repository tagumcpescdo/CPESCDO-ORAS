import { Link } from 'react-router-dom'
import { ArrowRight, Bell, CalendarDays, ClipboardList } from 'lucide-react'
import Navbar from '../components/Navbar.jsx'
import Footer from '../components/Footer.jsx'
import { useClientAuth } from '../hooks/useClientAuth.jsx'

export default function MyDashboard() {
  const { client } = useClientAuth()
  return <div className="client-portal-page"><Navbar /><main className="client-portal-content">
    <section className="client-dashboard-hero"><span className="section-eyebrow">YOUR CPESCDO SPACE</span><h1>Welcome, {client?.full_name?.split(' ')[0] || 'there'}<span>.</span></h1><p>Manage your appointment requests and stay up to date.</p><Link className="hero-cta" to="/schedule">Choose an open date <ArrowRight size={17} /></Link></section>
    <div className="client-dashboard-links"><Link to="/my/bookings"><CalendarDays size={23} /><span><strong>My bookings</strong><small>Review your appointment requests</small></span><ArrowRight size={17} /></Link><Link to="/my/notifications"><Bell size={23} /><span><strong>Notifications</strong><small>See updates from the office</small></span><ArrowRight size={17} /></Link><Link to="/schedule"><ClipboardList size={23} /><span><strong>Request an appointment</strong><small>Choose an open office day</small></span><ArrowRight size={17} /></Link></div>
  </main><Footer /></div>
}
