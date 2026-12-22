import { useEffect, useRef, useState } from 'react'
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion'
import { Download, Eye, FileText, LoaderCircle, X } from 'lucide-react'
import PropTypes from 'prop-types'
import { adminBookingService, downloadAdminFile, fileDownloadUrl, previewAdminDocx } from '../services/api.js'
import { PREVIEWABLE_IMAGE_MIME_TYPES } from '../utils/fileTypes.js'
import BookingReceipts from './BookingReceipts.jsx'

function ClientFilePreview({ file, onPreview }) {
  const [previewUrl, setPreviewUrl] = useState('')
  const [docxText, setDocxText] = useState('')
  const [docxLoaded, setDocxLoaded] = useState(false)
  const [error, setError] = useState('')
  const isDocx = file.original_name.toLowerCase().endsWith('.docx')
  const isImage = PREVIEWABLE_IMAGE_MIME_TYPES.has(file.mime_type)
  const isPdf = file.mime_type === 'application/pdf'
  const canPreview = isDocx || isPdf || isImage

  useEffect(() => {
    let active = true
    let objectUrl = ''
    setPreviewUrl('')
    setDocxText('')
    setDocxLoaded(false)
    setError('')
    const request = isDocx
      ? previewAdminDocx(file.id).then((result) => {
        if (active) {
          setDocxText(result.text)
          setDocxLoaded(true)
        }
      })
      : downloadAdminFile(file.id).then((blob) => {
        objectUrl = URL.createObjectURL(blob)
        if (active) setPreviewUrl(objectUrl)
        else URL.revokeObjectURL(objectUrl)
      })
    request
      .catch((failure) => { if (active) setError(failure.message) })
    return () => {
      active = false
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [file.id, isDocx])

  const ready = isDocx ? docxLoaded : Boolean(previewUrl)
  const previewContent = isDocx
    ? docxLoaded && docxText
      ? <pre className="client-file-docx" aria-hidden="true">{docxText}</pre>
      : <div className={`client-file-preview-state${error ? ' has-error' : ''}`} role={error ? 'alert' : 'status'}>{error || (docxLoaded ? 'This document has no previewable text.' : <><LoaderCircle size={16} className="files-loading-icon" /> Preparing document preview…</>)}</div>
    : isPdf && previewUrl
      ? <iframe className="client-file-pdf" title={`Preview of ${file.original_name}`} src={previewUrl} tabIndex={-1} />
      : isImage && previewUrl
        ? <img className="client-file-image" src={previewUrl} alt="" />
        : previewUrl
          ? <div className="client-file-preview-state">Preview is unavailable for this format. Download the file to open it.</div>
        : <div className={`client-file-preview-state${error ? ' has-error' : ''}`} role={error ? 'alert' : 'status'}>{error || <><LoaderCircle size={16} className="files-loading-icon" /> Loading file preview…</>}</div>

  return <article className="client-file-item">
    <div className="client-file-thumbnail">
      {previewContent}
      {ready && canPreview && <button className="client-file-open-preview" type="button" onClick={(event) => onPreview({ file, previewUrl, docxText, isDocx, trigger: event.currentTarget })} aria-label={`Open full preview of ${file.original_name}`}>
        <Eye size={16} /><span>Preview</span>
      </button>}
    </div>
    <div className="client-file-meta">
      <span className="client-file-name" title={file.original_name}>{file.original_name}</span>
      {Boolean(file.is_signed_noc) && <span className="client-file-official-badge">Official signed NOC</span>}
      <span className="client-file-size">{(Number(file.size_bytes) / (1024 * 1024)).toFixed(2)} MB</span>
    </div>
    <a className="client-file-download" href={previewUrl || fileDownloadUrl(file.id)} download={file.original_name} aria-label={`Download ${file.original_name}`}>
      <Download size={15} /> Download
    </a>
  </article>
}

ClientFilePreview.propTypes = {
  onPreview: PropTypes.func.isRequired,
  file: PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    original_name: PropTypes.string.isRequired,
    mime_type: PropTypes.string.isRequired,
    size_bytes: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
  }).isRequired,
}

export default function ClientBookingFiles({ bookingId, files: suppliedFiles, receipts: suppliedReceipts }) {
  const [files, setFiles] = useState([])
  const [receipts, setReceipts] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [selectedPreview, setSelectedPreview] = useState(null)
  const dialogRef = useRef(null)
  const closeButtonRef = useRef(null)
  const reduceMotion = useReducedMotion()

  useEffect(() => {
    let active = true
    setLoading(true)
    setError('')
    setFiles([])
    setReceipts([])
    if (Array.isArray(suppliedFiles) || Array.isArray(suppliedReceipts)) {
      setFiles(Array.isArray(suppliedFiles) ? suppliedFiles : [])
      setReceipts(Array.isArray(suppliedReceipts) ? suppliedReceipts : [])
      setLoading(false)
      return () => { active = false }
    }

    adminBookingService.requestDetail(bookingId)
      .then((detail) => {
        if (active) {
          setFiles(Array.isArray(detail.files) ? detail.files : [])
          setReceipts(Array.isArray(detail.receipts) ? detail.receipts : [])
        }
      })
      .catch((failure) => { if (active) setError(failure.message) })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [bookingId, suppliedFiles, suppliedReceipts])

  useEffect(() => {
    if (!selectedPreview) return undefined

    closeButtonRef.current?.focus()
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        event.stopPropagation()
        setSelectedPreview(null)
        return
      }
      if (event.key !== 'Tab') return

      const focusable = dialogRef.current?.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])')
      if (!focusable?.length) return
      const firstFocusable = focusable[0]
      const lastFocusable = focusable[focusable.length - 1]
      if (event.shiftKey && document.activeElement === firstFocusable) {
        event.preventDefault()
        lastFocusable.focus()
      } else if (!event.shiftKey && document.activeElement === lastFocusable) {
        event.preventDefault()
        firstFocusable.focus()
      }
    }

    window.addEventListener('keydown', handleKeyDown)
    return () => {
      window.removeEventListener('keydown', handleKeyDown)
      selectedPreview.trigger?.focus()
    }
  }, [selectedPreview])

  return <section className="client-files-card" aria-labelledby="client-files-title">
    <div className="client-files-heading">
      <span className="client-files-icon"><FileText size={17} /></span>
      <div><h3 id="client-files-title">Booking documents</h3><p>Request files, post-NOC submissions, and any signed NOC issued</p></div>
      {!loading && !error && <span className="client-files-count">{files.length}</span>}
    </div>
    {loading ? <p className="client-files-state" role="status"><LoaderCircle size={15} className="files-loading-icon" /> Loading files…</p>
      : error ? <p className="client-files-state client-files-error" role="alert">{error}</p>
        : files.length === 0 ? <p className="client-files-state">No files were attached to this request.</p>
          : <div className="client-files-grid">{files.map((file) => <ClientFilePreview file={file} key={file.id} onPreview={setSelectedPreview} />)}</div>}
    <BookingReceipts receipts={receipts} isAdmin />
    <AnimatePresence>
      {selectedPreview && <motion.div
        className="client-file-lightbox-backdrop"
        initial={{ opacity: 0 }}
        animate={{ opacity: 1 }}
        exit={{ opacity: 0 }}
        onMouseDown={(event) => event.target === event.currentTarget && setSelectedPreview(null)}
      >
        <motion.section
          ref={dialogRef}
          className="client-file-lightbox"
          role="dialog"
          aria-modal="true"
          aria-labelledby="client-file-lightbox-title"
          initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 18, scale: 0.97 }}
          animate={{ opacity: 1, y: 0, scale: 1 }}
          exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: 12, scale: 0.98 }}
          transition={reduceMotion ? { duration: 0.01 } : { type: 'spring', stiffness: 280, damping: 27 }}
        >
          <header className="client-file-lightbox-head">
            <div className="client-file-lightbox-title">
              <span className="client-files-icon"><FileText size={17} /></span>
              <div><h2 id="client-file-lightbox-title">{selectedPreview.file.original_name}</h2><p>File preview</p></div>
            </div>
            <div className="client-file-lightbox-actions">
              <a className="client-file-download" href={selectedPreview.previewUrl || fileDownloadUrl(selectedPreview.file.id)} download={selectedPreview.file.original_name}>
                <Download size={15} /> Download
              </a>
              <button ref={closeButtonRef} className="modal-close" type="button" onClick={() => setSelectedPreview(null)} aria-label="Close file preview"><X size={19} /></button>
            </div>
          </header>
          <div className="client-file-lightbox-stage">
            {selectedPreview.isDocx
              ? <pre className="client-file-docx-large">{selectedPreview.docxText || 'This document has no previewable text.'}</pre>
              : selectedPreview.file.mime_type === 'application/pdf'
                ? <iframe className="client-file-full-pdf" title={`Full preview of ${selectedPreview.file.original_name}`} src={selectedPreview.previewUrl} />
                : <img className="client-file-full-image" src={selectedPreview.previewUrl} alt={`Full preview of ${selectedPreview.file.original_name}`} />}
          </div>
        </motion.section>
      </motion.div>}
    </AnimatePresence>
  </section>
}

ClientBookingFiles.propTypes = {
  bookingId: PropTypes.number.isRequired,
  files: PropTypes.arrayOf(PropTypes.object),
  receipts: PropTypes.arrayOf(PropTypes.object),
}
