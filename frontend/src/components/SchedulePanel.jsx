import { format, parseISO } from 'date-fns'
import PropTypes from 'prop-types'
import { CalendarPlus, Clock3, Pencil, Plus, Trash2 } from 'lucide-react'
import { formatBookingTimestamp, formatScheduleDuration, formatScheduleTime } from '../utils/scheduleFormatters.js'
import { filterServiceCalendarSchedules, isRecruitmentServiceTitle, normalizeServiceTitle, RECRUITMENT_SERVICE_TITLES } from '../utils/serviceRules.js'

export default function SchedulePanel({ date, schedules, serviceTitle, isAdmin, hasSearch, onAdd, onEdit, onDelete, onSelectSchedule, onRequestBooking, loading }) {
  const label = format(parseISO(format(date, 'yyyy-MM-dd')), 'EEEE, MMMM d, yyyy')
  const visibleSchedules = filterServiceCalendarSchedules(schedules, serviceTitle)
  const visibleBookedSchedules = visibleSchedules.filter((schedule) => schedule.status !== 'available')
  const bookedSchedules = visibleSchedules.filter((schedule) => schedule.status !== 'available')
  const openSchedules = visibleSchedules.filter((schedule) => schedule.status === 'available')
  const clientBlockingSchedules = bookedSchedules.filter((schedule) =>
    schedule.booking_status !== 'pending' || schedule.is_owned_by_client)
  const bookedServiceTitles = [...new Set(clientBlockingSchedules
    .map((schedule) => schedule.service_title)
    .filter((title) => typeof title === 'string'))]
  const ownedServiceTitles = [...new Set(clientBlockingSchedules
    .filter((schedule) => schedule.is_owned_by_client)
    .map((schedule) => schedule.service_title)
    .filter((title) => typeof title === 'string'))]
  const bookedServiceTitleKeys = new Set(bookedServiceTitles.map(normalizeServiceTitle))
  const canRequestAnotherService = ownedServiceTitles.length > 0
    && ownedServiceTitles.every(isRecruitmentServiceTitle)
    && clientBlockingSchedules.every((schedule) => schedule.is_client_booking && isRecruitmentServiceTitle(schedule.service_title))
    && RECRUITMENT_SERVICE_TITLES.some((title) => !bookedServiceTitleKeys.has(normalizeServiceTitle(title)))
  const emptyOpen = openSchedules.length > 0
  const clientCanRequest = !isAdmin && emptyOpen
  const showSun = !isAdmin
  return (
    <aside className="schedule-panel">
      <div className="panel-heading">
        <div><span className="section-kicker">{isAdmin ? 'YOUR DAY, BEAUTIFULLY PLANNED' : 'YOUR DAY AT A GLANCE'}</span><h2>Scheduled<span className="heading-period">.</span></h2><p>{label}</p></div>
        <div className="date-bubble">{format(date, 'd')}<small>{format(date, 'MMM')}</small></div>
      </div>
      {loading ? <div className="panel-skeleton">{[1, 2, 3].map((item) => <span key={item} />)}</div> : visibleBookedSchedules.length === 0 ? (
        <div className="empty-day">
          <div className={`empty-emoji${showSun ? ' empty-sun' : ''}`} aria-hidden="true">{showSun ? '☀️' : '🌱'}</div>
          <h3>{clientCanRequest ? 'No appointments booked yet' : emptyOpen || isAdmin ? 'A little room to grow' : hasSearch ? 'No matching schedules' : 'No appointments available'}</h3>
          <p>{clientCanRequest ? 'This office day is open. Send a request to reserve it.' : emptyOpen || isAdmin ? 'This day is looking wonderfully open.' : hasSearch ? 'Try a different search to see this day’s availability.' : 'There are no available appointments for this date.'}</p>
          {isAdmin && <button className="text-add" type="button" onClick={() => onAdd(date)}><Plus size={16} /> Add a schedule</button>}
        </div>
      ) : (
        <div className="timeline">
          {visibleBookedSchedules.map((schedule, scheduleIndex) => {
            const isEvent = schedule.is_event || (isAdmin && schedule.type === 'event')
            const isPending = schedule.booking_status === 'pending'
            const bookingServiceTitle = !isAdmin && schedule.service_title
            const statusPillLabel = isEvent ? 'Event' : isPending ? 'Pending request' : 'Booked'
            const bookingStatusLabel = isPending ? 'Pending review' : schedule.booking_status
            const scheduleLabel = isAdmin
              ? schedule.title
              : isEvent
                ? 'event'
                : bookingServiceTitle
                  ? `${bookingServiceTitle} booking`
                  : 'booked office day'
            const timeLabel = isAdmin || isEvent
              ? `${formatScheduleTime(schedule.start_time)} – ${formatScheduleTime(schedule.end_time)}`
              : '8:00 AM – 5:00 PM'
            const durationLabel = isAdmin || isEvent ? formatScheduleDuration(schedule) : 'Full office day'
            return (
              <article className={`schedule-card is-booked${isEvent ? ' is-event' : ''}${isAdmin ? ' has-actions' : ''}`} key={schedule.id || `${schedule.start_time}-${schedule.end_time}-${schedule.service_title || scheduleIndex}`}>
                <span className="schedule-accent" aria-hidden="true" />
                <div className="schedule-card-content" aria-hidden="true">
                  <div className="schedule-card-top">
                    <span className="schedule-time"><Clock3 size={14} />{timeLabel}</span>
                    <span className={`status-pill ${isEvent ? 'event' : isPending ? 'pending' : 'booked'}`} title={isPending ? 'This request is awaiting approval.' : undefined}>{statusPillLabel}</span>
                  </div>
                  <h3>{isAdmin ? schedule.title : isEvent ? 'Event' : bookingServiceTitle ? `${isPending ? 'Pending request' : 'Booked'} · ${bookingServiceTitle}` : 'Booked'}</h3>
                  {!isAdmin && isPending && <p className="schedule-pending-note">This request is not confirmed or reserved until approved.</p>}
                  {isAdmin && schedule.source === 'client_booking' && <>
                    <p className="client-booking-summary">{schedule.client_name} · {schedule.meeting_type} · <span className={`booking-status ${schedule.booking_status}`}>Request: {bookingStatusLabel}</span></p>
                    <p className="client-booking-requested">Requested {formatBookingTimestamp(schedule.created_at)}</p>
                  </>}
                  {isAdmin && schedule.description && <p className="schedule-description">{schedule.description}</p>}
                  <div className="schedule-card-bottom">
                    <span>{durationLabel}</span>
                    {isAdmin && <span className="schedule-type-label">{schedule.type}</span>}
                  </div>
                </div>
                <button
                  className="schedule-card-open"
                  type="button"
                  onClick={() => onSelectSchedule(schedule)}
                  aria-label={`View ${scheduleLabel} for ${format(parseISO(schedule.schedule_date), 'MMMM d, yyyy')}, ${timeLabel}, ${durationLabel}`}
                >
                  <span className="sr-only">Open schedule details</span>
                </button>
                {isAdmin && schedule.source !== 'client_booking' && <div className="card-actions">
                  <button type="button" aria-label={`Edit ${schedule.title}`} onClick={() => onEdit(schedule)}><Pencil size={15} /></button>
                  <button type="button" aria-label={`Delete ${schedule.title}`} onClick={() => onDelete(schedule)}><Trash2 size={15} /></button>
                </div>}
              </article>
            )
          })}
        </div>
      )}
      {!isAdmin && openSchedules.length > 0 && <button className="panel-add panel-request-booking" type="button" onClick={() => onRequestBooking([])}>
        <CalendarPlus size={16} /> Request an appointment
      </button>}
      {!isAdmin && canRequestAnotherService && <button className="panel-add panel-request-booking" type="button" onClick={() => onRequestBooking(bookedServiceTitles)}>
        <CalendarPlus size={16} /> Request another service
      </button>}
      {isAdmin && bookedSchedules.length > 0 && <button className="panel-add" type="button" onClick={() => onAdd(date)}><Plus size={17} /> Add schedule</button>}
      <div className="panel-legend"><span><i className="legend-dot open-dot" /> Open</span><span><i className="legend-dot pending-dot" /> Pending</span><span><i className="legend-dot booked-dot" /> Booked</span><span><i className="legend-dot partial-dot" /> Event</span></div>
    </aside>
  )
}

SchedulePanel.propTypes = {
  date: PropTypes.instanceOf(Date).isRequired,
  schedules: PropTypes.arrayOf(PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]),
    title: PropTypes.string,
    description: PropTypes.string,
    type: PropTypes.string,
    is_event: PropTypes.bool,
    start_time: PropTypes.string.isRequired,
    end_time: PropTypes.string.isRequired,
    status: PropTypes.string.isRequired,
    source: PropTypes.string,
    booking_status: PropTypes.string,
    is_owned_by_client: PropTypes.bool,
    is_client_booking: PropTypes.bool,
    client_name: PropTypes.string,
    meeting_type: PropTypes.string,
    service_title: PropTypes.string,
    created_at: PropTypes.string,
  })).isRequired,
  serviceTitle: PropTypes.string,
  isAdmin: PropTypes.bool.isRequired,
  hasSearch: PropTypes.bool.isRequired,
  onAdd: PropTypes.func.isRequired,
  onEdit: PropTypes.func.isRequired,
  onDelete: PropTypes.func.isRequired,
  onSelectSchedule: PropTypes.func.isRequired,
  onRequestBooking: PropTypes.func.isRequired,
  loading: PropTypes.bool.isRequired,
}
