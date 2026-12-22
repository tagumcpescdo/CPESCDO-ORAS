import { useEffect, useRef, useState } from 'react'
import { Bell, CheckCheck } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import PropTypes from 'prop-types'
import { createPortal } from 'react-dom'
import useNotifications from '../hooks/useNotifications.js'
import { adminNotificationService, notificationService } from '../services/api.js'

export default function NotificationBell({ isAdmin = false }) {
  const navigate = useNavigate()
  const api = isAdmin ? adminNotificationService : notificationService
  const { items, unreadCount, error, refresh, markRead, markAllRead } = useNotifications(true, api)
  const [open, setOpen] = useState(false)
  const [toast, setToast] = useState('')
  const [isMobile, setIsMobile] = useState(false)
  const [popoverTop, setPopoverTop] = useState(80)
  const rootRef = useRef(null)
  const buttonRef = useRef(null)
  const popoverRef = useRef(null)

  useEffect(() => {
    const media = window.matchMedia('(max-width: 680px)')
    const update = () => {
      setIsMobile(media.matches)
      setOpen(false)
    }
    update()
    media.addEventListener('change', update)
    return () => media.removeEventListener('change', update)
  }, [])

  useEffect(() => {
    const show = (event) => {
      const message = event.detail?.[0]?.message
      if (!message) return
      setToast(message)
      window.setTimeout(() => setToast(''), 4500)
    }
    window.addEventListener('schedpro:new-notifications', show)
    return () => window.removeEventListener('schedpro:new-notifications', show)
  }, [])

  useEffect(() => {
    if (!open) return undefined
    const close = (event) => {
      if (event.target instanceof Node && !rootRef.current?.contains(event.target) && !popoverRef.current?.contains(event.target)) setOpen(false)
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('pointerdown', close)
    document.addEventListener('keydown', close)
    return () => {
      document.removeEventListener('pointerdown', close)
      document.removeEventListener('keydown', close)
    }
  }, [open])

  const select = async (item) => {
    setOpen(false)
    if (!item.is_read) {
      try { await markRead(item.id) } catch {}
    }

    if (!isAdmin && item.booking_id) {
      navigate(`/my/bookings?booking=${encodeURIComponent(item.booking_id)}`)
      return
    }
    if (isAdmin && item.type === 'booking.prebook_submitted' && item.booking_id) {
      navigate(`/admin/requests?status=prebooked&booking=${encodeURIComponent(item.booking_id)}`)
      return
    }
    navigate(isAdmin ? '/admin/requests' : '/my/notifications')
  }

  const markAll = async () => { try { await markAllRead() } catch {} }
  const toggle = () => {
    if (!open && isMobile) {
      const buttonBounds = buttonRef.current?.getBoundingClientRect()
      if (buttonBounds) setPopoverTop(Math.max(12, Math.min(buttonBounds.bottom + 12, window.innerHeight - 160)))
    }
    setOpen((value) => !value)
    refresh()
  }
  const popover = open && <section className="notification-popover" aria-label="Recent notifications" ref={popoverRef} style={isMobile ? { '--notification-popover-top': `${popoverTop}px` } : undefined}>
    <div className="notification-popover-header"><div><h2>Notifications</h2><p>{unreadCount ? `${unreadCount} unread` : 'You’re all caught up'}</p></div><button className="notification-refresh" type="button" onClick={markAll} aria-label="Mark all notifications as read" title="Mark all as read"><CheckCheck size={16} /></button></div>
    {error && <p className="notification-error" role="alert">{error}</p>}
    {items.length === 0 ? <p className="notification-empty">No notifications yet.</p> : <ul className="notification-list">{items.slice(0, 6).map((item) => <li key={item.id}><button className="notification-item" type="button" onClick={() => select(item)}><span className={`notification-item-dot${item.is_read ? ' is-read' : ''}`} /><span className="notification-item-copy"><strong>{item.message}</strong><span>{new Date(item.created_at).toLocaleString()}</span></span>{!item.is_read && <span className="notification-new">NEW</span>}</button></li>)}</ul>}
    <button className="notification-view-all" type="button" onClick={() => { setOpen(false); navigate(isAdmin ? '/admin/notifications' : '/my/notifications') }}>View all notifications</button>
  </section>

  return <div className="notification-center" ref={rootRef}>
    <button className="notification-button" type="button" aria-label={`Notifications${unreadCount ? `, ${unreadCount} unread` : ''}`} aria-expanded={open} onClick={toggle} ref={buttonRef}>
      <Bell size={20} />{unreadCount > 0 && <span className="notification-count">{unreadCount > 9 ? '9+' : unreadCount}</span>}
    </button>
    {toast && <div className="notification-toast" role="status">{toast}</div>}
    {isMobile ? popover && createPortal(popover, document.body) : popover}
  </div>
}

NotificationBell.propTypes = { isAdmin: PropTypes.bool }
