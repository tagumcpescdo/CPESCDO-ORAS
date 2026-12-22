import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { Bell, CalendarDays, ClipboardList, Clock3, Mail, Phone, RefreshCw, Search, UserCog, UsersRound, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { format, parseISO } from 'date-fns'
import NotificationBell from '../components/NotificationBell.jsx'
import { adminUserService } from '../services/api.js'
import { formatBookingTimestamp, formatScheduleTime } from '../utils/scheduleFormatters.js'
import { useAuth } from '../hooks/useAuth.jsx'

function initials(name) {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase()
}

export default function AdminUsersPage() {
  const { role } = useAuth()
  const [users, setUsers] = useState([])
  const [search, setSearch] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [selectedUser, setSelectedUser] = useState(null)
  const closeButtonRef = useRef(null)
  const detailsDialogRef = useRef(null)

  const refresh = useCallback(async () => {
    setLoading(true)
    try {
      setUsers(await adminUserService.list())
      setError('')
    } catch (failure) {
      setError(failure.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { refresh() }, [refresh])

  useEffect(() => {
    if (!selectedUser) return undefined

    const previousOverflow = document.body.style.overflow
    const handleDialogKeydown = (event) => {
      if (event.key === 'Escape') {
        setSelectedUser(null)
        return
      }

      if (event.key !== 'Tab') return
      const focusable = detailsDialogRef.current?.querySelectorAll('a[href], button:not(:disabled)')
      if (!focusable?.length) return
      const first = focusable[0]
      const last = focusable[focusable.length - 1]

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }

    document.body.style.overflow = 'hidden'
    document.addEventListener('keydown', handleDialogKeydown)
    closeButtonRef.current?.focus()

    return () => {
      document.body.style.overflow = previousOverflow
      document.removeEventListener('keydown', handleDialogKeydown)
    }
  }, [selectedUser])

  const filteredUsers = useMemo(() => {
    const query = search.trim().toLowerCase()
    if (!query) return users
    return users.filter((user) =>
      `${user.full_name} ${user.email} ${user.phone} ${user.bookings.map((booking) => booking.service_title).join(' ')}`
        .toLowerCase()
        .includes(query))
  }, [users, search])

  return (
    <main className="admin-requests-page admin-users-page">
      <header className="admin-requests-header">
        <div>
          <span className="section-eyebrow">CPESCDO ORAS</span>
          <h1>Users<span>.</span></h1>
          <p>View client profiles and their appointment history.</p>
        </div>
        <div className="admin-requests-actions">
          <NotificationBell isAdmin />
          <Link to="/admin/dashboard"><CalendarDays size={16} aria-hidden="true" />Calendar</Link>
          <Link to="/admin/requests"><ClipboardList size={16} aria-hidden="true" />Requests</Link>
          {role === 'superadmin' && <Link to="/admin/accounts"><UserCog size={16} aria-hidden="true" />Accounts</Link>}
          <Link to="/admin/notifications"><Bell size={16} aria-hidden="true" />Notifications</Link>
        </div>
      </header>

      <section className="requests-card admin-users-card" aria-label="Client accounts">
        <div className="admin-users-toolbar">
          <label className="admin-users-search">
            <Search size={17} aria-hidden="true" />
            <input
              type="search"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              placeholder="Search name, email, phone, or service"
              aria-label="Search users"
            />
          </label>
          <span className="admin-users-total">{filteredUsers.length} {filteredUsers.length === 1 ? 'user' : 'users'}</span>
          <button className="notification-refresh" type="button" onClick={refresh} aria-label="Refresh users">
            <RefreshCw size={16} />
          </button>
        </div>

        {error && <p className="error-banner" role="alert">{error}</p>}
        {loading ? (
          <div className="portal-empty" role="status">Loading users…</div>
        ) : filteredUsers.length === 0 ? (
          <div className="portal-empty">
            <UsersRound size={27} />
            <h2>{search ? 'No matching users' : 'No users yet'}</h2>
            <p>{search ? 'Try another name, email, phone number, or service.' : 'Registered client accounts will appear here.'}</p>
          </div>
        ) : (
          <div className="admin-user-list">
            {filteredUsers.map((user) => (
              <article className="admin-user-card" key={user.id}>
                <button className="admin-user-summary" type="button" onClick={() => setSelectedUser(user)} aria-haspopup="dialog" aria-label={`View ${user.full_name}'s profile and activity`}>
                  <span className="admin-user-avatar" aria-hidden="true">{initials(user.full_name)}</span>
                  <span className="admin-user-identity">
                    <strong>{user.full_name}</strong>
                    <small>{user.email} · {user.phone}</small>
                  </span>
                  <span className="admin-user-booking-count">{user.bookings.length} {user.bookings.length === 1 ? 'booking' : 'bookings'}</span>
                  <span className="admin-user-view-label">View details</span>
                </button>
              </article>
            ))}
          </div>
        )}
      </section>
      {createPortal(
        <AnimatePresence>
          {selectedUser && <motion.div
            className="request-review-card-backdrop admin-user-details-backdrop"
            role="presentation"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            onMouseDown={(event) => event.target === event.currentTarget && setSelectedUser(null)}
          >
            <motion.section
              ref={detailsDialogRef}
              className="admin-user-details-modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="admin-user-details-title"
              initial={{ opacity: 0, y: 20, scale: .98 }}
              animate={{ opacity: 1, y: 0, scale: 1 }}
              exit={{ opacity: 0, y: 12, scale: .98 }}
              transition={{ type: 'spring', stiffness: 300, damping: 28 }}
            >
              <header className="admin-user-details-header">
                <div className="admin-user-details-heading">
                  <span className="admin-user-avatar" aria-hidden="true">{initials(selectedUser.full_name)}</span>
                  <div>
                    <span className="section-kicker">CLIENT PROFILE</span>
                    <h2 id="admin-user-details-title">{selectedUser.full_name}</h2>
                    <p>Account created {formatBookingTimestamp(selectedUser.created_at)}</p>
                  </div>
                </div>
                <button ref={closeButtonRef} className="modal-close" type="button" onClick={() => setSelectedUser(null)} aria-label="Close client details"><X size={19} /></button>
              </header>

              <div className="admin-user-contact">
                <a href={`mailto:${selectedUser.email}`}><Mail size={15} /><span><small>Email</small><strong>{selectedUser.email}</strong></span></a>
                <a href={`tel:${selectedUser.phone}`}><Phone size={15} /><span><small>Phone</small><strong>{selectedUser.phone || 'Not provided'}</strong></span></a>
              </div>

              <div className="admin-user-activity-heading">
                <div><span className="section-kicker">ACCOUNT HISTORY</span><h3>Activity history</h3></div>
                <span className="admin-user-booking-count">{selectedUser.bookings.length} {selectedUser.bookings.length === 1 ? 'booking' : 'bookings'}</span>
              </div>

              <div className="admin-user-activity-list">
                <article className="admin-user-activity-item account-created">
                  <span className="admin-user-activity-marker" aria-hidden="true" />
                  <div className="admin-user-activity-content">
                    <div className="admin-user-activity-title"><strong>Account created</strong><time>{formatBookingTimestamp(selectedUser.created_at)}</time></div>
                    <p>Client account registered with CPESCDO ORAS.</p>
                  </div>
                </article>
                {selectedUser.bookings.length === 0 ? (
                  <p className="admin-user-no-bookings">No appointment activity yet.</p>
                ) : selectedUser.bookings.map((booking) => (
                  <article className="admin-user-activity-item" key={booking.id}>
                    <span className={`admin-user-activity-marker ${booking.approval_status}`} aria-hidden="true" />
                    <div className="admin-user-activity-content">
                      <div className="admin-user-activity-title">
                        <strong>Appointment request · {booking.service_title}</strong>
                        <span className={`booking-status ${booking.approval_status}`}>{booking.approval_status}</span>
                      </div>
                      <p>Requested {formatBookingTimestamp(booking.requested_at)} · Booking #{booking.id} · {booking.meeting_type}</p>
                      <div className="admin-user-booking-details">
                        <span><CalendarDays size={14} /><b>Appointment</b>{format(parseISO(booking.schedule_date), 'MMM d, yyyy')}</span>
                        <span><Clock3 size={14} /><b>Time</b>{formatScheduleTime(booking.start_time)} – {formatScheduleTime(booking.end_time)}</span>
                        {booking.company_name && <span><b>Company</b>{booking.company_name}</span>}
                        {booking.reviewed_at && <span><Clock3 size={14} /><b>{booking.approval_status === 'approved' ? 'Approved' : 'Reviewed'}</b>{formatBookingTimestamp(booking.reviewed_at)}</span>}
                      </div>
                      {booking.purpose && <p className="admin-user-purpose">{booking.purpose}</p>}
                    </div>
                  </article>
                ))}
              </div>
            </motion.section>
          </motion.div>}
        </AnimatePresence>,
        document.body,
      )}
    </main>
  )
}
