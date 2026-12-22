import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_')
  const configuredBasePath = (env.VITE_BASE_PATH || '').replace(/^\/+|\/+$/g, '')
  const base = configuredBasePath ? `/${configuredBasePath}/` : '/'
  const firebaseAuthDomain = env.VITE_FIREBASE_AUTH_DOMAIN
  const firebaseFrameSources = [
    'https://scheduling-system-9be4d.firebaseapp.com',
    'https://orasschedulingsystem.firebaseapp.com',
    'https://accounts.google.com',
  ]
  if (firebaseAuthDomain && /^[a-z0-9.-]+$/i.test(firebaseAuthDomain)) {
    firebaseFrameSources.push(`https://${firebaseAuthDomain}`)
  }
  const commonHeaders = {
    'X-Frame-Options': 'DENY',
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'no-referrer',
    'Permissions-Policy': 'camera=(), microphone=(), geolocation=()',
  }
  const contentSecurityPolicy = (isDevelopment) => [
    "default-src 'self'",
    `script-src 'self'${isDevelopment ? " 'unsafe-inline'" : ''} https://apis.google.com https://www.gstatic.com`,
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' data: blob:",
    `frame-src 'self' blob: ${firebaseFrameSources.join(' ')}`,
    "object-src 'none'",
    "frame-ancestors 'none'",
    "base-uri 'self'",
    `connect-src 'self'${isDevelopment ? ' ws://localhost:5173' : ''} https://identitytoolkit.googleapis.com https://securetoken.googleapis.com https://www.googleapis.com`,
  ].join('; ')

  return {
    base,
    plugins: [react()],
    server: {
      host: 'localhost',
      port: 5173,
      proxy: {
        '/api': {
          target: 'http://127.0.0.1',
          changeOrigin: false,
          rewrite: (path) => path.replace(/^\/api/, '/schedpro-api'),
        },
      },
      headers: {
        ...commonHeaders,
        'Content-Security-Policy': contentSecurityPolicy(true),
      },
    },
    preview: {
      headers: {
        ...commonHeaders,
        'Content-Security-Policy': contentSecurityPolicy(false),
      },
    },
  }
})
