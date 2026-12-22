import React, { lazy, Suspense } from 'react'
import ReactDOM from 'react-dom/client'
import { BrowserRouter, Link, Navigate, Route, Routes } from 'react-router-dom'
import { MotionConfig } from 'framer-motion'
import GreenWaveTransition from './components/GreenWaveTransition.jsx'
import WelcomeIntro from './components/WelcomeIntro.jsx'
import ProtectedRoute from './components/ProtectedRoute.jsx'
import ErrorBoundary from './components/ErrorBoundary.jsx'
import { AuthProvider } from './hooks/useAuth.jsx'
import { ClientAuthProvider } from './hooks/useClientAuth.jsx'
import ProtectedClientRoute from './components/ProtectedClientRoute.jsx'
import './styles.css'

const LandingPage = lazy(() => import('./pages/LandingPage.jsx'))
const SchedulePage = lazy(() => import('./pages/SchedulePage.jsx'))
const AdminLanding = lazy(() => import('./pages/AdminLanding.jsx'))
const AdminLogin = lazy(() => import('./pages/AdminLogin.jsx'))
const AdminPage = lazy(() => import('./pages/AdminPage.jsx'))
const ClientLoginPage = lazy(() => import('./pages/ClientLoginPage.jsx'))
const ForgotPasswordPage = lazy(() => import('./pages/ForgotPasswordPage.jsx'))
const SignupPage = lazy(() => import('./pages/SignupPage.jsx'))
const ServicesPage = lazy(() => import('./pages/ServicesPage.jsx'))
const MyDashboard = lazy(() => import('./pages/MyDashboard.jsx'))
const MyBookings = lazy(() => import('./pages/MyBookings.jsx'))
const NotificationsPage = lazy(() => import('./pages/NotificationsPage.jsx'))
const RequestsQueue = lazy(() => import('./pages/RequestsQueue.jsx'))
const AdminUsersPage = lazy(() => import('./pages/AdminUsersPage.jsx'))
const AdminAccountsPage = lazy(() => import('./pages/AdminAccountsPage.jsx'))

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <MotionConfig reducedMotion="user">
      <ErrorBoundary>
        <AuthProvider>
          <ClientAuthProvider>
          <BrowserRouter basename={import.meta.env.BASE_URL.replace(/\/$/, '') || '/'}>
            <WelcomeIntro />
            <GreenWaveTransition />
            <Suspense fallback={<div className="route-loading" role="status">Loading...</div>}>
              <Routes>
                <Route path="/" element={<LandingPage />} />
                <Route path="/services" element={<ServicesPage />} />
                <Route path="/schedule" element={<SchedulePage />} />
                <Route path="/signup" element={<SignupPage />} />
                <Route path="/login" element={<ClientLoginPage />} />
                <Route path="/forgot-password" element={<ForgotPasswordPage />} />
                <Route path="/privacy" element={<main className="privacy-page"><h1>Privacy notice</h1><p>CPESCDO uses the information you provide to manage your appointment request, communicate about your booking, and retain records required to provide public employment services. Your booking information and uploaded files are visible only to you and authorized CPESCDO administrators. You may cancel a pending request from your account.</p><p>Contact <a href="mailto:cpescdo@tagumcity.gov.ph">cpescdo@tagumcity.gov.ph</a> with privacy questions.</p><Link to="/signup">Return to sign up</Link></main>} />
                <Route path="/my/dashboard" element={<ProtectedClientRoute><MyDashboard /></ProtectedClientRoute>} />
                <Route path="/my/bookings" element={<ProtectedClientRoute><MyBookings /></ProtectedClientRoute>} />
                <Route path="/my/notifications" element={<ProtectedClientRoute><NotificationsPage /></ProtectedClientRoute>} />
                <Route path="/admin" element={<AdminLanding />} />
                <Route path="/admin/login" element={<AdminLogin />} />
                <Route path="/admin/dashboard" element={<ProtectedRoute><AdminPage /></ProtectedRoute>} />
                <Route path="/admin/requests" element={<ProtectedRoute><RequestsQueue /></ProtectedRoute>} />
                <Route path="/admin/users" element={<ProtectedRoute><AdminUsersPage /></ProtectedRoute>} />
                <Route path="/admin/accounts" element={<ProtectedRoute requiredRole="superadmin"><AdminAccountsPage /></ProtectedRoute>} />
                <Route path="/admin/notifications" element={<ProtectedRoute><NotificationsPage isAdmin /></ProtectedRoute>} />
                <Route path="*" element={<Navigate to="/" replace />} />
              </Routes>
            </Suspense>
          </BrowserRouter>
          </ClientAuthProvider>
        </AuthProvider>
      </ErrorBoundary>
    </MotionConfig>
  </React.StrictMode>,
)
