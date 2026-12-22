import { useState } from 'react'
import { Link } from 'react-router-dom'
import PropTypes from 'prop-types'
import EmailCodeVerificationForm from './EmailCodeVerificationForm.jsx'
import { useClientAuth } from '../hooks/useClientAuth.jsx'
import { beginGoogleSignIn } from '../services/firebase.js'

function explainGoogleError(error) {
  if (error?.code === 'auth/popup-closed-by-user' || error?.code === 'auth/cancelled-popup-request') return ''
  if (error?.code === 'auth/popup-blocked') return 'Your browser blocked the Google sign-in window. Allow popups and try again.'
  if (error?.code === 'auth/unauthorized-domain') {
    const projectId = import.meta.env.VITE_FIREBASE_PROJECT_ID
    return `Firebase rejected this site. In the "${projectId || 'configured'}" Firebase project, open Authentication → Settings → Authorized domains, add ${window.location.hostname} (hostname only), save, then reload this page.`
  }
  return error?.message || 'Google sign-in could not be completed. Please try again.'
}

export default function GoogleSignIn({ onAuthenticated, onVerificationPendingChange }) {
  const { googleLogin, verifyEmailCode, resendEmailCode, status } = useClientAuth()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [pending, setPending] = useState(null)
  const [verificationEmail, setVerificationEmail] = useState('')
  const [fullName, setFullName] = useState('')
  const [phone, setPhone] = useState('')
  const [privacyAccepted, setPrivacyAccepted] = useState(false)

  const startGoogleSignIn = async () => {
    setBusy(true)
    setError('')
    try {
      const { idToken, googleAccessToken } = await beginGoogleSignIn()
      const result = await googleLogin({ id_token: idToken, google_access_token: googleAccessToken })
      if (result.authenticated) {
        onAuthenticated()
        return
      }
      if (result.verification_required) {
        setVerificationEmail(result.email)
        onVerificationPendingChange(true)
        return
      }
      if (result.status !== 'profile_required') throw new Error('Google sign-in could not be completed. Please try again.')
      setPending({ idToken, googleAccessToken, email: result.profile.email })
      setFullName(result.profile.full_name)
    } catch (requestError) {
      setError(explainGoogleError(requestError))
    } finally {
      setBusy(false)
    }
  }

  const finishProfile = async (event) => {
    event.preventDefault()
    setError('')
    if (!/^[0-9+() .-]{7,30}$/.test(phone.trim())) {
      setError('Enter a valid phone number.')
      return
    }
    if (!privacyAccepted) {
      setError('Accept the Privacy Notice to create your account.')
      return
    }
    setBusy(true)
    try {
      const result = await googleLogin({
        id_token: pending.idToken,
        google_access_token: pending.googleAccessToken,
        full_name: fullName.trim(),
        phone: phone.trim(),
        privacy_accepted: true,
      })
      setPending(null)
      if (result.authenticated) {
        onAuthenticated()
        return
      }
      if (!result.verification_required) throw new Error('Your account could not be created. Please try again.')
      setVerificationEmail(result.email)
      onVerificationPendingChange(true)
    } catch (requestError) {
      setError(explainGoogleError(requestError))
    } finally {
      setBusy(false)
    }
  }

  const verifyCode = async (code) => {
    setBusy(true)
    setError('')
    try {
      await verifyEmailCode(code)
      return true
    } catch (requestError) {
      setError(explainGoogleError(requestError))
      return false
    } finally {
      setBusy(false)
    }
  }

  const resendCode = async () => {
    setBusy(true)
    setError('')
    try {
      await resendEmailCode()
    } catch (requestError) {
      setError(explainGoogleError(requestError))
    } finally {
      setBusy(false)
    }
  }

  return <section className="google-auth">
    <div className="auth-divider"><span>or continue with</span></div>
    {verificationEmail ? <EmailCodeVerificationForm
      email={verificationEmail}
      busy={busy}
      error={error}
      onVerify={verifyCode}
      onResend={resendCode}
      onComplete={() => { setVerificationEmail(''); onVerificationPendingChange(false); onAuthenticated() }}
      onCancel={() => { setVerificationEmail(''); setError(''); onVerificationPendingChange(false) }}
    /> : !pending ? <>
      <button className="google-auth-button" type="button" onClick={startGoogleSignIn} disabled={busy || status === 'unknown' || status === 'checking'}>
        <svg aria-hidden="true" viewBox="0 0 48 48"><path fill="#4285F4" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.6c3.9-3.6 6.1-8.8 6.1-15Z"/><path fill="#34A853" d="M24 44c5.5 0 10.1-1.8 13.5-4.9l-6.6-5.1c-1.8 1.2-4.1 2-6.9 2-5.3 0-9.8-3.6-11.4-8.4H5.8v5.3A20 20 0 0 0 24 44Z"/><path fill="#FBBC05" d="M12.6 27.6a12 12 0 0 1 0-7.2v-5.3H5.8a20 20 0 0 0 0 17.8l6.8-5.3Z"/><path fill="#EA4335" d="M24 12c3 0 5.7 1 7.8 3.1l5.8-5.8C34.1 6.1 29.5 4 24 4A20 20 0 0 0 5.8 15.1l6.8 5.3C14.2 15.6 18.7 12 24 12Z"/></svg>
        {busy ? 'Connecting to Google…' : 'Continue with Google'}
      </button>
    </> : <form className="google-profile-form" onSubmit={finishProfile}>
      <p className="google-profile-intro">Finish setting up your account for <strong>{pending.email}</strong>.</p>
      <label className="login-field">Full name<input autoComplete="name" maxLength="150" required value={fullName} onChange={(event) => setFullName(event.target.value)} /></label>
      <label className="login-field">Phone number<input type="tel" autoComplete="tel" maxLength="30" required value={phone} onChange={(event) => setPhone(event.target.value)} placeholder="e.g. +63 912 345 6789" /></label>
      <label className="privacy-check"><input type="checkbox" checked={privacyAccepted} onChange={(event) => setPrivacyAccepted(event.target.checked)} /><span>I accept the <Link to="/privacy">Privacy Notice</Link> and consent to CPESCDO processing my information for appointment requests.</span></label>
      <button className="login-submit" type="submit" disabled={busy || !fullName.trim()}>{busy ? 'Creating account…' : 'Complete Google sign-up'}</button>
      <button className="google-cancel-button" type="button" disabled={busy} onClick={() => { setPending(null); setError('') }}>Use another sign-in method</button>
    </form>}
    {!verificationEmail && error && <p className="login-error" role="alert">{error}</p>}
  </section>
}

GoogleSignIn.propTypes = {
  onAuthenticated: PropTypes.func.isRequired,
  onVerificationPendingChange: PropTypes.func.isRequired,
}
