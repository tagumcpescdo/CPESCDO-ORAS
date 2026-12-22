import { addDays, eachDayOfInterval, endOfMonth, endOfWeek, format, isWeekend, parseISO, startOfMonth, startOfWeek } from 'date-fns'
import PropTypes from 'prop-types'
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react'
import DayTile from './DayTile.jsx'

export default function CalendarGrid({
  month,
  schedules,
  selectedDate,
  onSelectDate,
  isAdmin,
  onAdd,
  onChangeMonth,
  loading,
  pendingCounts,
  dateSelectionMode,
  selectedBookingDateKeys,
  onToggleBookingDate,
  onStartDateSelection,
  onCancelDateSelection,
  onClearSelectedDates,
  onContinueDateSelection,
}) {
  const gridStart = startOfWeek(startOfMonth(month), { weekStartsOn: 0 })
  const gridEnd = endOfWeek(endOfMonth(month), { weekStartsOn: 0 })
  const days = eachDayOfInterval({ start: gridStart, end: gridEnd })
  const monthSchedules = schedules.filter((item) =>
    item.schedule_date.startsWith(format(month, 'yyyy-MM')) && !isWeekend(parseISO(item.schedule_date))
  )
  const pendingCount = monthSchedules.filter((item) => item.booking_status === 'pending').length
  const bookedCount = monthSchedules.filter((item) => item.status === 'booked' && item.booking_status !== 'pending').length
  const openCount = new Set(monthSchedules.filter((item) => item.status === 'available').map((item) => item.schedule_date)).size
  const setMonthValue = (value) => {
    if (!value) return
    const [year, selectedMonth] = value.split('-').map(Number)
    onChangeMonth(new Date(year, selectedMonth, 1))
  }

  return (
    <section className="calendar-card" aria-label="Monthly calendar">
      <div className="calendar-card-header">
        <div>
          <span className="section-kicker">YOUR MONTH AT A GLANCE</span>
          <div className="month-controls">
            <button className="month-arrow" type="button" onClick={() => onChangeMonth(addDays(startOfMonth(month), -1))} aria-label="Previous month"><ChevronLeft size={19} /></button>
            <label className="month-select-label">
              <span className="sr-only">Choose month</span>
              <input className="month-select" type="month" value={format(month, 'yyyy-MM')} onChange={(event) => setMonthValue(event.target.value)} />
            </label>
            <button className="month-arrow" type="button" onClick={() => onChangeMonth(addDays(endOfMonth(month), 1))} aria-label="Next month"><ChevronRight size={19} /></button>
          </div>
        </div>
        <div className="month-summary">
          {pendingCount > 0 && <span><i className="legend-dot pending-dot" />{pendingCount} pending</span>}
          <span><i className="legend-dot booked-dot" />{bookedCount} booked</span>
          <span><i className="legend-dot open-dot" />{openCount} open</span>
          {isAdmin && <button className="add-button" onClick={() => onAdd(selectedDate)} type="button"><Plus size={17} /> Add</button>}
          {!isAdmin && <button
            className={`multi-date-toggle${dateSelectionMode ? ' is-active' : ''}`}
            onClick={dateSelectionMode ? onCancelDateSelection : onStartDateSelection}
            type="button"
          >{dateSelectionMode ? 'Cancel selection' : 'Select multiple dates'}</button>}
        </div>
      </div>
      <div className="weekday-row" aria-hidden="true">{['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'].map((day) => <span key={day}>{day}</span>)}</div>
      {loading ? (
        <div className="calendar-skeleton" aria-label="Loading calendar">{Array.from({ length: 35 }, (_, i) => <span key={i} />)}</div>
      ) : (
        <div className="calendar-grid">
          {days.map((date, index) => (
            <DayTile
              key={date.toISOString()}
              date={date}
              currentMonth={month}
              selectedDate={selectedDate}
              bookingDateSelected={selectedBookingDateKeys.includes(format(date, 'yyyy-MM-dd'))}
              bookingDateSelectionMode={dateSelectionMode}
              schedules={isWeekend(date) ? [] : schedules.filter((item) => item.schedule_date === format(date, 'yyyy-MM-dd'))}
              pendingCount={isWeekend(date) ? 0 : pendingCounts[format(date, 'yyyy-MM-dd')] || 0}
              onSelect={onSelectDate}
              onToggleBookingDate={onToggleBookingDate}
              onAdd={onAdd}
              isAdmin={isAdmin}
              index={index}
            />
          ))}
        </div>
      )}
      <div className="calendar-footnote">
        <span><i className="today-mark" /> Today</span>
        <span><i className="selected-mark" /> Selected day</span>
        <span>{isAdmin
          ? 'Double-click a date to add a schedule'
          : dateSelectionMode
            ? 'Choose any open days for separate booking requests'
            : 'Select multiple dates to request more than one appointment'}</span>
      </div>
      {!isAdmin && dateSelectionMode && <div className="multi-date-selection">
        <div className="multi-date-selection-copy">
          <strong>{selectedBookingDateKeys.length} {selectedBookingDateKeys.length === 1 ? 'date' : 'dates'} selected</strong>
          <p>Each date creates a separate request using the same service and details.</p>
        </div>
        {selectedBookingDateKeys.length > 0 && <div className="multi-date-selected-list" aria-label="Selected appointment dates">
          {selectedBookingDateKeys.map((dateKey) => <span className="multi-date-selected-chip" key={dateKey}>{format(parseISO(dateKey), 'EEE, MMM d')}</span>)}
        </div>}
        <div className="multi-date-selection-actions">
          <button className="multi-date-clear" type="button" onClick={onClearSelectedDates} disabled={selectedBookingDateKeys.length === 0}>Clear</button>
          <button className="save-button" type="button" onClick={onContinueDateSelection} disabled={selectedBookingDateKeys.length === 0}>Continue</button>
        </div>
      </div>}
    </section>
  )
}

CalendarGrid.propTypes = {
  month: PropTypes.instanceOf(Date).isRequired,
  schedules: PropTypes.arrayOf(PropTypes.object).isRequired,
  selectedDate: PropTypes.instanceOf(Date).isRequired,
  onSelectDate: PropTypes.func.isRequired,
  isAdmin: PropTypes.bool.isRequired,
  onAdd: PropTypes.func.isRequired,
  onChangeMonth: PropTypes.func.isRequired,
  loading: PropTypes.bool.isRequired,
  pendingCounts: PropTypes.objectOf(PropTypes.number),
  dateSelectionMode: PropTypes.bool.isRequired,
  selectedBookingDateKeys: PropTypes.arrayOf(PropTypes.string).isRequired,
  onToggleBookingDate: PropTypes.func.isRequired,
  onStartDateSelection: PropTypes.func.isRequired,
  onCancelDateSelection: PropTypes.func.isRequired,
  onClearSelectedDates: PropTypes.func.isRequired,
  onContinueDateSelection: PropTypes.func.isRequired,
}
