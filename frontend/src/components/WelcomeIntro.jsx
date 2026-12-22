import { useCallback, useEffect, useState } from 'react'
import { AnimatePresence, motion } from 'framer-motion'
import { Sparkles } from 'lucide-react'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

const INTRO_KEY = 'schedpro-welcome-shown'
const INTRO_DURATION = 3200
const LETTERS = Array.from('ORAS')

function shouldShowIntro() {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false
  try {
    return window.sessionStorage.getItem(INTRO_KEY) !== 'true'
  } catch {
    return false
  }
}

export default function WelcomeIntro() {
  const [visible, setVisible] = useState(shouldShowIntro)

  const dismiss = useCallback(() => {
    try {
      window.sessionStorage.setItem(INTRO_KEY, 'true')
    } catch {
      // The intro can still be dismissed when browser storage is unavailable.
    }
    setVisible(false)
  }, [])

  useEffect(() => {
    if (!visible) return undefined
    const timer = window.setTimeout(dismiss, INTRO_DURATION)
    return () => window.clearTimeout(timer)
  }, [dismiss, visible])

  return (
    <AnimatePresence>
      {visible && (
        <motion.div
          className="welcome-intro"
          role="dialog"
          aria-modal="true"
          aria-label="Welcome to CPESCDO ORAS"
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0, transition: { duration: 0.35 } }}
        >
          <motion.span className="welcome-intro-bubble welcome-intro-bubble--one" aria-hidden="true" animate={{ y: [0, -18, 0], x: [0, 7, 0] }} transition={{ duration: 5, repeat: Infinity, ease: 'easeInOut' }} />
          <motion.span className="welcome-intro-bubble welcome-intro-bubble--two" aria-hidden="true" animate={{ y: [0, 15, 0], x: [0, -8, 0] }} transition={{ duration: 6, repeat: Infinity, ease: 'easeInOut' }} />
          <motion.span className="welcome-intro-bubble welcome-intro-bubble--three" aria-hidden="true" animate={{ y: [0, -12, 0], scale: [1, 1.08, 1] }} transition={{ duration: 4.5, repeat: Infinity, ease: 'easeInOut' }} />
          <button className="welcome-intro-skip" type="button" onClick={dismiss}>Skip intro</button>
          <motion.section
            className="welcome-intro-card"
            initial={{ y: 120, scale: 0.96, opacity: 0 }}
            animate={{ y: 0, scale: 1, opacity: 1 }}
            transition={{ type: 'spring', stiffness: 125, damping: 19, delay: 0.08 }}
          >
            <motion.div
              className="welcome-intro-logo"
              initial={{ y: 38, scale: 0.7, rotate: -10, opacity: 0 }}
              animate={{ y: 0, scale: 1, rotate: 0, opacity: 1 }}
              transition={{ type: 'spring', stiffness: 210, damping: 15, delay: 0.22 }}
            >
              <img src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" />
            </motion.div>
            <p className="welcome-intro-kicker"><Sparkles size={15} /> A warm welcome</p>
            <h1 className="welcome-intro-title">
              <span className="sr-only">Welcome to CPESCDO ORAS</span>
              <motion.span aria-hidden="true" initial={{ y: 52, opacity: 0 }} animate={{ y: 0, opacity: 1 }} transition={{ type: 'spring', stiffness: 180, damping: 18, delay: 0.4 }}>WELCOME TO</motion.span>
            </h1>
            <div className="welcome-intro-wordmark" aria-hidden="true">
              {LETTERS.map((letter, index) => (
                <motion.span
                  key={`${letter}-${index}`}
                  initial={{ y: 86, opacity: 0, rotateX: -55 }}
                  animate={{ y: 0, opacity: 1, rotateX: 0 }}
                  transition={{ type: 'spring', stiffness: 240, damping: 17, delay: 0.58 + index * 0.075 }}
                >
                  {letter}
                </motion.span>
              ))}
            </div>
            <p className="welcome-intro-city">TAGUM CITY</p>
            <p className="welcome-intro-tagline">Jobs and skills are the key!</p>
          </motion.section>
        </motion.div>
      )}
    </AnimatePresence>
  )
}
