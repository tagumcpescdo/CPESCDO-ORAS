import { createContext, useCallback, useContext, useMemo, useState } from 'react'
import PropTypes from 'prop-types'
import { authService } from '../services/api.js'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [status, setStatus] = useState('unknown')
  const [username, setUsername] = useState(null)
  const [fullName, setFullName] = useState(null)
  const [role, setRole] = useState(null)
  const checkSession = useCallback(async () => {
    setStatus('checking')
    try {
      const session = await authService.me()
      setUsername(session.authenticated ? session.username : null)
      setFullName(session.authenticated ? session.fullName : null)
      setRole(session.authenticated ? session.role : null)
      setStatus(session.authenticated ? 'authenticated' : 'anonymous')
      return session.authenticated
    } catch {
      setStatus('anonymous')
      setUsername(null)
      setFullName(null)
      setRole(null)
      return false
    }
  }, [])

  const login = useCallback(async (credentials) => {
    const session = await authService.login(credentials)
    setUsername(session.username)
    setFullName(session.fullName)
    setRole(session.role)
    setStatus('authenticated')
  }, [])

  const logout = useCallback(async () => {
    await authService.logout()
    setUsername(null)
    setFullName(null)
    setRole(null)
    setStatus('anonymous')
  }, [])

  const value = useMemo(
    () => ({ status, username, fullName, role, checkSession, login, logout }),
    [status, username, fullName, role, checkSession, login, logout],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

AuthProvider.propTypes = { children: PropTypes.node.isRequired }

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) throw new Error('useAuth must be used within AuthProvider.')
  return context
}
