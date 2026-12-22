import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { ChevronDown, LogOut, Menu, UserRound, X } from 'lucide-react'
import { useClientAuth } from '../hooks/useClientAuth.jsx'
import NotificationBell from './NotificationBell.jsx'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

export default function Navbar() {
  const [open, setOpen] = useState(false)
  const [profileOpen, setProfileOpen] = useState(false)
  const [hidden, setHidden] = useState(false)
  const lastScrollY = useRef(0)
  const location = useLocation()
  const navigate = useNavigate()
  const clientAuth = useClientAuth()
  const scheduleActive = location.pathname === '/schedule'
  const { status, client, checkSession } = clientAuth

  useEffect(() => {
    if (status === 'unknown') checkSession()
  }, [status, checkSession])

  useEffect(() => {
    lastScrollY.current = window.scrollY
    const handleScroll = () => {
      const currentScrollY = window.scrollY
      const delta = currentScrollY - lastScrollY.current

      if (currentScrollY <= 48 || open || profileOpen) {
        setHidden(false)
        lastScrollY.current = currentScrollY
        return
      }

      if (delta > 8) setHidden(true)
      else if (delta < -8) setHidden(false)
      if (Math.abs(delta) > 8) lastScrollY.current = currentScrollY
    }

    window.addEventListener('scroll', handleScroll, { passive: true })
    return () => window.removeEventListener('scroll', handleScroll)
  }, [open, profileOpen])

  useEffect(() => {
    if (!open) return undefined

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') setOpen(false)
    }
    window.addEventListener('keydown', handleKeyDown)
    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', handleKeyDown)
    }
  }, [open])

  const logout = async () => {
    await clientAuth.logout()
    setProfileOpen(false)
    navigate('/')
  }

  return (
    <header className={`public-nav-wrap${hidden ? ' is-hidden' : ''}${open ? ' menu-open' : ''}`}>
      {open && <button className="mobile-nav-backdrop" type="button" onClick={() => setOpen(false)} aria-label="Close navigation menu" />}
      <nav className="public-nav" aria-label="Public navigation">
        <Link className="logo-slot" to="/" aria-label="CPESCDO home"><span className="brand-lockup"><img className="cpescdo-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="logo-wordmark" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="CPESCDO ORAS" /></span></Link>
        <button className={`nav-menu-toggle${open ? ' is-open' : ''}`} type="button" aria-expanded={open} aria-controls="public-nav-menu" aria-label={open ? 'Close menu' : 'Open menu'} onClick={() => setOpen((value) => !value)}>{open ? <X size={21} /> : <Menu size={21} />}</button>
        <div className={`public-nav-links${open ? ' open' : ''}`} id="public-nav-menu">
          <Link className="mobile-drawer-brand" to="/" aria-label="CPESCDO home" onClick={() => setOpen(false)}><span className="brand-lockup"><img className="cpescdo-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="logo-wordmark" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="CPESCDO ORAS" /></span></Link>
          <Link className={location.pathname === '/' ? 'active' : ''} to="/" onClick={() => setOpen(false)}>Home</Link>
          <Link className={location.pathname === '/services' ? 'active' : ''} to="/services" onClick={() => setOpen(false)}>Services</Link>
          <Link className={scheduleActive ? 'active' : ''} to="/schedule" onClick={() => setOpen(false)}>Calendar</Link>
          <div className="public-nav-account">
            {status === 'authenticated' ? <>
              <NotificationBell />
              <div className="profile-menu">
                <button className="profile-button" type="button" aria-expanded={profileOpen} onClick={() => setProfileOpen((value) => !value)}><UserRound size={16} /><span>{client?.full_name?.split(' ')[0] || 'Account'}</span><ChevronDown size={14} /></button>
                {profileOpen && <div className="profile-dropdown">
                  <Link to="/my/dashboard" onClick={() => { setProfileOpen(false); setOpen(false) }}>My dashboard</Link>
                  <Link to="/my/bookings" onClick={() => { setProfileOpen(false); setOpen(false) }}>My bookings</Link>
                  <Link to="/my/notifications" onClick={() => { setProfileOpen(false); setOpen(false) }}>Notifications</Link>
                  <button type="button" onClick={logout}><LogOut size={14} /> Logout</button>
                </div>}
              </div>
            </> : <div className="public-auth-actions">
              <Link className="nav-login-link" to="/login" onClick={() => { setOpen(false); setProfileOpen(false) }}>Login</Link>
              <Link className="nav-signup-link" to="/signup" onClick={() => { setOpen(false); setProfileOpen(false) }}>Sign up</Link>
            </div>}
          </div>
        </div>
      </nav>
    </header>
  )
}
