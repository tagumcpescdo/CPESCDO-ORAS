import { useEffect, useRef, useState } from 'react'
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion'
import { CalendarDays, Clock3, LoaderCircle, Trash2, X } from 'lucide-react'
import { format, parseISO } from 'date-fns'
import PropTypes from 'prop-types'
import { formatScheduleTime } from '../utils/scheduleFormatters.js'

export default function DeleteConfirmationPopup({ schedule, onCancel, onConfirm }) {
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const cancelButtonRef = useRef(null)
  const dialogRef = useRef(null)
  const reduceMotion = useReducedMotion()

  useEffect(() => {
    if (!schedule) return undefined

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    const handleKeyDown = (event) => {
      if (event.key === 'Escape' && !submitting) {
        onCancel()
        return
      }

      if (event.key !== 'Tab') return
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
    if (!submitting) cancelButtonRef.current?.focus()
    return () => {
      window.removeEventListener('keydown', handleKeyDown)
      document.body.style.overflow = previousOverflow
    }
  }, [schedule, onCancel, submitting])

  useEffect(() => {
    if (schedule) {
      setSubmitting(false)
      setError('')
    }
  }, [schedule])

  const confirmDelete = async () => {
    if (!schedule || submitting) return

    setSubmitting(true)
    setError('')
    try {
      await onConfirm(schedule)
    } catch (deleteError) {
      setError(deleteError instanceof Error ? deleteError.message : 'Could not delete this schedule. Please try again.')
      setSubmitting(false)
    }
  }

  const dateLabel = schedule
    ? format(parseISO(schedule.schedule_date), 'EEEE, MMMM d, yyyy')
    : ''

  return (
    <AnimatePresence>
      {schedule && (
        <motion.div
          className="modal-backdrop delete-backdrop"
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          onMouseDown={(event) => event.target === event.currentTarget && !submitting && onCancel()}
        >
          <motion.section
            ref={dialogRef}
            className="delete-confirm-modal"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="delete-confirm-title"
            aria-describedby="delete-confirm-description"
            initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 22, scale: 0.96 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 16, scale: 0.97 }}
            transition={reduceMotion ? { duration: 0.01 } : { type: 'spring', stiffness: 300, damping: 27 }}
          >
            <div className="delete-modal-header">
              <span className="delete-warning-icon"><Trash2 size={22} /></span>
              <button className="modal-close" type="button" onClick={onCancel} disabled={submitting} aria-label="Close delete confirmation"><X size={19} /></button>
            </div>
            <span className="section-kicker delete-kicker">PLEASE CONFIRM</span>
            <h2 className="delete-modal-title" id="delete-confirm-title">Delete this schedule?</h2>
            <p className="delete-modal-description" id="delete-confirm-description">This will permanently remove it from your calendar.</p>

            <div className="delete-schedule-preview">
              <strong>{schedule.title}</strong>
              <span><CalendarDays size={14} />{dateLabel}</span>
              <span><Clock3 size={14} />{formatScheduleTime(schedule.start_time)} – {formatScheduleTime(schedule.end_time)}</span>
            </div>

            {error && <p className="delete-error" role="alert">{error}</p>}
            <div className="delete-modal-actions">
              <button ref={cancelButtonRef} className="delete-cancel-button" type="button" onClick={onCancel} disabled={submitting}>Keep schedule</button>
              <button className="delete-confirm-button" type="button" onClick={confirmDelete} disabled={submitting}>
                {submitting ? <><LoaderCircle className="delete-spinner" size={16} /> Deleting...</> : <><Trash2 size={16} /> Delete schedule</>}
              </button>
            </div>
          </motion.section>
        </motion.div>
      )}
    </AnimatePresence>
  )
}

DeleteConfirmationPopup.propTypes = {
  schedule: PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]),
    title: PropTypes.string.isRequired,
    schedule_date: PropTypes.string.isRequired,
    start_time: PropTypes.string.isRequired,
    end_time: PropTypes.string.isRequired,
  }),
  onCancel: PropTypes.func.isRequired,
  onConfirm: PropTypes.func.isRequired,
}
