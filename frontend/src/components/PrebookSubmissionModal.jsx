import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { Check, CreditCard, FileUp, X } from 'lucide-react'
import PropTypes from 'prop-types'
import { bookingService } from '../services/api.js'
import { isSupportedReceiptFile, RECEIPT_FILE_ACCEPT, RECEIPT_FILE_LABEL } from '../utils/fileTypes.js'
import { serviceHasPostNocDocuments } from '../utils/serviceDivisions.js'
import FileDropzone from './FileDropzone.jsx'

export default function PrebookSubmissionModal({ booking, onClose, onSubmitted }) {
  const [confirmations, setConfirmations] = useState([])
  const [files, setFiles] = useState([])
  const [fileError, setFileError] = useState('')
  const [paymentReceipt, setPaymentReceipt] = useState(null)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [uploadProgress, setUploadProgress] = useState(0)
  const requirements = Array.isArray(booking.prebook_requirements) ? booking.prebook_requirements : []
  const existingFiles = Array.isArray(booking.files) ? booking.files : []
  const isPostNocRecruitment = serviceHasPostNocDocuments(booking.service_title)
  const postNocFiles = existingFiles.filter((file) => Boolean(file.is_prebook_submission))
  const submissionFiles = isPostNocRecruitment ? postNocFiles : existingFiles
  const remainingFileSlots = Math.max(0, 5 - submissionFiles.length)

  useEffect(() => {
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => { document.body.style.overflow = previousOverflow }
  }, [])

  const selectReceipt = (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    if (!isSupportedReceiptFile(file)) {
      setError(`Choose a ${RECEIPT_FILE_LABEL.toLowerCase()} payment receipt.`)
      return
    }
    if (file.size > 5 * 1024 * 1024) {
      setError('The payment receipt must be no larger than 5 MB.')
      return
    }
    setError('')
    setPaymentReceipt(file)
  }

  const toggleRequirement = (requirement) => {
    setConfirmations((current) => current.includes(requirement)
      ? current.filter((item) => item !== requirement)
      : [...current, requirement])
  }

  const submit = async (event) => {
    event.preventDefault()
    if (confirmations.length !== requirements.length) {
      setError('Confirm that you have met each listed service requirement.')
      return
    }
    if (fileError) {
      setError(fileError)
      return
    }
    if (submissionFiles.length + files.length < requirements.length) {
      setError('Attach at least one document for each service requirement.')
      return
    }
    if (!paymentReceipt) {
      setError('Upload your payment receipt before submitting.')
      return
    }
    setSaving(true)
    setError('')
    try {
      await bookingService.submitPrebooking(booking.id, confirmations, files, paymentReceipt, setUploadProgress)
      await onSubmitted()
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
        <motion.section className="schedule-modal booking-modal prebook-submission-modal" role="dialog" aria-modal="true" aria-labelledby="prebook-submission-title" initial={{ opacity: 0, y: 22, scale: .97 }} animate={{ opacity: 1, y: 0, scale: 1 }} exit={{ opacity: 0, y: 14, scale: .98 }} transition={{ type: 'spring', stiffness: 300, damping: 27 }}>
          <div className="modal-head">
            <div><span className="section-kicker">{isPostNocRecruitment ? 'NOC ISSUED · ACTION NEEDED' : 'PRE-BOOKED · ACTION NEEDED'}</span><h2 id="prebook-submission-title">{isPostNocRecruitment ? 'Submit your documents' : 'Complete your requirements'}<span className="heading-period">.</span></h2></div>
            <button className="modal-close" type="button" onClick={onClose} disabled={saving} aria-label="Close submission form"><X size={19} /></button>
          </div>
          <div className="prebook-payment-instructions"><strong><CreditCard size={16} />{isPostNocRecruitment ? ' Accounting receipt' : ' Payment instructions'}</strong><p>{booking.prebook_payment_instructions}</p></div>
          <form onSubmit={submit}>
            <fieldset className="prebook-requirement-list">
              <legend>Confirm each document requirement</legend>
              {requirements.map((requirement) => <label key={requirement}><input type="checkbox" checked={confirmations.includes(requirement)} onChange={() => toggleRequirement(requirement)} /><span>{requirement}</span></label>)}
            </fieldset>
            {isPostNocRecruitment && existingFiles.length > 0 && <p className="prebook-existing-docs">Documents attached before the NOC step do not count here. Upload at least {requirements.length} required post-NOC document{requirements.length === 1 ? '' : 's'}.</p>}
            {remainingFileSlots > 0
              ? <FileDropzone files={files} onChange={(nextFiles, message) => { setFiles(nextFiles); setFileError(message) }} error={fileError} disabled={saving} maxFiles={remainingFileSlots} />
              : <p className="prebook-existing-docs">The five-document limit has been reached. Remove an existing attachment from your original request or contact the office to submit the required post-NOC documents.</p>}
            <label className="prebook-payment-upload" htmlFor="prebook-payment-receipt">
              <FileUp size={17} /><span><strong>{isPostNocRecruitment ? 'Accounting payment receipt' : 'Payment receipt'}</strong><small>Required · {RECEIPT_FILE_LABEL} · up to 5 MB</small></span>
              <input id="prebook-payment-receipt" type="file" accept={RECEIPT_FILE_ACCEPT} disabled={saving} onChange={selectReceipt} />
            </label>
            {paymentReceipt && <div className="prebook-selected-receipt"><strong>{paymentReceipt.name}</strong><button type="button" disabled={saving} onClick={() => setPaymentReceipt(null)}>Remove</button></div>}
            {saving && <div className="upload-progress" role="status" aria-live="polite"><div><span>Sending documents</span><strong>{uploadProgress}%</strong></div><span className="upload-progress-track"><i style={{ width: `${uploadProgress}%` }} /></span></div>}
            {error && <p className="form-error" role="alert">{error}</p>}
            <p className="booking-pending-note">{isPostNocRecruitment ? 'Your signed NOC is attached to the issue email and available in your booking documents. Your appointment is not booked until CPESCDO reviews these documents and your accounting receipt.' : 'Your appointment is not booked until CPESCDO reviews your submission and approves it.'}</p>
            <button className="save-button" type="submit" disabled={saving || Boolean(fileError)}>{saving ? 'Sending for review…' : <><Check size={17} /> {isPostNocRecruitment ? 'Submit documents and receipt' : 'Submit requirements and payment'}</>}</button>
          </form>
        </motion.section>
      </motion.div>
    </AnimatePresence>,
    document.body,
  )
}

PrebookSubmissionModal.propTypes = {
  booking: PropTypes.shape({
    id: PropTypes.oneOfType([PropTypes.number, PropTypes.string]).isRequired,
    service_title: PropTypes.string,
    prebook_requirements: PropTypes.arrayOf(PropTypes.string),
    prebook_payment_instructions: PropTypes.string.isRequired,
    files: PropTypes.arrayOf(PropTypes.object),
  }).isRequired,
  onClose: PropTypes.func.isRequired,
  onSubmitted: PropTypes.func.isRequired,
}
