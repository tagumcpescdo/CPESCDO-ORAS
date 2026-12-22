import { CalendarDays, Moon, Sun, UsersRound } from 'lucide-react'
import { Link, NavLink } from 'react-router-dom'
import { useAuth } from '../hooks/useAuth.jsx'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

export default function SideRail({ isAdmin, dark, onToggleTheme }) {
  const { role } = useAuth()
  return (
    <aside className="side-rail" aria-label="Main navigation">
      <Link className="brand-mark" to={isAdmin ? '/admin/dashboard' : '/schedule'} aria-label="CPESCDO ORAS home"><img className="brand-mark-image" src={publicAssetUrl('cpescdo-logo.png?v=2')} alt="" /></Link>
      <div className="rail-links">
        <NavLink to={isAdmin ? '/admin/dashboard' : '/schedule'} end className={({ isActive }) => `rail-button${isActive ? ' active' : ''}`} aria-label="Calendar" title="Calendar"><CalendarDays size={20} /></NavLink>
        {isAdmin && <NavLink to="/admin/users" className={({ isActive }) => `rail-button${isActive ? ' active' : ''}`} aria-label="Users" title="Users"><UsersRound size={20} /></NavLink>}
        {isAdmin && role === 'superadmin' && <NavLink to="/admin/accounts" className={({ isActive }) => `rail-button${isActive ? ' active' : ''}`} aria-label="Add admin accounts" title="Add admin accounts"><span className="rail-admin-accounts-icon" aria-hidden="true"><UsersRound size={20} /></span></NavLink>}
      </div>
      <button className="rail-button theme-button" onClick={onToggleTheme} aria-label={`Switch to ${dark ? 'light' : 'dark'} theme`} title="Toggle theme">
        {dark ? <Sun size={20} /> : <Moon size={20} />}
      </button>
    </aside>
  )
}
