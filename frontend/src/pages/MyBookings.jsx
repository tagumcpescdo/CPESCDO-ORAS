import { useCallback, useEffect, useRef, useState } from 'react'
import { CalendarDays, Clock3, FileText, PencilLine, Upload } from 'lucide-react'
import { format, parseISO } from 'date-fns'
import { Link, useSearchParams } from 'react-router-dom'
import { bookingService, fileDownloadUrl } from '../services/api.js'
import Navbar from '../components/Navbar.jsx'
import Footer from '../components/Footer.jsx'
import BookingReceipts from '../components/BookingReceipts.jsx'
import BookingDetailsEditModal from '../components/BookingDetailsEditModal.jsx'
import PrebookSubmissionModal from '../components/PrebookSubmissionModal.jsx'
import { formatScheduleTime } from '../utils/scheduleFormatters.js'
import { serviceHasPostNocDocuments, serviceRequiresPrebooking } from '../utils/serviceDivisions.js'

export default function MyBookings() {
  const [bookings, setBookings] = useState([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const [loading, setLoading] = useState(true)
  const [busyId, setBusyId] = useState(null)
  const [editingBooking, setEditingBooking] = useState(null)
  const [prebookingBooking, setPrebookingBooking] = useState(null)
  const [highlightedBooking, setHighlightedBooking] = useState('')
  const bookingRefs = useRef({})
  const [searchParams] = useSearchParams()
  const requestedBooking = searchParams.get('booking')

  const refresh = useCallback(async () => {
    setLoading(true)
    try { setBookings(await bookingService.mine()); setError('') } catch (failure) { setError(failure.message) } finally { setLoading(false) }
  }, [])
  useEffect(() => { refresh() }, [refresh])

  useEffect(() => {
    if (loading || !requestedBooking) return undefined
    const target = bookings.find((booking) => String(booking.id) === requestedBooking)
    if (!target) return undefined

    setHighlightedBooking(requestedBooking)
    const frame = window.requestAnimationFrame(() => {
      const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
      bookingRefs.current[requestedBooking]?.scrollIntoView({ behavior, block: 'center' })
    })
    const timeout = window.setTimeout(() => setHighlightedBooking(''), 3500)
    return () => {
      window.cancelAnimationFrame(frame)
      window.clearTimeout(timeout)
    }
  }, [bookings, loading, requestedBooking])

  const cancel = async (booking) => {
    if (!window.confirm('Cancel this booking request?')) return
    setBusyId(booking.id)
    setSuccess('')
    try { await bookingService.cancel(booking.id); await refresh() } catch (failure) { setError(failure.message) } finally { setBusyId(null) }
  }

  const detailsUpdated = async () => {
    setEditingBooking(null)
    setSuccess('Your updated details were sent to the office for review.')
    await refresh()
  }

  const prebookingSubmitted = async () => {
    setPrebookingBooking(null)
    setSuccess('Your requirements and payment receipt were sent to the office for review.')
    await refresh()
  }

  return <div className="client-portal-page"><Navbar /><main className="client-portal-content"><div className="section-intro"><span className="section-eyebrow">YOUR APPOINTMENTS</span><h1>My bookings<span>.</span></h1><p>Keep track of your requests and appointment details.</p></div>
    {error && <p className="error-banner" role="alert">{error}</p>}
    {success && <p className="success-banner" role="status">{success}</p>}
    {loading ? <div className="portal-empty">Loading your bookings…</div> : bookings.length === 0 ? <div className="portal-empty"><span>🌱</span><h2>No bookings yet</h2><p>Choose an open office day and send your first request.</p><Link className="hero-cta" to="/schedule">View schedule</Link></div> : <div className={`booking-list${bookings.length === 1 ? ' single-booking' : ''}`}>{bookings.map((booking) => {
      const requiresPrebooking = serviceRequiresPrebooking(booking.service_title)
      const isPostNocRecruitment = serviceHasPostNocDocuments(booking.service_title)
      const isLegacyPrebookedRequest = booking.approval_status === 'prebooked' && !requiresPrebooking
      const visibleReceipts = requiresPrebooking ? booking.receipts : booking.receipts?.filter((receipt) => receipt.receipt_type !== 'payment')
      return <article id={`booking-${booking.id}`} ref={(node) => { if (node) bookingRefs.current[String(booking.id)] = node; else delete bookingRefs.current[String(booking.id)] }} className={`client-booking-card${highlightedBooking === String(booking.id) ? ' is-receipt-target' : ''}`} key={booking.id}>
      <header><div><span className="booking-card-service">{booking.service_title}</span><span className={`booking-status ${isLegacyPrebookedRequest ? 'pending' : booking.approval_status}${booking.approval_status === 'pending' && booking.admin_remark ? ' needs-details' : ''}`}>{booking.approval_status === 'pending' && booking.admin_remark ? 'Details needed' : isLegacyPrebookedRequest ? 'Pending' : booking.approval_status === 'prebooked' ? isPostNocRecruitment ? booking.prebook_submitted_at ? 'Documents submitted' : 'NOC issued · documents needed' : booking.prebook_submitted_at ? 'Submitted for review' : 'Pre-booked' : booking.approval_status}</span></div><p>{booking.meeting_type}</p></header>
      <div className="booking-card-time"><span><CalendarDays size={16} />{format(parseISO(booking.schedule_date), 'EEEE, MMMM d, yyyy')}</span><span><Clock3 size={16} />{formatScheduleTime(booking.start_time)} – {formatScheduleTime(booking.end_time)}</span></div>
      {booking.company_name && <p className="booking-card-company"><strong>Company / organization:</strong> {booking.company_name}</p>}
      <p className="booking-card-purpose">{booking.purpose}</p>
      {booking.approval_status === 'pending' && booking.admin_remark
        ? <div className="booking-details-requested"><strong>More details needed</strong><p>{booking.admin_remark}</p><small>Update your notes or add requested documents, then send them back to the office.</small></div>
        : booking.admin_remark && <p className="booking-admin-remark"><strong>Office remark:</strong> {booking.admin_remark}</p>}
      {booking.approval_status === 'prebooked' && requiresPrebooking && <div className="booking-prebook-details">
        <strong>{booking.prebook_submitted_at ? 'Submitted for review' : isPostNocRecruitment ? 'NOC issued separately · complete these steps' : 'Complete these steps to continue'}</strong>
        {booking.prebook_submitted_at
          ? <p>Your service documents and payment receipt are with the office. Your appointment is not booked until it is approved.</p>
          : <><ul>{(booking.prebook_requirements || []).map((requirement) => <li key={requirement}>{requirement}</li>)}</ul><p><b>{isPostNocRecruitment ? 'Accounting receipt:' : 'Payment:'}</b> {booking.prebook_payment_instructions}</p></>}
      </div>}
      {booking.files?.length > 0 && <div className="booking-file-links">{booking.files.map((file) => <a key={file.id} href={fileDownloadUrl(file.id)} download={file.original_name}><FileText size={14} />{file.original_name}</a>)}</div>}
      {visibleReceipts?.length > 0 && <BookingReceipts receipts={visibleReceipts} />}
      {booking.approval_status === 'pending' && <div className="booking-card-actions">
        {booking.admin_remark && <button className="booking-update-details-button" type="button" aria-label="Edit requested details" disabled={busyId === booking.id} onClick={() => setEditingBooking(booking)}><PencilLine size={13} />Edit details</button>}
        <button className="booking-cancel-button" type="button" disabled={busyId === booking.id} onClick={() => cancel(booking)}>{busyId === booking.id ? 'Cancelling…' : 'Cancel request'}</button>
      </div>}
      {booking.approval_status === 'prebooked' && requiresPrebooking && <div className="booking-card-actions">
        {!booking.prebook_submitted_at && <button className="booking-update-details-button" type="button" disabled={busyId === booking.id} onClick={() => setPrebookingBooking(booking)}><Upload size={13} />Submit requirements</button>}
        <button className="booking-cancel-button" type="button" disabled={busyId === booking.id} onClick={() => cancel(booking)}>{busyId === booking.id ? 'Cancelling…' : 'Cancel request'}</button>
      </div>}
      {isLegacyPrebookedRequest && <div className="booking-card-actions">
        <button className="booking-cancel-button" type="button" disabled={busyId === booking.id} onClick={() => cancel(booking)}>{busyId === booking.id ? 'Cancelling…' : 'Cancel request'}</button>
      </div>}
    </article>})}</div>}
    {editingBooking && <BookingDetailsEditModal booking={editingBooking} onClose={() => setEditingBooking(null)} onUpdated={detailsUpdated} />}
    {prebookingBooking && <PrebookSubmissionModal booking={prebookingBooking} onClose={() => setPrebookingBooking(null)} onSubmitted={prebookingSubmitted} />}
  </main><Footer /></div>
}
