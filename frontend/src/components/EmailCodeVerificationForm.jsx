import { useEffect, useRef, useState } from 'react'
import { Check, ShieldCheck } from 'lucide-react'
import PropTypes from 'prop-types'

const CODE_LENGTH = 6
const SUCCESS_ANIMATION_DURATION = 1350

export default function EmailCodeVerificationForm({ email, busy, error, onVerify, onResend, onComplete, onCancel }) {
  const [code, setCode] = useState(() => Array(CODE_LENGTH).fill(''))
  const [verified, setVerified] = useState(false)
  const [errorAttempt, setErrorAttempt] = useState(0)
  const inputRefs = useRef([])
  const completionTimer = useRef(null)

  useEffect(() => () => window.clearTimeout(completionTimer.current), [])

  const setDigit = (index, value) => {
    setErrorAttempt(0)
    const digits = value.replace(/\D/g, '')
    if (digits.length > 1) {
      const pastedCode = digits.slice(0, CODE_LENGTH).split('')
      setCode([...pastedCode, ...Array(CODE_LENGTH - pastedCode.length).fill('')])
      inputRefs.current[Math.min(pastedCode.length, CODE_LENGTH) - 1]?.focus()
      return
    }

    setCode((current) => current.map((digit, position) => position === index ? digits : digit))
    if (digits && index < CODE_LENGTH - 1) inputRefs.current[index + 1]?.focus()
  }

  const submit = async (event) => {
    event.preventDefault()
    if (busy || verified) return

    const result = await onVerify(code.join(''))
    if (result === false) {
      setCode(Array(CODE_LENGTH).fill(''))
      setErrorAttempt((attempt) => attempt + 1)
      inputRefs.current[0]?.focus()
      return
    }

    setErrorAttempt(0)
    setVerified(true)
    const delay = window.matchMedia('(prefers-reduced-motion: reduce)').matches
      ? 700
      : SUCCESS_ANIMATION_DURATION
    completionTimer.current = window.setTimeout(onComplete, delay)
  }

  const handlePaste = (event) => {
    event.preventDefault()
    setDigit(0, event.clipboardData.getData('text'))
  }

  return <form className="google-profile-form verification-form" onSubmit={submit}>
    <section className={`verification-panel${verified ? ' verification-panel--success' : ''}${errorAttempt ? ` verification-panel--error-${errorAttempt % 2 ? 'a' : 'b'}` : ''}`}>
      <div className="verification-icon"><ShieldCheck size={28} /></div>
      <span className="verification-eyebrow">SECURE VERIFICATION</span>
      <h2>Check your email</h2>
      <p className="verification-message">Enter the 6-digit code sent to <strong>{email}</strong>. It expires in 10 minutes.</p>
      <div className="verification-code" role="group" aria-label="6-digit email security code" onPaste={handlePaste}>
        {code.map((digit, index) => <input
          key={index}
          ref={(element) => { inputRefs.current[index] = element }}
          className={digit ? 'verification-code-digit is-filled' : 'verification-code-digit'}
          type="text"
          autoComplete={index === 0 ? 'one-time-code' : 'off'}
          autoFocus={index === 0}
          inputMode="numeric"
          maxLength="6"
          pattern="[0-9]*"
          required
          value={digit}
          disabled={busy || verified}
          style={{ animationDelay: `${index * 70}ms` }}
          onChange={(event) => setDigit(index, event.target.value)}
          onKeyDown={(event) => {
            if (event.key === 'ArrowLeft' && index > 0) inputRefs.current[index - 1]?.focus()
            if (event.key === 'ArrowRight' && index < CODE_LENGTH - 1) inputRefs.current[index + 1]?.focus()
            if (event.key === 'Backspace' && !digit && index > 0) inputRefs.current[index - 1]?.focus()
          }}
          aria-label={`Digit ${index + 1} of ${CODE_LENGTH}`}
        />)}
      </div>
      {verified && <span className="sr-only" role="status">Email verified</span>}
      {error && !verified && <p className="login-error" role="alert">{error}</p>}
      <button className={`login-submit verification-submit${verified ? ' is-verified' : ''}`} type="submit" disabled={busy || verified || code.join('').length !== CODE_LENGTH}>
        {verified
          ? <span className="verification-stamp"><Check size={15} strokeWidth={3} /><span>VERIFIED</span></span>
          : busy ? 'Verifying…' : 'Verify and continue'}
      </button>
      {!verified && <button className="google-cancel-button" type="button" disabled={busy} onClick={() => { setCode(Array(CODE_LENGTH).fill('')); onResend() }}>Resend code</button>}
      {!verified && onCancel && <button className="google-cancel-button" type="button" disabled={busy} onClick={onCancel}>Start again</button>}
    </section>
  </form>
}

EmailCodeVerificationForm.propTypes = {
  email: PropTypes.string.isRequired,
  busy: PropTypes.bool.isRequired,
  error: PropTypes.string,
  onVerify: PropTypes.func.isRequired,
  onResend: PropTypes.func.isRequired,
  onComplete: PropTypes.func.isRequired,
  onCancel: PropTypes.func,
}

EmailCodeVerificationForm.defaultProps = {
  error: '',
  onCancel: undefined,
}
