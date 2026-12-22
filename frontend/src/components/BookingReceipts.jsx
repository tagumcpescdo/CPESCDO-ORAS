import { useEffect, useRef, useState } from 'react'
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion'
import { Download, Eye, FileText, LoaderCircle, X } from 'lucide-react'
import PropTypes from 'prop-types'
import { clientReceiptUrl, downloadAdminReceipt, downloadClientReceipt } from '../services/api.js'
import { PREVIEWABLE_IMAGE_MIME_TYPES } from '../utils/fileTypes.js'

function ReceiptCard({ receipt, isAdmin, onPreview }) {
  const [previewUrl, setPreviewUrl] = useState('')
  const [error, setError] = useState('')
  const isImage = PREVIEWABLE_IMAGE_MIME_TYPES.has(receipt.mime_type)
  const isPdf = receipt.mime_type === 'application/pdf'

  useEffect(() => {
    let active = true
    let objectUrl = ''
    setPreviewUrl('')
    setError('')
    const download = isAdmin ? downloadAdminReceipt : downloadClientReceipt
    download(receipt.id)
      .then((blob) => {
        objectUrl = URL.createObjectURL(blob)
        if (active) setPreviewUrl(objectUrl)
        else URL.revokeObjectURL(objectUrl)
      })
      .catch((failure) => { if (active) setError(failure.message) })
    return () => {
      active = false
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [isAdmin, receipt.id])

  return <article className="client-file-item receipt-reel">
    <div className="client-file-thumbnail receipt-reel-thumbnail">
      {previewUrl
        ? isImage
          ? <img className="client-file-image" src={previewUrl} alt="" />
          : isPdf
            ? <iframe className="client-file-pdf" title={`Preview of ${receipt.original_name}`} src={previewUrl} tabIndex={-1} />
            : <div className="client-file-preview-state">Preview unavailable for this image format. Download it to view.</div>
        : <div className={`client-file-preview-state${error ? ' has-error' : ''}`} role={error ? 'alert' : 'status'}>{error || <><LoaderCircle size={16} className="files-loading-icon" /> Loading receipt…</>}</div>}
      <span className="receipt-reel-name" title={receipt.original_name}>{receipt.original_name}</span>
      {previewUrl && (isImage || isPdf) && <button className="client-file-open-preview" type="button" onClick={(event) => onPreview({ receipt, previewUrl, trigger: event.currentTarget })} aria-label={`Open full preview of ${receipt.original_name}`}>
        <span className="receipt-reel-preview-label"><Eye size={14} /> Preview</span>
      </button>}
      <a className="receipt-reel-download" href={previewUrl || clientReceiptUrl(receipt.id)} download={receipt.original_name} aria-label={`Download ${receipt.original_name}`} title={`Download ${receipt.original_name}`}>
        <Download size={16} />
      </a>
    </div>
  </article>
}

ReceiptCard.propTypes = {
  isAdmin: PropTypes.bool.isRequired,
  onPreview: PropTypes.func.isRequired,
  receipt: PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    original_name: PropTypes.string.isRequired,
    mime_type: PropTypes.string.isRequired,
    size_bytes: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    receipt_type: PropTypes.oneOf(['schedule', 'payment']),
  }).isRequired,
}

export default function BookingReceipts({ receipts, isAdmin = false }) {
  const [selected, setSelected] = useState(null)
  const dialogRef = useRef(null)
  const closeButtonRef = useRef(null)
  const reduceMotion = useReducedMotion()

  useEffect(() => {
    if (!selected) return undefined

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    closeButtonRef.current?.focus()
    const onKeyDown = (event) => {
      if (event.key === 'Escape') {
        setSelected(null)
        return
      }
      if (event.key !== 'Tab') return
      const focusable = dialogRef.current?.querySelectorAll('a[href], button:not([disabled])')
      if (!focusable?.length) return
      const first = focusable[0]
      const last = focusable[focusable.length - 1]
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => {
      window.removeEventListener('keydown', onKeyDown)
      document.body.style.overflow = previousOverflow
      selected.trigger?.focus()
    }
  }, [selected])

  if (!receipts?.length) return null
  const groups = [
    { type: 'payment', receipts: receipts.filter((receipt) => receipt.receipt_type === 'payment') },
    { type: 'schedule', receipts: receipts.filter((receipt) => receipt.receipt_type !== 'payment') },
  ].filter((group) => group.receipts.length > 0)

  return <>{groups.map((group) => {
    const isPayment = group.type === 'payment'
    const title = isPayment ? 'Payment receipt' : 'Schedule receipt'
    return <section className="booking-receipts-card" aria-label={`${title} files`} key={group.type}>
      <div className="client-files-heading">
        <span className="client-files-icon"><FileText size={17} /></span>
        <div><h3>{title}</h3><p>{isPayment ? (isAdmin ? 'Proof submitted by the client' : 'Your submitted payment proof') : (isAdmin ? 'Receipt shared with the client' : 'Receipt from CPESCDO')}</p></div>
        <span className="client-files-count">{group.receipts.length}</span>
      </div>
      <div className="client-files-grid">{group.receipts.map((receipt) => <ReceiptCard key={receipt.id} receipt={receipt} isAdmin={isAdmin} onPreview={setSelected} />)}</div>
    </section>
  })}
    <AnimatePresence>
      {selected && <motion.div
        className="client-file-lightbox-backdrop"
        initial={{ opacity: 0 }}
        animate={{ opacity: 1 }}
        exit={{ opacity: 0 }}
        onMouseDown={(event) => event.target === event.currentTarget && setSelected(null)}
      >
        <motion.section
          ref={dialogRef}
          className="client-file-lightbox"
          role="dialog"
          aria-modal="true"
          aria-labelledby="receipt-preview-title"
          initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 18, scale: .97 }}
          animate={{ opacity: 1, y: 0, scale: 1 }}
          exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 12, scale: .98 }}
          transition={reduceMotion ? { duration: .01 } : { type: 'spring', stiffness: 280, damping: 27 }}
        >
          <header className="client-file-lightbox-head">
            <div className="client-file-lightbox-title"><span className="client-files-icon"><FileText size={17} /></span>            <div><h2 id="receipt-preview-title">{selected.receipt.original_name}</h2><p>{selected.receipt.receipt_type === 'payment' ? 'Payment receipt' : 'Schedule receipt'}</p></div></div>
            <div className="client-file-lightbox-actions">
              <a className="client-file-download" href={selected.previewUrl} download={selected.receipt.original_name}><Download size={15} /> Download</a>
              <button ref={closeButtonRef} className="modal-close" type="button" onClick={() => setSelected(null)} aria-label="Close receipt preview"><X size={19} /></button>
            </div>
          </header>
          <div className="client-file-lightbox-stage">
            {PREVIEWABLE_IMAGE_MIME_TYPES.has(selected.receipt.mime_type)
              ? <img className="client-file-full-image" src={selected.previewUrl} alt={`Receipt ${selected.receipt.original_name}`} />
              : <iframe className="client-file-full-pdf" title={`Receipt ${selected.receipt.original_name}`} src={selected.previewUrl} />}
          </div>
        </motion.section>
      </motion.div>}
    </AnimatePresence>
  </>
}

BookingReceipts.propTypes = {
  isAdmin: PropTypes.bool,
  receipts: PropTypes.arrayOf(PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    original_name: PropTypes.string.isRequired,
    mime_type: PropTypes.string.isRequired,
    size_bytes: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    receipt_type: PropTypes.oneOf(['schedule', 'payment']),
  })),
}
