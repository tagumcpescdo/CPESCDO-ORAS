import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Bell, RefreshCw } from 'lucide-react'
import { format, isToday, isTomorrow, parseISO } from 'date-fns'
import PropTypes from 'prop-types'
import { api } from '../services/api.js'
import { formatScheduleTime } from '../utils/scheduleFormatters.js'

const STORAGE_KEY = 'schedpro-read-notifications-v1'

function notificationKey(notification) {
  return notification.notification_key || `${notification.schedule_date}|${notification.start_time}|${notification.end_time}`
}

function readStoredKeys() {
  try {
    const stored = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '[]')
    return Array.isArray(stored) ? stored.filter((key) => typeof key === 'string') : []
  } catch {
    return []
  }
}

function formatNotificationDate(dateValue) {
  const date = parseISO(dateValue)
  if (isToday(date)) return `Today · ${format(date, 'EEEE, MMMM d')}`
  if (isTomorrow(date)) return `Tomorrow · ${format(date, 'EEEE, MMMM d')}`
  return format(date, 'EEEE, MMMM d, yyyy')
}

export default function NotificationsPopover({ onSelectDate }) {
  const containerRef = useRef(null)
  const [notifications, setNotifications] = useState([])
  const [readKeys, setReadKeys] = useState(readStoredKeys)
  const [isOpen, setIsOpen] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const readKeySet = useMemo(() => new Set(readKeys), [readKeys])
  const unreadCount = notifications.reduce(
    (count, notification) => count + (readKeySet.has(notificationKey(notification)) ? 0 : 1),
    0,
  )

  const refresh = useCallback(async (background = false) => {
    if (!background) setLoading(true)
    try {
      const recentBookings = await api.notifications()
      setNotifications(recentBookings.filter((notification) => notification.status === 'booked'))
      setError('')
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to load notifications.')
    } finally {
      if (!background) setLoading(false)
    }
  }, [])

  useEffect(() => {
    refresh()
    const timer = window.setInterval(() => refresh(true), 60_000)
    return () => window.clearInterval(timer)
  }, [refresh])

  const markAsRead = useCallback((items) => {
    const nextKeys = [...new Set([...readKeys, ...items.map(notificationKey)])].slice(-100)
    if (nextKeys.length === readKeys.length && nextKeys.every((key, index) => key === readKeys[index])) return
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(nextKeys))
      setReadKeys(nextKeys)
    } catch {
      setError('Notifications loaded, but read status could not be saved in this browser.')
    }
  }, [readKeys])

  useEffect(() => {
    if (isOpen) markAsRead(notifications)
  }, [isOpen, markAsRead, notifications])

  useEffect(() => {
    if (!isOpen) return undefined
    const closeOnOutsideClick = (event) => {
      if (event.target instanceof Node && !containerRef.current?.contains(event.target)) setIsOpen(false)
    }
    const closeOnEscape = (event) => {
      if (event.key === 'Escape') setIsOpen(false)
    }
    document.addEventListener('pointerdown', closeOnOutsideClick)
    document.addEventListener('keydown', closeOnEscape)
    return () => {
      document.removeEventListener('pointerdown', closeOnOutsideClick)
      document.removeEventListener('keydown', closeOnEscape)
    }
  }, [isOpen])

  const selectNotification = (notification) => {
    onSelectDate(notification.schedule_date)
    setIsOpen(false)
  }

  return (
    <div className="notification-center" ref={containerRef}>
      <button
        className="notification-button"
        type="button"
        aria-label={`Notifications${unreadCount ? `, ${unreadCount} unread` : ''}`}
        aria-expanded={isOpen}
        aria-controls="notification-popover"
        onClick={() => setIsOpen((open) => !open)}
      >
        <Bell size={20} />
        {unreadCount > 0 && <span className="notification-count">{unreadCount > 9 ? '9+' : unreadCount}</span>}
      </button>
      {isOpen && (
        <section className="notification-popover" id="notification-popover" aria-label="Recent booking notifications">
          <div className="notification-popover-header">
            <div>
              <h2>Recent bookings</h2>
              <p>New and updated times from the past 7 days</p>
            </div>
            <button className="notification-refresh" type="button" onClick={() => refresh()} aria-label="Refresh notifications" title="Refresh">
              <RefreshCw size={16} />
            </button>
          </div>
          {error && <p className="notification-error" role="alert">{error}</p>}
          {loading && notifications.length === 0 ? (
            <p className="notification-empty">Checking for recent bookings…</p>
          ) : notifications.length === 0 ? (
            <p className="notification-empty">{error ? 'Try refreshing to check again.' : 'No recent bookings yet.'}</p>
          ) : (
            <ul className="notification-list">
              {notifications.map((notification) => {
                const key = notificationKey(notification)
                const isUnread = !readKeySet.has(key)
                return (
                  <li key={key}>
                    <button className="notification-item" type="button" onClick={() => selectNotification(notification)}>
                      <span className="notification-item-dot" aria-hidden="true" />
                      <span className="notification-item-copy">
                        <strong>Booked · {formatNotificationDate(notification.schedule_date)}</strong>
                        <span>{formatScheduleTime(notification.start_time)} – {formatScheduleTime(notification.end_time)}</span>
                      </span>
                      {isUnread && <span className="notification-new">NEW</span>}
                    </button>
                  </li>
                )
              })}
            </ul>
          )}
        </section>
      )}
    </div>
  )
}

NotificationsPopover.propTypes = {
  onSelectDate: PropTypes.func.isRequired,
}
