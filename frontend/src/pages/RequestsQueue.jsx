import { useCallback, useEffect, useState } from 'react'
import { Bell, CalendarDays, ClipboardCheck, RefreshCw, UserCog } from 'lucide-react'
import { Link, useSearchParams } from 'react-router-dom'
import { format, parseISO } from 'date-fns'
import { adminBookingService } from '../services/api.js'
import NotificationBell from '../components/NotificationBell.jsx'
import RequestDrawer from '../components/RequestDrawer.jsx'
import { useAuth } from '../hooks/useAuth.jsx'

export default function RequestsQueue() {
  const { role } = useAuth()
  const [searchParams, setSearchParams] = useSearchParams()
  const requestedStatus = searchParams.get('status')
  const [filter, setFilter] = useState(['pending', 'prebooked', 'approved', 'rejected', 'all'].includes(requestedStatus) ? requestedStatus : 'pending')
  const [requests, setRequests] = useState([])
  const [selected, setSelected] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const refresh = useCallback(async () => {
    setLoading(true)
    try { setRequests(await adminBookingService.requests(filter)); setError('') } catch (failure) { setError(failure.message) } finally { setLoading(false) }
  }, [filter])
  useEffect(() => { refresh() }, [refresh])
  useEffect(() => {
    if (loading) return
    const bookingId = searchParams.get('booking')
    if (!bookingId) return
    const target = requests.find((request) => String(request.id) === bookingId)
    if (target) {
      setSelected(target)
      const nextParams = new URLSearchParams(searchParams)
      nextParams.delete('booking')
      setSearchParams(nextParams, { replace: true })
    }
  }, [loading, requests, searchParams, setSearchParams])

  const changeFilter = (status) => {
    setFilter(status)
    const nextParams = new URLSearchParams(searchParams)
    nextParams.set('status', status)
    nextParams.delete('booking')
    setSearchParams(nextParams, { replace: true })
  }

  return <main className="admin-requests-page">
    <header className="admin-requests-header"><div><span className="section-eyebrow">CPESCDO ORAS</span><h1>Booking requests<span>.</span></h1><p>Review appointment requests and get back to clients.</p></div><div className="admin-requests-actions"><NotificationBell isAdmin /><Link to="/admin/dashboard"><CalendarDays size={16} aria-hidden="true" />Calendar</Link>{role === 'superadmin' && <Link to="/admin/accounts"><UserCog size={16} aria-hidden="true" />Accounts</Link>}<Link to="/admin/notifications"><Bell size={16} aria-hidden="true" />Notifications</Link></div></header>
    <section className="requests-card">
      <div className="requests-toolbar"><div className="request-filters">{['pending', 'prebooked', 'approved', 'rejected', 'all'].map((status) => <button className={filter === status ? 'active' : ''} type="button" key={status} onClick={() => changeFilter(status)}>{status === 'prebooked' ? 'NOC / documents' : status[0].toUpperCase() + status.slice(1)}</button>)}</div><button className="notification-refresh" type="button" onClick={refresh} aria-label="Refresh requests"><RefreshCw size={16} /></button></div>
      {error && <p className="error-banner" role="alert">{error}</p>}
      {loading ? <div className="portal-empty">Loading requests…</div> : requests.length === 0 ? <div className="portal-empty"><ClipboardCheck size={26} /><h2>No {filter === 'all' ? '' : `${filter} `}requests</h2><p>New client requests will appear here.</p></div> : <div className="request-list">{requests.map((request) => <button className="request-row" type="button" key={request.id} onClick={() => setSelected(request)}>
        <span className="request-row-main">
          <strong>{request.full_name}</strong>
          <small>{request.email}</small>
          {role === 'superadmin' && request.reviewed_at && request.reviewer_full_name && <small className="request-row-reviewer">{request.approval_status === 'approved' ? 'Approved' : 'Declined'} by {request.reviewer_full_name} (@{request.reviewer_username})</small>}
        </span>
        <span className="request-row-service">{request.service_title}<small>{request.meeting_type}</small></span>
        <span className="request-row-date">{format(parseISO(request.schedule_date), 'MMM d, yyyy')}<small>{request.start_time.slice(0, 5)} – {request.end_time.slice(0, 5)}</small></span>
        <span className={`booking-status ${request.approval_status}`}>{request.approval_status}</span>
      </button>)}</div>}
    </section>
    <RequestDrawer request={selected} showReviewer={role === 'superadmin'} onClose={() => setSelected(null)} onReviewed={refresh} />
  </main>
}
