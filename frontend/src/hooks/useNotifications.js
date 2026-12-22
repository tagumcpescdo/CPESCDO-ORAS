import { useCallback, useEffect, useRef, useState } from 'react'
import { notificationService as defaultNotificationService } from '../services/api.js'

export default function useNotifications(enabled = true, service = defaultNotificationService) {
  const [items, setItems] = useState([])
  const [unreadCount, setUnreadCount] = useState(0)
  const [error, setError] = useState('')
  const previousUnread = useRef(new Set())

  const refresh = useCallback(async () => {
    if (!enabled) return
    try {
      const result = await service.list()
      const next = Array.isArray(result.items) ? result.items.map((item) => ({ ...item, is_read: Boolean(Number(item.is_read)) })) : []
      const unread = next.filter((item) => !item.is_read)
      const existing = previousUnread.current
      const fresh = unread.filter((item) => !existing.has(Number(item.id)))
      previousUnread.current = new Set(unread.map((item) => Number(item.id)))
      setItems(next)
      setUnreadCount(Number(result.unread_count || 0))
      setError('')
      return fresh
    } catch (requestError) {
      setError(requestError.message)
      return []
    }
  }, [enabled, service])

  useEffect(() => {
    if (!enabled) return undefined
    refresh()
    const timer = window.setInterval(async () => {
      const fresh = await refresh()
      if (fresh?.length) window.dispatchEvent(new CustomEvent('schedpro:new-notifications', { detail: fresh }))
    }, 30_000)
    return () => window.clearInterval(timer)
  }, [enabled, refresh])

  const markRead = useCallback(async (id) => {
    try {
      await service.markRead(id)
      setItems((current) => current.map((item) => Number(item.id) === Number(id) ? { ...item, is_read: true } : item))
      setUnreadCount((count) => Math.max(0, count - 1))
      setError('')
    } catch (requestError) {
      setError(requestError.message)
      throw requestError
    }
  }, [service])

  const markAllRead = useCallback(async () => {
    try {
      await service.markAllRead()
      setItems((current) => current.map((item) => ({ ...item, is_read: true })))
      setUnreadCount(0)
      setError('')
    } catch (requestError) {
      setError(requestError.message)
      throw requestError
    }
  }, [service])

  return { items, unreadCount, error, refresh, markRead, markAllRead }
}
