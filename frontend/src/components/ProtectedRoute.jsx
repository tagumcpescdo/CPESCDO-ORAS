import { useEffect } from 'react'
import PropTypes from 'prop-types'
import { Navigate } from 'react-router-dom'
import { useAuth } from '../hooks/useAuth.jsx'

export default function ProtectedRoute({ children, requiredRole }) {
  const { status, role, checkSession } = useAuth()

  useEffect(() => {
    if (status === 'unknown') checkSession()
  }, [status, checkSession])

  if (status === 'unknown' || status === 'checking') {
    return <main className="auth-loading" role="status">Checking your admin session…</main>
  }
  if (status !== 'authenticated') return <Navigate to="/admin/login" replace />
  if (requiredRole && role !== requiredRole) return <Navigate to="/admin/dashboard" replace />
  return children
}

ProtectedRoute.propTypes = {
  children: PropTypes.node.isRequired,
  requiredRole: PropTypes.string,
}
