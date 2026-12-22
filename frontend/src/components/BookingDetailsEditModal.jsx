import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { Check, FileText, X } from 'lucide-react'
import PropTypes from 'prop-types'
import { bookingService, fileDownloadUrl } from '../services/api.js'
import FileDropzone from './FileDropzone.jsx'

export default function BookingDetailsEditModal({ booking, onClose, onUpdated }) {
  const [companyName, setCompanyName] = useState(booking.company_name || '')
  const [purpose, setPurpose] = useState(booking.purpose || '')
  const [files, setFiles] = useState([])
  const [fileError, setFileError] = useState('')
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [uploadProgress, setUploadProgress] = useState(0)
  const existingFiles = Array.isArray(booking.files) ? booking.files : []
  const remainingFileSlots = Math.max(0, 5 - existingFiles.length)

  useEffect(() => {
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => { document.body.style.overflow = previousOverflow }
  }, [])

  const submit = async (event) => {
    event.preventDefault()
    if (!purpose.trim()) {
      setError('Update the purpose or notes before sending your changes.')
      return
    }
    if (fileError) {
      setError(fileError)
      return
    }
    setSaving(true)
    setError('')
    try {
      await bookingService.updateDetails(booking.id, purpose.trim(), companyName.trim(), files, setUploadProgress)
      await onUpdated()
      onClose()
    } catch (failure) {
      setError(failure.message)
    } finally {
      setSaving(false)
      setUploadProgress(0)
    }
  }

  return createPortal(
    <AnimatePresence>
      <motion.div className="modal-backdrop booking-backdrop" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onMouseDown={(event) => event.target === event.currentTarget && !saving && onClose()}>
        <motion.section className="schedule-modal booking-modal booking-details-modal" role="dialog" aria-modal="true" aria-labelledby="booking-details-title" initial={{ opacity: 0, y: 22, scale: .97 }} animate={{ opacity: 1, y: 0, scale: 1 }} exit={{ opacity: 0, y: 14, scale: .98 }} transition={{ type: 'spring', stiffness: 300, damping: 27 }}>
          <div className="modal-head">
            <div><span className="section-kicker">ACTION NEEDED</span><h2 id="booking-details-title">Update your request<span className="heading-period">.</span></h2></div>
            <button className="modal-close" type="button" onClick={onClose} disabled={saving} aria-label="Close update form"><X size={19} /></button>
          </div>
          <div className="booking-details-request">
            <strong>Details requested by CPESCDO</strong>
            <p>{booking.admin_remark}</p>
          </div>
          <p className="booking-details-edit-hint">Update your company, purpose or notes, and add any requested documents. Your service, date, and meeting type will stay the same.</p>
          {existingFiles.length > 0 && <div className="booking-details-existing-files">
            <strong>Already attached</strong>
            {existingFiles.map((file) => <a key={file.id} href={fileDownloadUrl(file.id)} download={file.original_name}><FileText size={14} />{file.original_name}</a>)}
          </div>}
          <form onSubmit={submit}>
            <label className="form-field">Company / organization (if applicable)<input type="text" maxLength="255" value={companyName} onChange={(event) => setCompanyName(event.target.value)} placeholder="Enter your company or organization" /></label>
            <label className="form-field">Purpose / notes<textarea rows="4" maxLength="5000" value={purpose} onChange={(event) => setPurpose(event.target.value)} required /></label>
            {remainingFileSlots > 0
              ? <FileDropzone files={files} onChange={(nextFiles, message) => { setFiles(nextFiles); setFileError(message) }} error={fileError} disabled={saving} maxFiles={remainingFileSlots} />
              : <p className="booking-details-edit-hint">This request already has five attachments. Existing files will remain attached.</p>}
            {saving && files.length > 0 && <div className="upload-progress" role="status" aria-live="polite"><div><span>Uploading files</span><strong>{uploadProgress}%</strong></div><span className="upload-progress-track"><i style={{ width: `${uploadProgress}%` }} /></span></div>}
            {error && <p className="form-error" role="alert">{error}</p>}
            <p className="booking-pending-note">Your booking will remain pending while the office reviews your updated details.</p>
            <button className="save-button" type="submit" disabled={saving || Boolean(fileError)}>{saving ? 'Sending updates…' : <><Check size={17} /> Send updates</>}</button>
          </form>
        </motion.section>
      </motion.div>
    </AnimatePresence>,
    document.body,
  )
}

BookingDetailsEditModal.propTypes = {
  booking: PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    company_name: PropTypes.string,
    purpose: PropTypes.string.isRequired,
    admin_remark: PropTypes.string.isRequired,
    files: PropTypes.arrayOf(PropTypes.shape({
      id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
      original_name: PropTypes.string.isRequired,
    })),
  }).isRequired,
  onClose: PropTypes.func.isRequired,
  onUpdated: PropTypes.func.isRequired,
}
