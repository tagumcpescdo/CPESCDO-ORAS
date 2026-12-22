import { useEffect, useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import { useAuth } from '../hooks/useAuth.jsx'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

export default function AdminLogin() {
  const [username, setUsername] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const auth = useAuth()
  const navigate = useNavigate()
  const checkingSession = auth.status === 'unknown' || auth.status === 'checking'

  useEffect(() => {
    if (auth.status === 'unknown') auth.checkSession()
  }, [auth.status, auth.checkSession])

  if (auth.status === 'authenticated') return <Navigate to="/admin/dashboard" replace />

  const submit = async (event) => {
    event.preventDefault()
    setError('')
    setLoading(true)
    try {
      await auth.login({ username, password })
      navigate('/admin/dashboard', { replace: true })
    } catch {
      setError('Invalid username or password')
    } finally {
      setLoading(false)
    }
  }

  return (
    <main className="login-page">
      <FloatingBubbles />
      <Link to="/admin" className="admin-brand"><img className="admin-brand-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="admin-brand-wordmark" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="ORAS logo" /><small>ADMIN</small></Link>
      <section className="login-card">
        <div className="login-lock"><img className="login-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="login-logo" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="ORAS logo" /></div>
        <span className="section-eyebrow">WELCOME BACK</span>
        <h1>Admin login<span>.</span></h1>
        <p>Sign in to your scheduling studio.</p>
        <form onSubmit={submit}>
          <label className="login-field">Username<input autoComplete="username" required maxLength="50" value={username} onChange={(event) => setUsername(event.target.value)} placeholder="Your username" disabled={checkingSession || loading} /></label>
          <label className="login-field">Password<span className="password-input"><input type={showPassword ? 'text' : 'password'} autoComplete="current-password" required value={password} onChange={(event) => setPassword(event.target.value)} placeholder="Your password" disabled={checkingSession || loading} /><button type="button" aria-label={showPassword ? 'Hide password' : 'Show password'} onClick={() => setShowPassword((value) => !value)} disabled={checkingSession}>{showPassword ? <EyeOff size={17} /> : <Eye size={17} />}</button></span></label>
          {error && <p className="login-error" role="alert">{error}</p>}
          <button className="login-submit" type="submit" disabled={loading || checkingSession}>{checkingSession ? 'Checking session…' : loading ? <><span className="login-spinner" /> Signing in…</> : 'Login'}</button>
        </form>
        <Link className="login-home-link" to="/">← Back to CPESCDO home</Link>
      </section>
      <span className="login-foot">Secure admin access · CPESCDO ORAS</span>
    </main>
  )
}
