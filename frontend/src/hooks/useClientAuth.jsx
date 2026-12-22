import { createContext, useCallback, useContext, useMemo, useRef, useState } from 'react'
import PropTypes from 'prop-types'
import { clientAuthService } from '../services/api.js'

const ClientAuthContext = createContext(null)

export function ClientAuthProvider({ children }) {
  const [status, setStatus] = useState('unknown')
  const [client, setClient] = useState(null)
  const sessionCheckRef = useRef(null)

  const checkSession = useCallback(() => {
    if (sessionCheckRef.current) return sessionCheckRef.current
    setStatus('checking')
    const request = (async () => {
      try {
        const session = await clientAuthService.me()
        setClient(session.authenticated ? session.client : null)
        setStatus(session.authenticated ? 'authenticated' : 'anonymous')
        return session.authenticated
      } catch {
        setClient(null)
        setStatus('anonymous')
        return false
      }
    })()
    sessionCheckRef.current = request
    request.then(() => {
      if (sessionCheckRef.current === request) sessionCheckRef.current = null
    }, () => {
      if (sessionCheckRef.current === request) sessionCheckRef.current = null
    })
    return request
  }, [])

  const login = useCallback(async (credentials) => {
    const result = await clientAuthService.login(credentials)
    if (result.authenticated) {
      setClient(result.client)
      setStatus('authenticated')
    }
    return result
  }, [])

  const register = useCallback(async (fields) => {
    const result = await clientAuthService.register(fields)
    if (result.authenticated) {
      setClient(result.client)
      setStatus('authenticated')
    }
    return result
  }, [])

  const googleLogin = useCallback(async (fields) => {
    const result = await clientAuthService.googleLogin(fields)
    if (result.authenticated) {
      setClient(result.client)
      setStatus('authenticated')
    }
    return result
  }, [])

  const verifyEmailCode = useCallback(async (code) => {
    const result = await clientAuthService.verifyEmailCode(code)
    setClient(result.client)
    setStatus('authenticated')
    return result
  }, [])

  const resendEmailCode = useCallback(() => clientAuthService.resendEmailCode(), [])

  const logout = useCallback(async () => {
    await clientAuthService.logout()
    setClient(null)
    setStatus('anonymous')
  }, [])

  const value = useMemo(() => ({
    status,
    client,
    checkSession,
    login,
    register,
    googleLogin,
    verifyEmailCode,
    resendEmailCode,
    logout,
  }), [status, client, checkSession, login, register, googleLogin, verifyEmailCode, resendEmailCode, logout])
  return <ClientAuthContext.Provider value={value}>{children}</ClientAuthContext.Provider>
}

ClientAuthProvider.propTypes = { children: PropTypes.node.isRequired }

export function useClientAuth() {
  const context = useContext(ClientAuthContext)
  if (!context) throw new Error('useClientAuth must be used within ClientAuthProvider.')
  return context
}
