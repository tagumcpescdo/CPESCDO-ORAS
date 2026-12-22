import { motion } from 'framer-motion'
import { ArrowRight, CalendarDays, CheckCircle2, Clock3 } from 'lucide-react'
import { Link } from 'react-router-dom'
import Footer from '../components/Footer.jsx'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import Navbar from '../components/Navbar.jsx'
import ServicesSection from '../components/ServicesSection.jsx'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

const steps = [
  { number: '01', title: 'Check available dates', text: 'Choose an open office day that works for you.' },
  { number: '02', title: 'Attend your appointment', text: 'Come by on your scheduled office day.' },
  { number: '03', title: 'Get connected to opportunities', text: 'Take your next step toward a new opportunity.' },
]

export default function LandingPage() {
  return (
    <div className="public-page">
      <FloatingBubbles />
      <Navbar />
      <main>
        <section className="hiring-hero">
          <div className="hero-glow" aria-hidden="true" />
          <motion.div className="hero-copy" initial={{ opacity: 0, y: 18 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: .6 }}>
            <span className="hero-eyebrow"><span /> CPESCDO ORAS · TAGUM CITY <span /></span>
            <h1 className="booking-hero-title"><span className="booking-hero-wordmark" role="img" aria-label="ORAS"><img src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="" /></span><span className="booking-hero-filipino-line booking-hero-prelude">NA PARA</span><span className="booking-hero-filipino-line">MAG PA APPOINTMENT!</span></h1>
            <p>CPESCDO Online Reservation and Appointment System (ORAS)</p>
            <Link to="/services" className="hero-cta">Schedule Now <ArrowRight size={18} /></Link>
            <span className="hero-motto">YOUR CPESCDO APPOINTMENT, MADE SIMPLE</span>
          </motion.div>
          <div className="hero-art" role="img" aria-label="ORAS appointment calendar illustration">
            <motion.div className="appointment-calendar-art" animate={{ y: [0, -9, 0], rotate: [-4, -2, -4] }} transition={{ duration: 5, repeat: Infinity, ease: 'easeInOut' }}>
              <div className="appointment-calendar-head">
                <span className="appointment-calendar-icon"><CalendarDays size={23} /></span>
                <span className="appointment-calendar-brand"><b>ORAS</b><small>BOOKING CALENDAR</small></span>
                <span className="appointment-calendar-indicator" />
              </div>
              <div className="appointment-calendar-content">
                <span className="appointment-calendar-label">CALENDAR PREVIEW</span>
                <strong className="appointment-calendar-prompt">Choose an open day</strong>
                <div className="appointment-calendar-week" aria-hidden="true">{['M', 'T', 'W', 'T', 'F', 'S', 'S'].map((day, index) => <span key={index}>{day}</span>)}</div>
                <div className="appointment-calendar-dates" aria-hidden="true">{Array.from({ length: 14 }, (_, index) => <span className={index === 9 ? 'is-selected' : ''} key={index}>{index + 1}</span>)}</div>
              </div>
            </motion.div>
            <motion.div className="appointment-calendar-note" animate={{ y: [0, -6, 0] }} transition={{ duration: 4, repeat: Infinity, ease: 'easeInOut' }}>
              <span className="appointment-calendar-check"><CheckCircle2 size={22} /></span>
              <span><b>BOOK WITH EASE</b><small>Choose your service and date</small></span>
            </motion.div>
            <div className="appointment-calendar-all-day"><Clock3 size={15} /><span>Full office day</span></div>
            <span className="hero-star star-a">✦</span><span className="hero-star star-b">✳</span><span className="hero-star star-c">✦</span>
          </div>
        </section>

        <ServicesSection />

        <section className="jobs4u-section">
          <motion.div className="jobs4u-card" initial={{ opacity: 0, y: 20 }} whileInView={{ opacity: 1, y: 0 }} viewport={{ once: true, amount: .25 }}>
            <div className="jobs4u-burst" aria-hidden="true">✦</div>
            <div className="jobs4u-wordmark" aria-label="Jobs4U"><span>J</span><span>O</span><span>B</span><span className="jobs-blue">S</span><span className="jobs-blue">4</span><span className="jobs-red">U</span></div>
            <div className="jobs4u-copy"><span className="section-eyebrow">YOUR NEXT CHAPTER STARTS HERE</span><h2>JOBS4U</h2><p>Fresh opportunities knocking just for you!</p><Link to="/schedule">Request an appointment <ArrowRight size={16} /></Link></div>
            <span className="jobs4u-sparkle sparkle-one">✦</span><span className="jobs4u-sparkle sparkle-two">✳</span>
          </motion.div>
        </section>

        <section className="how-section">
          <div className="section-intro"><span className="section-eyebrow">YOUR NEXT STEP, MADE SIMPLE</span><h2>How it works<span>.</span></h2><p>Three little steps toward something new.</p></div>
          <div className="steps-row">
            {steps.map((step, index) => <motion.article className="step-card" key={step.number} initial={{ opacity: 0, y: 16 }} whileInView={{ opacity: 1, y: 0 }} viewport={{ once: true, amount: .25 }} transition={{ delay: index * .13 }}>
              <span className="step-number">{step.number}</span><span className="step-check"><CheckCircle2 size={20} /></span><h3>{step.title}</h3><p>{step.text}</p>{index < 2 && <span className="step-connector" aria-hidden="true" />}
            </motion.article>)}
          </div>
          <Link className="steps-cta" to="/schedule">Let's get started <ArrowRight size={17} /></Link>
        </section>
      </main>
      <Footer />
    </div>
  )
}
