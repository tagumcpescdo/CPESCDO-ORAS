import { AnimatePresence, motion } from 'framer-motion'
import { CheckCircle2, XCircle, X } from 'lucide-react'
import PropTypes from 'prop-types'

export default function Toast({ toast, onClose }) {
  return (
    <AnimatePresence>
      {toast && (
        <motion.div className={`toast ${toast.kind || 'success'}`} role="status" initial={{ opacity: 0, y: 18, scale: 0.94 }} animate={{ opacity: 1, y: 0, scale: 1 }} exit={{ opacity: 0, y: 12 }}>
          {toast.kind === 'error' ? <XCircle size={19} /> : <CheckCircle2 size={19} />}
          <span>{toast.message}</span>
          <button type="button" className="toast-close" aria-label="Dismiss notification" onClick={onClose}><X size={16} /></button>
        </motion.div>
      )}
    </AnimatePresence>
  )
}

Toast.propTypes = {
  toast: PropTypes.shape({ kind: PropTypes.string, message: PropTypes.string }),
  onClose: PropTypes.func.isRequired,
}
