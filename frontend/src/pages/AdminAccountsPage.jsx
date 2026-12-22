import { useCallback, useEffect, useState } from 'react'
import { Bell, CalendarDays, Check, ClipboardList, Pencil, Plus, RefreshCw, ShieldCheck, Trash2, UserCog, UserRound, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import NotificationBell from '../components/NotificationBell.jsx'
import { adminAccountService } from '../services/api.js'
import { useAuth } from '../hooks/useAuth.jsx'

const emptyForm = {
  username: '',
  fullName: '',
  division: '',
  password: '',
  isActive: true,
}

const divisions = [
  { value: 'career', label: 'Career Division' },
  { value: 'employment', label: 'Employment Division' },
  { value: 'training', label: 'Training Division' },
  { value: 'planning', label: 'Planning Division' },
]

function divisionLabel(value) {
  return divisions.find((division) => division.value === value)?.label || 'Division not assigned'
}

export default function AdminAccountsPage() {
  const { fullName, username, checkSession } = useAuth()
  const [accounts, setAccounts] = useState([])
  const [form, setForm] = useState(emptyForm)
  const [editing, setEditing] = useState(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')

  const refresh = useCallback(async () => {
    setLoading(true)
    try {
      setAccounts(await adminAccountService.list())
      setError('')
    } catch (failure) {
      setError(failure.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { refresh() }, [refresh])

  const startEdit = (account) => {
    setEditing(account)
    setForm({
      username: account.username,
      fullName: account.full_name,
      division: account.division || '',
      password: '',
      isActive: account.is_active,
    })
    setError('')
    setMessage('')
  }

  const cancelEdit = () => {
    setEditing(null)
    setForm(emptyForm)
    setError('')
  }

  const submit = async (event) => {
    event.preventDefault()
    setSaving(true)
    setError('')
    setMessage('')
    try {
      if (editing) {
        await adminAccountService.update({ id: editing.id, ...form })
        setMessage('Admin account updated.')
        if (editing.is_self) await checkSession()
      } else {
        const newAccount = {
          username: form.username,
          fullName: form.fullName,
          division: form.division,
          password: form.password,
        }
        await adminAccountService.create(newAccount)
        setMessage('Division-head account created.')
      }
      setEditing(null)
      setForm(emptyForm)
      await refresh()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setSaving(false)
    }
  }

  const toggleActive = async (account) => {
    const nextActive = !account.is_active
    if (!nextActive && !window.confirm(`Deactivate ${account.full_name}'s account? They will no longer be able to sign in.`)) return
    setError('')
    setMessage('')
    try {
      await adminAccountService.update({
        id: account.id,
        username: account.username,
        fullName: account.full_name,
        division: account.division || '',
        password: '',
        isActive: nextActive,
      })
      setMessage(nextActive ? 'Admin account reactivated.' : 'Admin account deactivated.')
      await refresh()
    } catch (failure) {
      setError(failure.message)
    }
  }

  const remove = async (account) => {
    if (!window.confirm(`Permanently delete ${account.full_name}'s account? This cannot be undone.`)) return
    setError('')
    setMessage('')
    try {
      await adminAccountService.remove(account.id)
      setMessage('Admin account deleted.')
      await refresh()
    } catch (failure) {
      setError(failure.message)
    }
  }

  return (
    <main className="admin-requests-page admin-accounts-page">
      <header className="admin-requests-header">
        <div>
          <span className="section-eyebrow">CPESCDO ORAS · SUPERADMIN</span>
          <h1>Admin accounts<span>.</span></h1>
          <p>Create division-head accounts for the Career, Employment, Training, or Planning Division.</p>
        </div>
        <div className="admin-requests-actions">
          <NotificationBell isAdmin />
          <Link to="/admin/dashboard"><CalendarDays size={16} aria-hidden="true" />Calendar</Link>
          <Link to="/admin/requests"><ClipboardList size={16} aria-hidden="true" />Requests</Link>
          <Link to="/admin/users"><UserRound size={16} aria-hidden="true" />Users</Link>
          <Link to="/admin/notifications"><Bell size={16} aria-hidden="true" />Notifications</Link>
        </div>
      </header>

      {error && <p className="error-banner admin-account-error" role="alert">{error}</p>}
      <div className="admin-account-layout">
        <section className="requests-card admin-account-list-card" aria-label="Admin accounts">
          <div className="admin-account-toolbar">
            <div>
              <span className="section-eyebrow">ACCESS DIRECTORY</span>
              <h2>Authorized admins</h2>
            </div>
            <button className="notification-refresh" type="button" onClick={refresh} aria-label="Refresh admin accounts">
              <RefreshCw size={16} />
            </button>
          </div>
          {message && <p className="admin-account-success" role="status">{message}</p>}
          {loading ? (
            <div className="portal-empty" role="status">Loading admin accounts…</div>
          ) : accounts.length === 0 ? (
            <div className="portal-empty"><UserCog size={28} /><h2>No admin accounts</h2><p>Create a division-head account to get started.</p></div>
          ) : (
            <div className="admin-account-list">
              {accounts.map((account) => (
                <article className={`admin-account-row${account.is_active ? '' : ' is-disabled'}`} key={account.id}>
                  <span className={`admin-account-avatar${account.role === 'superadmin' ? ' is-superadmin' : ''}`} aria-hidden="true">
                    {account.role === 'superadmin' ? <ShieldCheck size={19} /> : <UserCog size={19} />}
                  </span>
                  <div className="admin-account-identity">
                    <strong>{account.full_name}{account.is_self ? ' (you)' : ''}</strong>
                    <span>@{account.username} · {account.role === 'superadmin' ? 'Superadmin' : divisionLabel(account.division)}</span>
                    <small>Username and password sign-in</small>
                  </div>
                  <span className={`admin-account-status${account.is_active ? ' active' : ''}`}>{account.is_active ? 'Active' : 'Disabled'}</span>
                  <div className="admin-account-actions">
                    {account.can_edit && (
                      <button type="button" className="admin-account-icon-button" onClick={() => startEdit(account)} aria-label={`Edit ${account.full_name}`}>
                        <Pencil size={15} />
                      </button>
                    )}
                    {account.can_disable && (
                      <button type="button" className="admin-account-icon-button" onClick={() => toggleActive(account)} aria-label={`${account.is_active ? 'Deactivate' : 'Reactivate'} ${account.full_name}`}>
                        {account.is_active ? <X size={16} /> : <Check size={16} />}
                      </button>
                    )}
                    {account.can_delete && (
                      <button type="button" className="admin-account-icon-button danger" onClick={() => remove(account)} aria-label={`Delete ${account.full_name}`}>
                        <Trash2 size={15} />
                      </button>
                    )}
                  </div>
                </article>
              ))}
            </div>
          )}
          <p className="admin-account-note">
            Division heads can manage schedules, bookings, and client records. Only the superadmin can manage admin accounts.
          </p>
        </section>

        <section className="requests-card admin-account-form-card" aria-label={editing ? 'Edit admin account' : 'Create division-head account'}>
          <div className="admin-account-toolbar">
            <div>
              <span className="section-eyebrow">{editing ? 'ACCOUNT SETTINGS' : 'NEW ACCESS'}</span>
              <h2>{editing ? 'Edit account' : 'Add a division head'}</h2>
            </div>
            {editing ? <button className="notification-refresh" type="button" onClick={cancelEdit} aria-label="Cancel editing"><X size={16} /></button> : <span className="admin-account-new-icon"><Plus size={18} /></span>}
          </div>
          <form className="admin-account-form" onSubmit={submit}>
            <label>Full name
              <input value={form.fullName} onChange={(event) => setForm({ ...form, fullName: event.target.value })} required minLength={2} maxLength={150} autoComplete="name" />
            </label>
            {(!editing || editing.role === 'division_head') && (
              <label>Division
                <select value={form.division} onChange={(event) => setForm({ ...form, division: event.target.value })} required>
                  <option value="" disabled>Select a division</option>
                  {divisions.map((division) => <option value={division.value} key={division.value}>{division.label}</option>)}
                </select>
                <small>Select the division this account represents; it appears beside the admin's name.</small>
              </label>
            )}
            <label>Username
              <input value={form.username} onChange={(event) => setForm({ ...form, username: event.target.value })} required minLength={3} maxLength={50} pattern="[A-Za-z0-9._-]+" autoComplete="username" />
            </label>
            <label>{editing ? 'New password (optional)' : 'Temporary password'}
              <input type="password" value={form.password} onChange={(event) => setForm({ ...form, password: event.target.value })} required={!editing} minLength={12} maxLength={72} autoComplete="new-password" placeholder={editing ? 'Leave blank to keep current password' : '12 to 72 characters'} />
            </label>
            {editing && editing.role === 'division_head' && (
              <label className="admin-account-active-toggle">
                <input type="checkbox" checked={form.isActive} onChange={(event) => setForm({ ...form, isActive: event.target.checked })} />
                <span>Account is active</span>
              </label>
            )}
            {editing?.role === 'superadmin' && <p className="admin-account-note">You cannot disable or delete your own superadmin account.</p>}
            <button className="login-submit admin-account-save" type="submit" disabled={saving}>
              {saving ? <><span className="login-spinner" /> Saving…</> : editing ? 'Save changes' : 'Create account'}
            </button>
          </form>
        </section>
      </div>
      <p className="admin-account-current">Signed in as {fullName || username || 'Superadmin'}</p>
    </main>
  )
}
