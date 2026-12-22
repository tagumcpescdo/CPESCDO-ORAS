import { differenceInMinutes, format, isValid, parseISO } from 'date-fns'

export function formatScheduleTime(time) {
  const [hours, minutes] = time.split(':').map(Number)
  return format(new Date(2000, 0, 1, hours, minutes), 'h:mm a')
}

export function formatScheduleDuration(schedule) {
  const [startHour, startMinute] = schedule.start_time.split(':').map(Number)
  const [endHour, endMinute] = schedule.end_time.split(':').map(Number)
  const minutes = differenceInMinutes(
    new Date(2000, 0, 1, endHour, endMinute),
    new Date(2000, 0, 1, startHour, startMinute),
  )

  return minutes >= 60
    ? `${Math.floor(minutes / 60)}h${minutes % 60 ? ` ${minutes % 60}m` : ''}`
    : `${minutes} min`
}

export function formatBookingTimestamp(value) {
  if (typeof value !== 'string' || value.length === 0) return 'Unavailable'

  const parsed = parseISO(value.replace(' ', 'T'))
  return isValid(parsed) ? format(parsed, "MMM d, yyyy 'at' h:mm a") : 'Unavailable'
}
