import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { CalendarDays, ClipboardList, FileText, UserCog } from 'lucide-react'
import PropTypes from 'prop-types'
import { adminNotificationService, notificationService } from '../services/api.js'
import { useClientAuth } from '../hooks/useClientAuth.jsx'
import Navbar from '../components/Navbar.jsx'
import Footer from '../components/Footer.jsx'
import useNotifications from '../hooks/useNotifications.js'
import NotificationBell from '../components/NotificationBell.jsx'
import { useAuth } from '../hooks/useAuth.jsx'

export default function NotificationsPage({ isAdmin = false }) {
  const navigate = useNavigate()
  const { role } = useAuth()
  const { status, checkSession } = useClientAuth()
  const service = isAdmin ? adminNotificationService : notificationService
  const { items, error, markRead, markAllRead } = useNotifications(isAdmin || status === 'authenticated', service)
  const safeMarkRead = async (id) => { try { await markRead(id) } catch {} }
  const safeMarkAll = async () => { try { await markAllRead() } catch {} }
  const openNotification = async (item) => {
    if (!item.is_read) await safeMarkRead(item.id)
    if (!isAdmin && item.booking_id) {
      navigate(`/my/bookings?booking=${encodeURIComponent(item.booking_id)}`)
    }
  }
  useEffect(() => { if (!isAdmin && status === 'unknown') checkSession() }, [isAdmin, status, checkSession])

  return <div className="client-portal-page">{!isAdmin && <Navbar />}{isAdmin && <header className="admin-requests-header notifications-page-header"><div><span className="section-eyebrow">CPESCDO ORAS</span></div><div className="admin-requests-actions"><NotificationBell isAdmin /><Link to="/admin/requests"><ClipboardList size={16} aria-hidden="true" />Requests</Link>{role === 'superadmin' && <Link to="/admin/accounts"><UserCog size={16} aria-hidden="true" />Accounts</Link>}<Link to="/admin/dashboard"><CalendarDays size={16} aria-hidden="true" />Calendar</Link></div></header>}<main className={`client-portal-content${isAdmin ? ' admin-notifications-page' : ''}`}><div className="section-intro"><span className="section-eyebrow">STAY IN THE LOOP</span><h1>Notifications<span>.</span></h1><p>Updates about your CPESCDO activity.</p></div>
    {error && <p className="error-banner" role="alert">{error}</p>}
    <div className="notification-full-actions"><button type="button" onClick={safeMarkAll}>Mark all as read</button><Link to={isAdmin ? '/admin/dashboard' : '/my/dashboard'}>Back to dashboard</Link></div>
    {items.length ? <ul className="notification-full-list">{items.map((item) => <li key={item.id} className={item.is_read ? 'is-read' : ''}>
      <button type="button" onClick={() => openNotification(item)}><span className="notification-item-dot" /><span><strong>{item.message}</strong><small>{new Date(item.created_at).toLocaleString()}</small></span><span className="booking-status">{item.is_read ? 'Read' : 'New'}</span></button>
      {!isAdmin && item.booking_id && <Link className="notification-receipt-link" to={`/my/bookings?booking=${encodeURIComponent(item.booking_id)}`} onClick={() => !item.is_read && safeMarkRead(item.id)}><FileText size={14} />{Number(item.has_receipt) === 1 ? 'View receipt' : 'View booking'}</Link>}
    </li>)}</ul> : <div className="portal-empty">No notifications yet.</div>}
  </main>{!isAdmin && <Footer />}</div>
}

NotificationsPage.propTypes = { isAdmin: PropTypes.bool }
