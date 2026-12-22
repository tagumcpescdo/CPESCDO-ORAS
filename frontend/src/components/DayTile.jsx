import { motion } from 'framer-motion'
import PropTypes from 'prop-types'
import { isSameDay, isToday } from 'date-fns'
import { Check } from 'lucide-react'

export default function DayTile({ date, currentMonth, selectedDate, bookingDateSelected, bookingDateSelectionMode, schedules, pendingCount, onSelect, onToggleBookingDate, onAdd, isAdmin, index }) {
  const today = isToday(date)
  const selected = isSameDay(date, selectedDate)
  const outside = date.getMonth() !== currentMonth.getMonth()
  const bookedSchedules = schedules.filter((schedule) => schedule.status !== 'available')
  const openSchedules = schedules.filter((schedule) => schedule.status === 'available')
  const eventCount = bookedSchedules.filter((schedule) => schedule.is_event || (isAdmin && schedule.type === 'event')).length
  const pendingSchedules = bookedSchedules.filter((schedule) => schedule.booking_status === 'pending')
  const bookedCount = bookedSchedules.length - eventCount - pendingSchedules.length
  const hasOpen = openSchedules.length > 0
  const visibleBooked = bookedSchedules.slice(0, hasOpen ? 1 : 2)
  const extra = Math.max(0, bookedSchedules.length - visibleBooked.length)
  const slotDescription = [
    bookedCount > 0 ? `${bookedCount} booked` : '',
    !isAdmin && pendingSchedules.length > 0 ? `${pendingSchedules.length} pending request${pendingSchedules.length === 1 ? '' : 's'}` : '',
    eventCount > 0 ? `${eventCount} event${eventCount === 1 ? '' : 's'}` : '',
    hasOpen ? 'open for appointments' : '',
  ].filter(Boolean).join(', ')
  const selectionLabel = bookingDateSelectionMode
    ? bookingDateSelected ? ', selected for booking; click to remove' : hasOpen ? ', click to select for booking' : ''
    : ''
  return (
    <motion.button
      type="button"
      className={`day-tile${today ? ' is-today' : ''}${selected ? ' is-selected' : ''}${bookingDateSelected ? ' is-booking-date-selected' : ''}${outside ? ' outside-month' : ''}`}
      onClick={() => bookingDateSelectionMode && (hasOpen || bookingDateSelected) ? onToggleBookingDate(date) : onSelect(date)}
      onDoubleClick={() => isAdmin && onAdd(date)}
      aria-pressed={bookingDateSelectionMode ? bookingDateSelected : undefined}
      aria-label={`${date.toLocaleDateString(undefined, { dateStyle: 'full' })}, ${slotDescription || 'no schedules'}${isAdmin && pendingCount ? `, ${pendingCount} pending request${pendingCount === 1 ? '' : 's'}` : ''}${selectionLabel}${isAdmin ? ', double-click to add' : ''}`}
      initial={{ opacity: 0, y: 8 }}
      animate={{ opacity: outside ? 0.43 : 1, y: 0 }}
      transition={{ delay: Math.min(index * 0.008, 0.12), type: 'spring', stiffness: 260, damping: 22 }}
      whileHover={{ scale: 1.035, y: -2 }}
      whileTap={{ scale: 0.97 }}
    >
      <span className="tile-date">{date.getDate()}{today && <i aria-hidden="true" />}</span>
      {bookingDateSelectionMode && bookingDateSelected && <span className="booking-date-selected-badge" aria-hidden="true"><Check size={12} /></span>}
      {isAdmin && pendingCount > 0 && <span className="pending-count-badge" aria-hidden="true">{pendingCount}</span>}
      <span className="day-chips">
        {visibleBooked.map((schedule, chipIndex) => {
          const label = isAdmin
            ? schedule.title
            : schedule.is_event
              ? 'Event'
              : schedule.service_title
                ? `${schedule.booking_status === 'pending' ? 'Pending request' : 'Booked'} · ${schedule.service_title}`
                : 'Booked'
          return (
              <span className={`day-chip ${schedule.status}${schedule.booking_status === 'pending' ? ' pending' : ''}${schedule.is_event || (isAdmin && schedule.type === 'event') ? ' type-event' : ''}`} key={`${schedule.id || schedule.start_time}-${chipIndex}`} title={label}>
                <i /><span className="day-chip-label">{label}</span>
            </span>
          )
        })}
        {hasOpen && <span className="day-chip available"><i /><span className="day-chip-label">Open</span></span>}
        {extra > 0 && <span className="more-chip">+{extra} more</span>}
      </span>
      {isAdmin && <span className="tile-add" onClick={(event) => { event.stopPropagation(); onAdd(date) }} aria-label="Add schedule">+</span>}
    </motion.button>
  )
}

DayTile.propTypes = {
  date: PropTypes.instanceOf(Date).isRequired,
  currentMonth: PropTypes.instanceOf(Date).isRequired,
  selectedDate: PropTypes.instanceOf(Date).isRequired,
  bookingDateSelected: PropTypes.bool,
  bookingDateSelectionMode: PropTypes.bool,
  schedules: PropTypes.arrayOf(PropTypes.object).isRequired,
  pendingCount: PropTypes.number,
  onSelect: PropTypes.func.isRequired,
  onToggleBookingDate: PropTypes.func.isRequired,
  onAdd: PropTypes.func.isRequired,
  isAdmin: PropTypes.bool.isRequired,
  index: PropTypes.number.isRequired,
}
