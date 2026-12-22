import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

const COVER_DURATION = 1500
const REVEAL_DURATION = 300
const appBasePath = import.meta.env.BASE_URL === '/'
  ? ''
  : import.meta.env.BASE_URL.replace(/\/$/, '')

export default function GreenWaveTransition() {
  const navigate = useNavigate()
  const navigateRef = useRef(navigate)
  const [phase, setPhase] = useState('')
  const isTransitioning = useRef(false)
  const coverTimer = useRef(null)
  const revealTimer = useRef(null)

  useEffect(() => {
    navigateRef.current = navigate
  }, [navigate])

  useEffect(() => {
    const handleClick = (event) => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
      if (!(event.target instanceof Element)) return

      const link = event.target.closest('a[href]')
      if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return

      const destination = new URL(link.href, window.location.href)
      const current = new URL(window.location.href)
      if (destination.origin !== current.origin) return
      if (appBasePath && destination.pathname !== appBasePath && !destination.pathname.startsWith(`${appBasePath}/`)) return
      if (destination.pathname === current.pathname && destination.search === current.search) {
        if (destination.hash === current.hash) event.preventDefault()
        return
      }
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return

      event.preventDefault()
      if (isTransitioning.current) return

      isTransitioning.current = true
      setPhase('cover')
      coverTimer.current = window.setTimeout(() => {
        navigateRef.current({
          pathname: appBasePath ? destination.pathname.slice(appBasePath.length) || '/' : destination.pathname,
          search: destination.search,
          hash: destination.hash,
        })
        setPhase('reveal')
        revealTimer.current = window.setTimeout(() => {
          setPhase('')
          isTransitioning.current = false
          coverTimer.current = null
          revealTimer.current = null
        }, REVEAL_DURATION)
      }, COVER_DURATION)
    }

    document.addEventListener('click', handleClick, true)
    return () => {
      document.removeEventListener('click', handleClick, true)
      window.clearTimeout(coverTimer.current)
      window.clearTimeout(revealTimer.current)
    }
  }, [])

  if (!phase) return null

  return (
    <div className={`page-wave-transition page-wave-transition--${phase}`} role="status" aria-live="polite">
      <span className="sr-only">Loading next page</span>
      <div className="page-wave-transition__layer page-wave-transition__layer--soft" aria-hidden="true" />
      <div className="page-wave-transition__layer page-wave-transition__layer--main" aria-hidden="true" />
      <div className="page-wave-transition__brand" aria-hidden="true">
        <span className="brand-lockup">
          <img className="cpescdo-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="" />
          <img className="logo-wordmark" src={publicAssetUrl('cpescdo-oras-wordmark.png')} alt="" />
        </span>
      </div>
    </div>
  )
}
