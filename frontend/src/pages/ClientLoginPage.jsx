import { useEffect, useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import EmailCodeVerificationForm from '../components/EmailCodeVerificationForm.jsx'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import GoogleSignIn from '../components/GoogleSignIn.jsx'
import Navbar from '../components/Navbar.jsx'
import { useClientAuth } from '../hooks/useClientAuth.jsx'

export default function ClientLoginPage() {
  const { status, checkSession, login, verifyEmailCode, resendEmailCode } = useClientAuth()
  const location = useLocation()
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [loading, setLoading] = useState(false)
  const [verificationEmail, setVerificationEmail] = useState('')
  const [googleVerificationPending, setGoogleVerificationPending] = useState(false)
  const returnPath = '/'

  useEffect(() => { if (status === 'unknown') checkSession() }, [status, checkSession])
  useEffect(() => {
    if (location.state?.passwordReset) setNotice('Your password was updated. Please log in.')
  }, [location.state])
  if (status === 'authenticated' && !verificationEmail && !googleVerificationPending) return <Navigate to={returnPath} replace />

  const submit = async (event) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    try {
      const result = await login({ email, password })
      if (result.verification_required) {
        setVerificationEmail(result.email)
        return
      }
      if (!result.authenticated) throw new Error('Sign-in could not be completed. Please try again.')
      navigate(returnPath, { replace: true })
    } catch (requestError) {
      setError(requestError.status === 401 ? 'Invalid email or password' : requestError.message)
    } finally {
      setLoading(false)
    }
  }

  const verifyCode = async (code) => {
    setLoading(true)
    setError('')
    try {
      await verifyEmailCode(code)
      return true
    } catch (requestError) {
      setError(requestError.message)
      return false
    } finally {
      setLoading(false)
    }
  }

  const resendCode = async () => {
    setLoading(true)
    setError('')
    try {
      await resendEmailCode()
    } catch (requestError) {
      setError(requestError.message)
    } finally {
      setLoading(false)
    }
  }

  return <div className="client-auth-page"><FloatingBubbles /><Navbar /><main className="client-auth-layout"><section className="login-card"><span className="section-eyebrow">WELCOME BACK</span><h1>Client login<span>.</span></h1><p>Sign in to request appointments and track your bookings.</p>
    {verificationEmail ? <EmailCodeVerificationForm
      email={verificationEmail}
      busy={loading}
      error={error}
      onVerify={verifyCode}
      onResend={resendCode}
      onComplete={() => navigate(returnPath, { replace: true })}
      onCancel={() => { setVerificationEmail(''); setError('') }}
    /> : <>
      <form onSubmit={submit}>
        <label className="login-field">Email<input type="email" autoComplete="email" maxLength="254" required value={email} onChange={(event) => setEmail(event.target.value)} placeholder="you@example.com" /></label>
        <label className="login-field">Password<span className="password-input"><input type={showPassword ? 'text' : 'password'} autoComplete="current-password" required value={password} onChange={(event) => setPassword(event.target.value)} placeholder="Your password" /><button type="button" aria-label={showPassword ? 'Hide password' : 'Show password'} onClick={() => setShowPassword((value) => !value)}>{showPassword ? <EyeOff size={17} /> : <Eye size={17} />}</button></span></label>
        <Link className="forgot-password-link" to="/forgot-password">Forgot password?</Link>
        {error && <p className="login-error" role="alert">{error}</p>}
        {notice && <p className="password-reset-success" role="status">{notice}</p>}
        <button className="login-submit" type="submit" disabled={loading || status === 'checking'}>{loading ? 'Signing in…' : 'Login'}</button>
      </form>
      <GoogleSignIn
        onAuthenticated={() => { setGoogleVerificationPending(false); navigate(returnPath, { replace: true }) }}
        onVerificationPendingChange={setGoogleVerificationPending}
      />
      <p className="auth-switch">New here? <Link to="/signup">Create an account</Link></p>
    </>}
  </section></main></div>
}
