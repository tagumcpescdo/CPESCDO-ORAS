import { useEffect, useRef } from 'react'
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion'
import { ArrowRight, CalendarDays, Clock3, X } from 'lucide-react'
import { format, parseISO } from 'date-fns'
import PropTypes from 'prop-types'
import { formatBookingTimestamp, formatScheduleDuration, formatScheduleTime } from '../utils/scheduleFormatters.js'
import ClientBookingFiles from './ClientBookingFiles.jsx'

export default function ScheduleDetailsPopup({ schedule, isAdmin, onClose, onProceedReview, onDeclineReview }) {
  const closeButtonRef = useRef(null)
  const dialogRef = useRef(null)
  const reduceMotion = useReducedMotion()

  useEffect(() => {
    if (!schedule) return undefined

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        if (document.querySelector('.client-file-lightbox')) return
        onClose()
        return
      }

      if (event.key !== 'Tab') return
      if (document.querySelector('.client-file-lightbox')) return
      const buttons = dialogRef.current?.querySelectorAll('button:not([disabled])')
      if (!buttons?.length) return

      const firstButton = buttons[0]
      const lastButton = buttons[buttons.length - 1]
      if (event.shiftKey && document.activeElement === firstButton) {
        event.preventDefault()
        lastButton.focus()
      } else if (!event.shiftKey && document.activeElement === lastButton) {
        event.preventDefault()
        firstButton.focus()
      }
    }

    window.addEventListener('keydown', handleKeyDown)
    return () => {
      window.removeEventListener('keydown', handleKeyDown)
      document.body.style.overflow = previousOverflow
    }
  }, [schedule, onClose])

  const open = schedule?.status === 'available'
  const isEvent = schedule?.is_event === true || (isAdmin && schedule?.type === 'event')
  const isPending = schedule?.booking_status === 'pending'
  const serviceTitle = !isAdmin && schedule?.service_title
  const ownBookingStatus = isPending ? 'Pending' : 'Booked'
  const statusLabel = open ? 'Open' : isEvent ? 'Event' : isPending ? 'Pending request' : serviceTitle ? ownBookingStatus : 'Booked'
  const dateLabel = schedule
    ? format(parseISO(schedule.schedule_date), 'EEEE, MMMM d, yyyy')
    : ''
  const timeLabel = schedule && (isAdmin || isEvent)
    ? `${formatScheduleTime(schedule.start_time)} – ${formatScheduleTime(schedule.end_time)}`
    : '8:00 AM – 5:00 PM'
  const durationLabel = schedule && (isAdmin || isEvent) ? formatScheduleDuration(schedule) : 'Full office day'

  return (
    <AnimatePresence>
      {schedule && (
        <motion.div
          className="modal-backdrop details-backdrop"
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          onMouseDown={(event) => event.target === event.currentTarget && onClose()}
        >
          <motion.section
            ref={dialogRef}
            className={`schedule-details-modal${isAdmin && schedule.source === 'client_booking' ? ' has-client-files' : ''}`}
            role="dialog"
            aria-modal="true"
            aria-labelledby="schedule-details-title"
            initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 22, scale: 0.96 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 16, scale: 0.97 }}
            transition={reduceMotion ? { duration: 0.01 } : { type: 'spring', stiffness: 300, damping: 27 }}
          >
            <div className="details-modal-head">
              <span className={`details-modal-status ${open ? 'open' : isEvent ? 'event' : isPending ? 'pending' : 'booked'}`}>
                <i />{statusLabel}
              </span>
              <button
                ref={closeButtonRef}
                className="modal-close"
                type="button"
                onClick={onClose}
                aria-label="Close schedule details"
                autoFocus
              >
                <X size={19} />
              </button>
            </div>
            <span className="section-kicker">{isAdmin ? 'SCHEDULE DETAILS' : 'AVAILABILITY DETAILS'}</span>
            <h2 className="details-modal-title" id="schedule-details-title">
              {isAdmin ? schedule.title : open ? 'Open office day' : isEvent ? 'Event' : serviceTitle ? `${isPending ? 'Pending request' : ownBookingStatus} · ${serviceTitle}` : 'Booked'}
            </h2>
            <p className="details-modal-date"><CalendarDays size={15} />{dateLabel}</p>
            {!isAdmin && isPending && <p className="details-pending-note">This request is not confirmed or reserved until approved.</p>}

            <div className="details-time-card">
              <span className="details-time-icon"><Clock3 size={20} /></span>
              <div className="details-time-copy">
                <span className="details-field-label">{isAdmin ? 'TIME' : 'OFFICE HOURS'}</span>
                <strong>{timeLabel}</strong>
                <small>{durationLabel}</small>
              </div>
            </div>

            {isAdmin && (
              <>
                <div className="details-admin-grid">
                  <div><span className="details-field-label">TYPE</span><strong>{schedule.type}</strong></div>
                  <div><span className="details-field-label">{schedule.source === 'client_booking' ? 'REQUEST STATUS' : 'STATUS'}</span><strong className={`details-admin-status ${schedule.booking_status || (open ? 'open' : 'booked')}`}>{schedule.booking_status === 'pending' ? 'Pending review' : schedule.booking_status || statusLabel}</strong></div>
                </div>
                {schedule.source === 'client_booking' && <div className="details-admin-grid"><div><span className="details-field-label">CLIENT</span><strong>{schedule.client_name}</strong></div><div><span className="details-field-label">MEETING TYPE</span><strong>{schedule.meeting_type}</strong></div><div><span className="details-field-label">REQUEST SUBMITTED</span><strong>{formatBookingTimestamp(schedule.created_at)}</strong></div>{schedule.client_email && <div><span className="details-field-label">EMAIL</span><strong>{schedule.client_email}</strong></div>}</div>}
                {schedule.description && (
                  <div className="details-note">
                    <span className="details-field-label">NOTES</span>
                    <p>{schedule.description}</p>
                  </div>
                )}
                {schedule.source === 'client_booking' && <ClientBookingFiles bookingId={Math.abs(schedule.id)} />}
                {schedule.source === 'client_booking' && schedule.booking_status === 'pending' && <div className="details-review-actions">
                  <button className="details-review-decline" type="button" onClick={() => onDeclineReview(schedule)}><X size={16} />Decline</button>
                  <button className="details-review-proceed" type="button" onClick={() => onProceedReview(schedule)}>Proceed<ArrowRight size={16} /></button>
                </div>}
              </>
            )}
          </motion.section>
        </motion.div>
      )}
    </AnimatePresence>
  )
}

ScheduleDetailsPopup.propTypes = {
  schedule: PropTypes.shape({
    title: PropTypes.string,
    description: PropTypes.string,
    type: PropTypes.string,
    schedule_date: PropTypes.string.isRequired,
    start_time: PropTypes.string.isRequired,
    end_time: PropTypes.string.isRequired,
    status: PropTypes.string.isRequired,
    is_event: PropTypes.bool,
    source: PropTypes.string,
    booking_status: PropTypes.string,
    client_name: PropTypes.string,
    client_email: PropTypes.string,
    meeting_type: PropTypes.string,
    service_title: PropTypes.string,
    id: PropTypes.number,
    created_at: PropTypes.string,
  }),
  isAdmin: PropTypes.bool.isRequired,
  onClose: PropTypes.func.isRequired,
  onProceedReview: PropTypes.func,
  onDeclineReview: PropTypes.func,
}
