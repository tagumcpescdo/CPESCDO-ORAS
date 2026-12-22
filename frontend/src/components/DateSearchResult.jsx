import { useEffect, useMemo } from 'react'
import { AnimatePresence, motion } from 'framer-motion'
import { ArrowUpRight, CalendarDays } from 'lucide-react'
import { format, isBefore, startOfToday } from 'date-fns'
import PropTypes from 'prop-types'
import { parseDateSearch } from '../utils/dateSearch.js'

export default function DateSearchResult({ query, month, selectedKey, schedules, loading, onSelectDate, onSearch }) {
  const date = useMemo(() => parseDateSearch(query, month), [query, month])
  const dateSchedules = useMemo(
    () => date ? schedules.filter((schedule) => schedule.schedule_date === format(date, 'yyyy-MM-dd')) : [],
    [date, schedules],
  )
  const bookedCount = dateSchedules.filter((schedule) => schedule.status === 'booked').length
  const openCount = dateSchedules.filter((schedule) => schedule.status === 'available').length
  const isPast = date ? isBefore(date, startOfToday()) : false
  const visible = Boolean(date)

  const selectDate = () => {
    onSelectDate(date)
    onSearch('')
  }

  useEffect(() => {
    if (!date || format(date, 'yyyy-MM-dd') === selectedKey) return undefined
    const timer = window.setTimeout(() => onSelectDate(date), 300)
    return () => window.clearTimeout(timer)
  }, [date, onSelectDate, selectedKey])

  return (
    <AnimatePresence>
      {visible && (
        <motion.div
          className="date-search-result"
          id="date-search-result"
          role="group"
          aria-label="Date search result"
          initial={{ opacity: 0, y: -8, scale: 0.96 }}
          animate={{ opacity: 1, y: 0, scale: 1 }}
          exit={{ opacity: 0, y: -6, scale: 0.97 }}
          transition={{ type: 'spring', stiffness: 360, damping: 27 }}
        >
          <div className="date-search-result-date" aria-hidden="true">
            <span>{format(date, 'EEE')}</span>
            <strong>{format(date, 'd')}</strong>
          </div>
          <div className="date-search-result-copy">
            <span className="date-search-result-eyebrow"><CalendarDays size={13} /> DATE FOUND</span>
            <strong>{format(date, 'MMMM d, yyyy')}</strong>
            <span className="date-search-result-hint">Jump to this day on your calendar</span>
            <span className="date-search-result-status" aria-label="Availability">
              {loading ? (
                <span className="date-status checking">Checking availability</span>
              ) : dateSchedules.length > 0 ? (
                <>
                  {bookedCount > 0 && <span className="date-status booked">{bookedCount} booked</span>}
                  {openCount > 0 && <span className="date-status open">{openCount} open</span>}
                </>
              ) : (
                <span className={`date-status ${isPast ? 'past' : 'open'}`}>{isPast ? 'Past date' : 'Open day'}</span>
              )}
            </span>
          </div>
          <button className="date-search-result-action" type="button" onClick={selectDate} aria-label={`Show ${format(date, 'MMMM d, yyyy')} on calendar`}>
            <ArrowUpRight size={17} />
          </button>
        </motion.div>
      )}
    </AnimatePresence>
  )
}

DateSearchResult.propTypes = {
  query: PropTypes.string.isRequired,
  month: PropTypes.instanceOf(Date).isRequired,
  selectedKey: PropTypes.string.isRequired,
  schedules: PropTypes.arrayOf(PropTypes.object).isRequired,
  loading: PropTypes.bool.isRequired,
  onSelectDate: PropTypes.func.isRequired,
  onSearch: PropTypes.func.isRequired,
}
