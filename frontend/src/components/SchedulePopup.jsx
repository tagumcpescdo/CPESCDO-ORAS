import { useEffect, useState } from 'react'
import { AnimatePresence, motion } from 'framer-motion'
import { Check, ChevronDown, X } from 'lucide-react'
import PropTypes from 'prop-types'

const blank = (date) => ({ title: '', description: '', type: 'meeting', schedule_date: date, start_time: '09:00', end_time: '10:00' })

export default function SchedulePopup({ open, onClose, onSave, initialDate, schedule, saving }) {
  const [form, setForm] = useState(blank(initialDate))
  const [error, setError] = useState('')

  useEffect(() => {
    if (open) {
      setForm(schedule ? {
        ...schedule,
        start_time: schedule.start_time.slice(0, 5),
        end_time: schedule.end_time.slice(0, 5),
        status: 'booked',
      } : blank(initialDate))
      setError('')
    }

  }, [open, schedule, initialDate])

  const change = (field, value) => setForm((current) => ({ ...current, [field]: value }))
  const submit = async (event) => {
    event.preventDefault()
    if (!form.title.trim()) return setError('Give this schedule a title.')
    if (form.start_time >= form.end_time) return setError('End time needs to be after start time.')
    setError('')
    try {
      await onSave(form)
    } catch (saveError) {
      setError(saveError.message)
    }
  }

  return (
    <AnimatePresence>
      {open && <motion.div className="modal-backdrop" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onMouseDown={(event) => event.target === event.currentTarget && onClose()}>
        <motion.section className="schedule-modal" role="dialog" aria-modal="true" aria-labelledby="modal-title" initial={{ opacity: 0, y: 24, scale: 0.96 }} animate={{ opacity: 1, y: 0, scale: 1 }} exit={{ opacity: 0, y: 18, scale: 0.96 }} transition={{ type: 'spring', stiffness: 300, damping: 26 }}>
          <div className="modal-head"><div><span className="section-kicker">{schedule ? 'MAKE IT JUST RIGHT' : 'MAKE SOMETHING HAPPEN'}</span><h2 id="modal-title">{schedule ? 'Edit schedule' : 'New schedule'}<span className="heading-period">.</span></h2></div><button className="modal-close" type="button" onClick={onClose} aria-label="Close form"><X size={19} /></button></div>
          <form onSubmit={submit}>
            <label className="form-field">Title<input autoFocus maxLength="150" value={form.title} onChange={(event) => change('title', event.target.value)} placeholder="e.g. Creative catch-up" /></label>
            <div className="form-row">
              <label className="form-field">Date<input type="date" value={form.schedule_date} onChange={(event) => change('schedule_date', event.target.value)} required /></label>
              <label className="form-field">Type<span className="select-wrap"><select value={form.type} onChange={(event) => change('type', event.target.value)}><option value="important">Important</option><option value="meeting">Meeting</option><option value="event">Event</option><option value="holiday">Holiday</option><option value="other">Other</option></select><ChevronDown size={16} /></span></label>
            </div>
            <div className="form-row">
              <label className="form-field">Starts<input type="time" value={form.start_time} onChange={(event) => change('start_time', event.target.value)} required /></label>
              <label className="form-field">Ends<input type="time" value={form.end_time} onChange={(event) => change('end_time', event.target.value)} required /></label>
            </div>
            <label className="form-field">A little note <span className="optional">(optional)</span><textarea rows="3" maxLength="2000" value={form.description || ''} onChange={(event) => change('description', event.target.value)} placeholder="Any details to remember?" /></label>
            {error && <p className="form-error" role="alert">{error}</p>}
            <button className="save-button" type="submit" disabled={saving}>{saving ? 'Saving...' : <><Check size={17} /> Save schedule</>}</button>
          </form>
        </motion.section>
      </motion.div>}
    </AnimatePresence>
  )
}

SchedulePopup.propTypes = {
  open: PropTypes.bool.isRequired,
  onClose: PropTypes.func.isRequired,
  onSave: PropTypes.func.isRequired,
  initialDate: PropTypes.string.isRequired,
  schedule: PropTypes.object,
  saving: PropTypes.bool.isRequired,
}
