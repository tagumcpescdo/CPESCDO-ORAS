import { useEffect } from 'react'
import PropTypes from 'prop-types'
import { Navigate } from 'react-router-dom'
import { useClientAuth } from '../hooks/useClientAuth.jsx'

export default function ProtectedClientRoute({ children }) {
  const { status, checkSession } = useClientAuth()
  useEffect(() => {
    if (status === 'unknown') checkSession()
  }, [status, checkSession])

  if (status === 'unknown' || status === 'checking') {
    return <main className="auth-loading" role="status">Checking your client session…</main>
  }
  if (status !== 'authenticated') return <Navigate to="/login" replace />
  return children
}

ProtectedClientRoute.propTypes = { children: PropTypes.node.isRequired }
