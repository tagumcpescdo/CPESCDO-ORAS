import { ArrowRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

export default function AdminLanding() {
  return (
    <main className="admin-landing">
      <FloatingBubbles />
      <Link to="/" className="admin-brand"><img className="admin-brand-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="admin-brand-wordmark" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="ORAS logo" /><small>ADMIN</small></Link>
      <section className="admin-landing-card">
        <div className="admin-landing-icon"><img className="admin-landing-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="admin-landing-logo" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="ORAS logo" /></div>
        <span className="section-eyebrow">ADMIN PORTAL</span>
        <h1>Admin Portal<span>.</span></h1>
        <p>Manage your schedule, keep things flowing, and make room for what’s next.</p>
        <Link className="hero-cta" to="/admin/login">Login <ArrowRight size={18} /></Link>
      </section>
      <span className="admin-landing-foot">CPESCDO ORAS · Online Reservation and Appointment System</span>
    </main>
  )
}
