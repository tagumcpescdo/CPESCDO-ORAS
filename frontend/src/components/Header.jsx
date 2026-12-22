import { ClipboardList, LogOut, Search, Sparkles, UserCog } from 'lucide-react'
import PropTypes from 'prop-types'
import LiveClock from './LiveClock.jsx'
import DateSearchResult from './DateSearchResult.jsx'
import NotificationBell from './NotificationBell.jsx'
import { Link } from 'react-router-dom'
import { useAuth } from '../hooks/useAuth.jsx'

export default function Header({ isAdmin, search, month, selectedKey, monthSchedules, loadingMonth, onSearch, onLogout, onSelectDate }) {
  const { role } = useAuth()
  const hour = new Date().getHours()
  const greeting = hour < 12 ? 'Maayong buntag!' : hour < 18 ? 'Maayong hapon!' : 'Maayong gabii!'
  return (
    <header className={`top-header${isAdmin ? '' : ' has-live-clock'}`}>
      <div className="welcome">
        <div className="eyebrow"><Sparkles size={14} /> CPESCDO ORAS</div>
        <h1>{greeting}</h1>
        <p>{isAdmin ? 'A fresh look at everything on your calendar.' : "Here's what's open today."}</p>
      </div>
      {!isAdmin && <div className="header-status"><LiveClock /></div>}
      <div className="header-actions">
        <div className="date-search">
          <label className="search-box">
            <Search size={18} />
            <input value={search} onChange={(event) => onSearch(event.target.value)} placeholder="Search dates or times..." aria-label="Search dates or times" aria-controls="date-search-result" />
            <kbd>⌘ K</kbd>
          </label>
          <DateSearchResult
            query={search}
            month={month}
            selectedKey={selectedKey}
            schedules={monthSchedules}
            loading={loadingMonth}
            onSelectDate={onSelectDate}
            onSearch={onSearch}
          />
        </div>
        {isAdmin ? <><NotificationBell isAdmin /><Link className="logout-button admin-requests-link" to="/admin/requests"><ClipboardList size={16} aria-hidden="true" /> Requests</Link>{role === 'superadmin' && <Link className="logout-button admin-requests-link" to="/admin/accounts"><UserCog size={16} aria-hidden="true" /> Accounts</Link>}<button className="logout-button" type="button" onClick={onLogout}><LogOut size={16} /> Logout</button></> : <NotificationBell />}
      </div>
    </header>
  )
}

Header.propTypes = {
  isAdmin: PropTypes.bool.isRequired,
  search: PropTypes.string.isRequired,
  month: PropTypes.instanceOf(Date).isRequired,
  selectedKey: PropTypes.string.isRequired,
  monthSchedules: PropTypes.arrayOf(PropTypes.object).isRequired,
  loadingMonth: PropTypes.bool.isRequired,
  onSearch: PropTypes.func.isRequired,
  onLogout: PropTypes.func,
  onSelectDate: PropTypes.func,
}
