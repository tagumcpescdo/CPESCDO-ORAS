import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import Navbar from '../components/Navbar.jsx'
import { useClientAuth } from '../hooks/useClientAuth.jsx'
import { clientAuthService } from '../services/api.js'

export default function ForgotPasswordPage() {
  const navigate = useNavigate()
  const { status, checkSession } = useClientAuth()
  const [email, setEmail] = useState('')
  const [code, setCode] = useState('')
  const [password, setPassword] = useState('')
  const [confirmPassword, setConfirmPassword] = useState('')
  const [codeSent, setCodeSent] = useState(false)
  const [localTestMode, setLocalTestMode] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  useEffect(() => { if (status === 'unknown') checkSession() }, [status, checkSession])

  const submit = async (event) => {
    event.preventDefault()
    if (status === 'unknown' || status === 'checking') return
    setLoading(true)
    setError('')
    setMessage('')
    try {
      const result = await clientAuthService.requestPasswordReset(email.trim())
      setMessage(result.message)
      setLocalTestMode(result.localTestMode === true)
      setCodeSent(true)
    } catch (requestError) {
      setError(requestError.message)
    } finally {
      setLoading(false)
    }
  }

  const resetPassword = async (event) => {
    event.preventDefault()
    if (status === 'unknown' || status === 'checking') return
    setError('')
    setMessage('')
    if (password.length < 12) {
      setError('Your password needs at least 12 characters.')
      return
    }
    if (password !== confirmPassword) {
      setError('Your passwords do not match.')
      return
    }
    setLoading(true)
    try {
      await clientAuthService.resetPassword({
        email: email.trim(),
        ...(localTestMode ? {} : { code: code.trim() }),
        password,
        confirm_password: confirmPassword,
      })
      navigate('/login', { replace: true, state: { passwordReset: true } })
    } catch (requestError) {
      setError(requestError.message)
    } finally {
      setLoading(false)
    }
  }

  return <div className="client-auth-page"><FloatingBubbles /><Navbar /><main className="client-auth-layout"><section className="login-card"><span className="section-eyebrow">ACCOUNT RECOVERY</span><h1>Forgot password<span>?</span></h1><p>{codeSent ? localTestMode ? 'This local test account is ready. Create a new password below.' : 'Enter the code sent to your signup email, then create a new password.' : 'Enter the email address you used to sign up. We’ll send a verification code if it matches an account.'}</p>
    {!codeSent ? <form onSubmit={submit}>
      <label className="login-field">Signup email<input type="email" autoComplete="email" maxLength="254" required value={email} onChange={(event) => setEmail(event.target.value)} placeholder="you@example.com" /></label>
      {error && <p className="login-error" role="alert">{error}</p>}
      <button className="login-submit" type="submit" disabled={loading || status === 'unknown' || status === 'checking'}>{loading ? 'Sending code…' : 'Send verification code'}</button>
    </form> : <form onSubmit={resetPassword}>
      <p className="password-reset-success" role="status">{message}</p>
      <label className="login-field">Signup email<input type="email" autoComplete="email" readOnly value={email} /></label>
      {!localTestMode && <label className="login-field">6-digit email code<input type="text" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength="6" required value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} placeholder="Enter code sent to your email" /></label>}
      <label className="login-field">New password<input type="password" autoComplete="new-password" minLength="12" maxLength="200" required value={password} onChange={(event) => setPassword(event.target.value)} /></label>
      <label className="login-field">Confirm new password<input type="password" autoComplete="new-password" minLength="12" maxLength="200" required value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)} /></label>
      {error && <p className="login-error" role="alert">{error}</p>}
      <button className="login-submit" type="submit" disabled={loading || status === 'unknown' || status === 'checking'}>{loading ? 'Updating password…' : 'Create new password'}</button>
      <button className="password-reset-back" type="button" disabled={loading} onClick={() => { setCodeSent(false); setLocalTestMode(false); setCode(''); setPassword(''); setConfirmPassword(''); setMessage(''); setError('') }}>Use a different email or request again</button>
    </form>}
    <p className="auth-switch"><Link to="/login">Back to login</Link></p>
  </section></main></div>
}
