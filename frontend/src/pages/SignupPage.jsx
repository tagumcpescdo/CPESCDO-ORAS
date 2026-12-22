import { useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import FloatingBubbles from '../components/FloatingBubbles.jsx'
import EmailCodeVerificationForm from '../components/EmailCodeVerificationForm.jsx'
import GoogleSignIn from '../components/GoogleSignIn.jsx'
import Navbar from '../components/Navbar.jsx'
import { useClientAuth } from '../hooks/useClientAuth.jsx'

function passwordScore(password) {
  return [password.length >= 12, /[a-z]/.test(password) && /[A-Z]/.test(password), /\d/.test(password), /[^A-Za-z0-9]/.test(password)].filter(Boolean).length
}

export default function SignupPage() {
  const { status, checkSession, register, verifyEmailCode, resendEmailCode } = useClientAuth()
  const location = useLocation()
  const navigate = useNavigate()
  const [form, setForm] = useState({ full_name: '', email: '', phone: '', password: '', confirm_password: '', privacy_accepted: false })
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)
  const [verificationEmail, setVerificationEmail] = useState('')
  const [googleVerificationPending, setGoogleVerificationPending] = useState(false)
  const score = useMemo(() => passwordScore(form.password), [form.password])
  const returnTo = location.state?.from
  const returnPath = returnTo
    ? `${returnTo.pathname || '/'}${returnTo.search || ''}${returnTo.hash || ''}`
    : '/my/dashboard'

  useEffect(() => { if (status === 'unknown') checkSession() }, [status, checkSession])
  if (status === 'authenticated' && !verificationEmail && !googleVerificationPending) return <Navigate to={returnPath} replace />
  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }))

  const submit = async (event) => {
    event.preventDefault()
    setError('')
    if (status === 'unknown' || status === 'checking') {
      setError('Please wait while we verify your session, then try again.')
      return
    }
    if (form.password.length < 12) return setError('Your password needs at least 12 characters.')
    if (form.password !== form.confirm_password) return setError('Your passwords do not match.')
    setLoading(true)
    try {
      const result = await register(form)
      if (result.verification_required) {
        setVerificationEmail(result.email)
        return
      }
      if (!result.authenticated) throw new Error('Your account could not be created. Please try again.')
      navigate(returnPath, { replace: true })
    } catch (requestError) {
      setError(requestError.message)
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

  return <div className="client-auth-page"><FloatingBubbles /><Navbar /><main className="client-auth-layout signup-auth-layout"><section className="login-card signup-card"><span className="section-eyebrow">YOUR NEXT STEP STARTS HERE</span><h1>Create an account<span>.</span></h1><p>Sign up to request appointments and manage your bookings.</p>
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
        <label className="login-field">Full name<input autoComplete="name" maxLength="150" required value={form.full_name} onChange={(event) => update('full_name', event.target.value)} /></label>
        <div className="form-row"><label className="login-field">Email<input type="email" autoComplete="email" maxLength="254" required value={form.email} onChange={(event) => update('email', event.target.value)} /></label><label className="login-field">Phone number<input type="tel" autoComplete="tel" maxLength="30" required value={form.phone} onChange={(event) => update('phone', event.target.value)} /></label></div>
        <div className="form-row signup-password-row"><div className="signup-password-field"><label className="login-field">Password<input type="password" autoComplete="new-password" minLength="12" required value={form.password} onChange={(event) => update('password', event.target.value)} /></label><div className="password-strength" aria-label={`Password strength ${score} of 4`}><span data-filled={score >= 1} /><span data-filled={score >= 2} /><span data-filled={score >= 3} /><span data-filled={score >= 4} /><small>{form.password.length < 12 ? 'At least 12 characters' : score >= 3 ? 'Strong password' : 'Add uppercase, number, or symbol'}</small></div></div><label className="login-field">Confirm password<input type="password" autoComplete="new-password" required value={form.confirm_password} onChange={(event) => update('confirm_password', event.target.value)} /></label></div>
        <label className="privacy-check"><input type="checkbox" checked={form.privacy_accepted} onChange={(event) => update('privacy_accepted', event.target.checked)} required /><span>I accept the <Link to="/privacy">Privacy Notice</Link> and consent to CPESCDO processing my information for appointment requests.</span></label>
        {error && <p className="login-error" role="alert">{error}</p>}
        <button className="login-submit" type="submit" disabled={loading || status === 'unknown' || status === 'checking'}>{loading ? 'Sending code…' : 'Create account'}</button>
      </form>
      <GoogleSignIn
        onAuthenticated={() => { setGoogleVerificationPending(false); navigate(returnPath, { replace: true }) }}
        onVerificationPendingChange={setGoogleVerificationPending}
      />
      <p className="auth-switch">Already registered? <Link to="/login">Log in</Link></p>
    </>}
  </section></main></div>
}
