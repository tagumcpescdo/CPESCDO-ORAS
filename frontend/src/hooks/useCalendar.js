import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { format, parseISO } from 'date-fns'
import { api } from '../services/api.js'
import { parseDateSearch } from '../utils/dateSearch.js'
import { useAuth } from './useAuth.jsx'

export default function useCalendar(isAdmin, serviceId = '') {
  const auth = useAuth()
  const [month, setMonth] = useState(() => new Date(new Date().getFullYear(), new Date().getMonth(), 1))
  const [selectedDate, setSelectedDate] = useState(() => new Date())
  const [schedules, setSchedules] = useState([])
  const [daySchedules, setDaySchedules] = useState([])
  const [suggestions, setSuggestions] = useState([])
  const [pendingCounts, setPendingCounts] = useState({})
  const [loadingMonth, setLoadingMonth] = useState(true)
  const [loadingDay, setLoadingDay] = useState(true)
  const [error, setError] = useState('')
  const [search, setSearch] = useState('')
  const [popup, setPopup] = useState({ open: false, schedule: null })
  const [saving, setSaving] = useState(false)
  const [toast, setToast] = useState(null)
  const [dark, setDark] = useState(() => localStorage.getItem('schedpro-theme') === 'dark')
  const suggestionsRequest = useRef(0)
  const monthKey = format(month, 'yyyy-MM')
  const selectedKey = format(selectedDate, 'yyyy-MM-dd')
  const searchDate = useMemo(() => parseDateSearch(search, month), [search, month])

  const refreshMonth = useCallback(async () => {
    setLoadingMonth(true)
    setError('')
    try {
      setSchedules(await api.list(format(month, 'yyyy-MM'), isAdmin, serviceId))
    } catch (requestError) {
      setError(requestError.message)
      setSchedules([])
    } finally {
      setLoadingMonth(false)
    }
  }, [month, isAdmin, serviceId])

  const refreshDay = useCallback(async () => {
    setLoadingDay(true)
    try {
      setDaySchedules(await api.day(format(selectedDate, 'yyyy-MM-dd'), isAdmin, serviceId))
    } catch (requestError) {
      setError(requestError.message)
      setDaySchedules([])
    } finally {
      setLoadingDay(false)
    }
  }, [selectedDate, isAdmin, serviceId])

  const refreshSuggestions = useCallback(async () => {
    if (isAdmin) return
    const requestId = ++suggestionsRequest.current
    try {
      const rows = await api.suggestions(monthKey, serviceId)
      if (requestId !== suggestionsRequest.current) return
      setSuggestions(rows.filter((item) => item.schedule_date.startsWith(`${monthKey}-`)))
    } catch (requestError) {
      if (requestId !== suggestionsRequest.current) return
      setError(requestError.message)
    }
  }, [isAdmin, monthKey, serviceId])

  useEffect(() => { refreshMonth() }, [refreshMonth])
  useEffect(() => { refreshDay() }, [refreshDay])
  useEffect(() => { refreshSuggestions() }, [refreshSuggestions])
  useEffect(() => {
    if (!isAdmin) {
      setPendingCounts({})
      return
    }
    let active = true
    api.pendingCounts(format(month, 'yyyy-MM'))
      .then((rows) => {
        if (!active) return
        setPendingCounts(Object.fromEntries(rows.map((row) => [row.schedule_date, Number(row.pending_count)])))
      })
      .catch((requestError) => { if (active) setError(`Pending request counts could not be loaded: ${requestError.message}`) })
    return () => { active = false }
  }, [isAdmin, month])
  useEffect(() => {
    if (!toast) return undefined
    const timer = window.setTimeout(() => setToast(null), 3600)
    return () => window.clearTimeout(timer)
  }, [toast])
  useEffect(() => {
    document.documentElement.dataset.theme = dark ? 'dark' : 'light'
    localStorage.setItem('schedpro-theme', dark ? 'dark' : 'light')
  }, [dark])

  const visibleSchedules = useMemo(() => {
    const query = search.trim().toLowerCase()
    if (!query || searchDate) return schedules
    return schedules.filter((item) => {
      const searchable = isAdmin
        ? `${item.title} ${item.description || ''} ${item.schedule_date} ${item.start_time} ${item.end_time} ${item.status} ${item.type}`
        : `${item.schedule_date} ${item.start_time} ${item.end_time} ${item.status}`
      return searchable.toLowerCase().includes(query)
    })
  }, [schedules, search, searchDate, isAdmin])

  const visibleDaySchedules = useMemo(() => {
    const query = search.trim().toLowerCase()
    if (!query || searchDate) return daySchedules
    return daySchedules.filter((item) => {
      const searchable = isAdmin
        ? `${item.title} ${item.description || ''} ${item.schedule_date} ${item.start_time} ${item.end_time} ${item.status} ${item.type}`
        : `${item.schedule_date} ${item.start_time} ${item.end_time} ${item.status}`
      return searchable.toLowerCase().includes(query)
    })
  }, [daySchedules, search, searchDate, isAdmin])

  const selectDate = useCallback((value) => {
    const date = value instanceof Date ? value : parseISO(value)
    setSelectedDate(date)
    setMonth((current) => current.getFullYear() === date.getFullYear() && current.getMonth() === date.getMonth()
      ? current
      : new Date(date.getFullYear(), date.getMonth(), 1))
  }, [])

  const showToast = (message, kind = 'success') => setToast({ message, kind })

  const saveSchedule = async (form) => {
    setSaving(true)
    try {
      const targetDate = parseISO(form.schedule_date)
      const saved = popup.schedule
        ? await api.update({ ...form, id: popup.schedule.id })
        : await api.create(form)
      setPopup({ open: false, schedule: null })
      setSelectedDate(targetDate)
      setMonth(new Date(targetDate.getFullYear(), targetDate.getMonth(), 1))
      const [monthRows, dayRows] = await Promise.all([
        api.list(format(targetDate, 'yyyy-MM'), isAdmin, serviceId),
        api.day(form.schedule_date, isAdmin, serviceId),
      ])
      setSchedules(monthRows)
      setDaySchedules(dayRows)
      showToast(popup.schedule ? 'Schedule updated — looking good!' : 'Schedule added to your calendar!')
      return saved
    } catch (requestError) {
      showToast(requestError.message, 'error')
      throw requestError
    } finally {
      setSaving(false)
    }
  }

  const deleteSchedule = async (schedule) => {
    await api.remove(schedule.id)
    await Promise.all([refreshMonth(), refreshDay()])
    showToast('Schedule deleted.')
  }

  const logout = async () => {
    try {
      await auth.logout()
    } catch (requestError) {
      showToast(requestError.message, 'error')
    }
  }

  const openNew = (date = selectedDate) => setPopup({ open: true, schedule: null, date })

  return {
    month,
    setMonth,
    selectedDate,
    selectedKey,
    schedules: visibleSchedules,
    monthSchedules: schedules,
    daySchedules: visibleDaySchedules,
    suggestions,
    pendingCounts,
    loadingMonth,
    loadingDay,
    error,
    search,
    hasSearchFilter: Boolean(search.trim() && !searchDate),
    setSearch,
    popup,
    setPopup,
    saving,
    toast,
    setToast,
    dark,
    toggleTheme: () => setDark((value) => !value),
    selectDate,
    saveSchedule,
    deleteSchedule,
    logout,
    openNew,
    refreshMonth,
    refreshDay,
    refreshSuggestions,
  }
}
