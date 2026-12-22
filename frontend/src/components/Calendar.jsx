import { format, parseISO } from 'date-fns'
import { useEffect, useState } from 'react'
import { Link, useLocation, useSearchParams } from 'react-router-dom'
import { createPortal } from 'react-dom'
import PropTypes from 'prop-types'
import { AlertCircle, ArrowRight, LogIn, UserRoundPlus } from 'lucide-react'
import { api } from '../services/api.js'
import { filterServiceCalendarSchedules, getServiceCalendarLabel } from '../utils/serviceRules.js'
import useCalendar from '../hooks/useCalendar.js'
import CalendarGrid from './CalendarGrid.jsx'
import DeleteConfirmationPopup from './DeleteConfirmationPopup.jsx'
import FloatingBubbles from './FloatingBubbles.jsx'
import Header from './Header.jsx'
import ScheduleDetailsPopup from './ScheduleDetailsPopup.jsx'
import SchedulePanel from './SchedulePanel.jsx'
import SchedulePopup from './SchedulePopup.jsx'
import SideRail from './SideRail.jsx'
import SuggestionMarquee from './SuggestionMarquee.jsx'
import Toast from './Toast.jsx'
import BookingPopup from './BookingPopup.jsx'
import { useClientAuth } from '../hooks/useClientAuth.jsx'
import { useAuth } from '../hooks/useAuth.jsx'
import RequestDrawer from './RequestDrawer.jsx'

export default function Calendar({ isAdmin }) {
  const location = useLocation()
  const [searchParams] = useSearchParams()
  const initialServiceId = searchParams.get('serviceId') || ''
  const initialCareerActivity = searchParams.get('careerActivity') || ''
  const initialRecruitmentType = searchParams.get('recruitmentType') || ''
  const calendar = useCalendar(isAdmin, initialServiceId)
  const clientAuth = useClientAuth()
  const { role } = useAuth()
  const [serviceScopeTitle, setServiceScopeTitle] = useState('')
  const [serviceScopeError, setServiceScopeError] = useState('')
  const returnToSchedule = { pathname: location.pathname, search: location.search, hash: location.hash }
  const [detailsSchedule, setDetailsSchedule] = useState(null)
  const [reviewRequest, setReviewRequest] = useState(null)
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [bookingDates, setBookingDates] = useState([])
  const [bookingExcludedServiceTitles, setBookingExcludedServiceTitles] = useState([])
  const [isSelectingBookingDates, setIsSelectingBookingDates] = useState(false)
  const [selectedBookingDateKeys, setSelectedBookingDateKeys] = useState([])
  const [loginPrompt, setLoginPrompt] = useState(false)

  useEffect(() => {
    if (isAdmin || !initialServiceId) {
      setServiceScopeTitle('')
      setServiceScopeError('')
      return undefined
    }

    let active = true
    setServiceScopeTitle('')
    setServiceScopeError('')
    api.services()
      .then((services) => {
        if (!active) return
        const selectedService = services.find((service) => String(service.id) === initialServiceId)
        if (!selectedService) {
          setServiceScopeError('That service is unavailable. You can still view the general calendar.')
          return
        }
        setServiceScopeTitle(selectedService.title)
      })
      .catch((requestError) => {
        if (active) setServiceScopeError(`The selected service could not be loaded: ${requestError.message}`)
      })
    return () => { active = false }
  }, [initialServiceId, isAdmin])

  useEffect(() => {
    if (!loginPrompt) return undefined

    const scrollY = window.scrollY
    const currentPath = location.pathname
    const body = document.body
    const root = document.documentElement
    const previousStyles = {
      position: body.style.position,
      top: body.style.top,
      left: body.style.left,
      right: body.style.right,
      width: body.style.width,
      bodyOverflowY: body.style.overflowY,
      rootOverflowY: root.style.overflowY,
    }

    body.style.position = 'fixed'
    body.style.top = `-${scrollY}px`
    body.style.left = '0'
    body.style.right = '0'
    body.style.width = '100%'
    body.style.overflowY = 'hidden'
    root.style.overflowY = 'hidden'

    return () => {
      body.style.position = previousStyles.position
      body.style.top = previousStyles.top
      body.style.left = previousStyles.left
      body.style.right = previousStyles.right
      body.style.width = previousStyles.width
      body.style.overflowY = previousStyles.bodyOverflowY
      root.style.overflowY = previousStyles.rootOverflowY
      if (window.location.pathname === currentPath) window.scrollTo(0, scrollY)
    }
  }, [loginPrompt, location.pathname])

  const selectSchedule = (schedule) => setDetailsSchedule(schedule)

  const requestBooking = async (excludedServiceTitles = []) => {
    setIsSelectingBookingDates(false)
    setSelectedBookingDateKeys([])
    const authenticated = clientAuth.status === 'authenticated' || await clientAuth.checkSession()
    if (authenticated) {
      setBookingExcludedServiceTitles(excludedServiceTitles)
      setBookingDates([calendar.selectedDate])
    } else {
      setLoginPrompt(true)
    }
  }

  const toggleBookingDate = (date) => {
    const dateKey = format(date, 'yyyy-MM-dd')
    setSelectedBookingDateKeys((current) => current.includes(dateKey)
      ? current.filter((key) => key !== dateKey)
      : [...current, dateKey].sort())
    calendar.selectDate(date)
  }

  const continueBookingDateSelection = async () => {
    if (selectedBookingDateKeys.length === 0) return
    const authenticated = clientAuth.status === 'authenticated' || await clientAuth.checkSession()
    if (!authenticated) {
      setLoginPrompt(true)
      return
    }
    const dates = selectedBookingDateKeys.map(parseISO)
    calendar.selectDate(dates[0])
    setBookingExcludedServiceTitles([])
    setBookingDates(dates)
  }

  const closeBooking = () => {
    setBookingDates([])
    setBookingExcludedServiceTitles([])
    setIsSelectingBookingDates(false)
    setSelectedBookingDateKeys([])
  }

  const changeBookingDates = () => {
    if (bookingDates.length === 0) return
    const dates = bookingDates
    setBookingDates([])
    setBookingExcludedServiceTitles([])
    setIsSelectingBookingDates(true)
    setSelectedBookingDateKeys(dates.map((date) => format(date, 'yyyy-MM-dd')))
    calendar.selectDate(dates[0])
  }

  const bookingSubmitted = async ({ sent = 1, failed = 0, total = 1 } = {}) => {
    await Promise.all([calendar.refreshMonth(), calendar.refreshDay(), calendar.refreshSuggestions()])
    calendar.setToast({
      message: failed > 0
        ? `${sent} of ${total} booking requests were sent. Please review the remaining dates.`
        : sent === 1
          ? 'Your booking request was sent to CPESCDO.'
          : `${sent} booking requests were sent to CPESCDO.`,
      kind: failed > 0 ? 'error' : 'success',
    })
  }

  const confirmDelete = async (schedule) => {
    await calendar.deleteSchedule(schedule)
    setDeleteTarget(null)
  }

  const openReview = (schedule, initialAction) => {
    setDetailsSchedule(null)
    setReviewRequest({
      id: Math.abs(schedule.id),
      full_name: schedule.client_name,
      initialAction,
    })
  }

  const bookingReviewed = async (action, result) => {
    await Promise.all([calendar.refreshMonth(), calendar.refreshDay()])
    const status = action === 'prebook' ? 'post-NOC documents requested' : action === 'approve' ? 'approved' : 'declined'
    calendar.setToast({
      message: result?.email_sent === false
        ? `Booking ${status}, but the client email could not be sent.`
        : `Booking ${status} and emailed to the client.`,
      kind: result?.email_sent === false ? 'error' : 'success',
    })
  }

  return (
    <div className={`app-shell ${isAdmin ? 'admin-shell' : 'client-shell'}`}>
      <FloatingBubbles />
      <SideRail isAdmin={isAdmin} dark={calendar.dark} onToggleTheme={calendar.toggleTheme} />
      <main className="workspace">
        <Header
          isAdmin={isAdmin}
          search={calendar.search}
          month={calendar.month}
          selectedKey={calendar.selectedKey}
          monthSchedules={calendar.monthSchedules}
          loadingMonth={calendar.loadingMonth}
          onSearch={calendar.setSearch}
          onLogout={isAdmin ? calendar.logout : undefined}
          onSelectDate={calendar.selectDate}
        />
        {!isAdmin && <section className="calendar-scope-banner" aria-live="polite">
          <div>
            <span className="section-kicker">{serviceScopeTitle ? 'SERVICE CALENDAR' : 'GENERAL CALENDAR'}</span>
            <h2>{serviceScopeTitle ? getServiceCalendarLabel(serviceScopeTitle) : 'All services'}</h2>
            <p>{serviceScopeError || (serviceScopeTitle
              ? 'Showing bookings and availability for this service only. Local and Special Recruitment Activities share one calendar.'
              : 'View availability across all services. Booking services are labeled; client details remain private.')}</p>
          </div>
          {serviceScopeTitle && <Link to="/schedule">View general calendar <ArrowRight size={15} /></Link>}
        </section>}
        {!isAdmin && <SuggestionMarquee suggestions={calendar.suggestions} onSelect={calendar.selectDate} />}
        {calendar.error && (
          <div className="error-banner" role="alert">
            <AlertCircle size={18} />
            <span>{calendar.error}</span>
            <button type="button" onClick={() => { calendar.refreshMonth(); calendar.refreshDay() }}>Try again</button>
          </div>
        )}
        <div className="dashboard-grid">
          <CalendarGrid
            month={calendar.month}
            schedules={filterServiceCalendarSchedules(calendar.schedules, serviceScopeTitle)}
            selectedDate={calendar.selectedDate}
            onSelectDate={calendar.selectDate}
            isAdmin={isAdmin}
            onAdd={calendar.openNew}
            onChangeMonth={calendar.setMonth}
            loading={calendar.loadingMonth}
            pendingCounts={calendar.pendingCounts}
            dateSelectionMode={isSelectingBookingDates}
            selectedBookingDateKeys={selectedBookingDateKeys}
            onToggleBookingDate={toggleBookingDate}
            onStartDateSelection={() => {
              setSelectedBookingDateKeys([])
              setIsSelectingBookingDates(true)
            }}
            onCancelDateSelection={() => {
              setSelectedBookingDateKeys([])
              setIsSelectingBookingDates(false)
            }}
            onClearSelectedDates={() => setSelectedBookingDateKeys([])}
            onContinueDateSelection={continueBookingDateSelection}
          />
          <SchedulePanel
            date={calendar.selectedDate}
            schedules={calendar.daySchedules}
            serviceTitle={serviceScopeTitle}
            isAdmin={isAdmin}
            hasSearch={calendar.hasSearchFilter}
            onAdd={calendar.openNew}
            onEdit={(schedule) => calendar.setPopup({ open: true, schedule })}
            onDelete={setDeleteTarget}
            onSelectSchedule={selectSchedule}
            onRequestBooking={requestBooking}
            loading={calendar.loadingDay}
          />
        </div>
      </main>
      <BookingPopup
        dates={bookingDates}
        initialServiceId={initialServiceId}
        initialCareerActivity={initialCareerActivity}
        initialRecruitmentType={initialRecruitmentType}
        excludedServiceTitles={bookingExcludedServiceTitles}
        schedules={calendar.daySchedules.filter((schedule) => schedule.status === 'available')}
        onClose={closeBooking}
        onChangeDates={changeBookingDates}
        onSubmitted={bookingSubmitted}
      />
      <SchedulePopup
        open={calendar.popup.open}
        onClose={() => calendar.setPopup({ open: false, schedule: null })}
        onSave={calendar.saveSchedule}
        initialDate={calendar.popup.date ? format(calendar.popup.date, 'yyyy-MM-dd') : calendar.selectedKey}
        schedule={calendar.popup.schedule}
        saving={calendar.saving}
      />
      <ScheduleDetailsPopup
        schedule={detailsSchedule}
        isAdmin={isAdmin}
        onClose={() => setDetailsSchedule(null)}
        onProceedReview={(schedule) => openReview(schedule, 'approved')}
        onDeclineReview={(schedule) => openReview(schedule, 'rejected')}
      />
      {isAdmin && <RequestDrawer
        request={reviewRequest}
        initialAction={reviewRequest?.initialAction}
        presentation="card"
        showReviewer={role === 'superadmin'}
        onClose={() => setReviewRequest(null)}
        onReviewed={bookingReviewed}
      />}
      {loginPrompt && createPortal(<div className="modal-backdrop" role="presentation" onMouseDown={(event) => event.target === event.currentTarget && setLoginPrompt(false)}><section className="schedule-modal guest-booking-prompt" role="dialog" aria-modal="true" aria-labelledby="guest-booking-title">
        <button className="modal-close guest-prompt-close" type="button" onClick={() => setLoginPrompt(false)} aria-label="Close"><span aria-hidden="true">×</span></button><span className="section-kicker">ONE QUICK STEP</span><h2 id="guest-booking-title">Log in to request<span className="heading-period">.</span></h2><p>Create an account or log in to request an appointment. Your booking details stay private.</p><div className="guest-prompt-actions"><Link className="guest-prompt-login" to="/login" state={{ from: returnToSchedule }} onClick={() => setLoginPrompt(false)}><LogIn size={17} /> Log in <ArrowRight size={16} /></Link><Link className="guest-signup-link" to="/signup" state={{ from: returnToSchedule }} onClick={() => setLoginPrompt(false)}><UserRoundPlus size={17} /> Create account</Link></div>
      </section></div>, document.body)}
      <DeleteConfirmationPopup
        schedule={deleteTarget}
        onCancel={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
      />
      <Toast toast={calendar.toast} onClose={() => calendar.setToast(null)} />
    </div>
  )
}

Calendar.propTypes = { isAdmin: PropTypes.bool.isRequired }
