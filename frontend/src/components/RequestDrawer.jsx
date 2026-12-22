import { useEffect, useState } from 'react'
import { AnimatePresence, motion } from 'framer-motion'
import { CalendarDays, Check, Download, FileUp, Mail, MessageSquare, Phone, Trash2, X } from 'lucide-react'
import { format, parseISO } from 'date-fns'
import PropTypes from 'prop-types'
import { adminBookingService } from '../services/api.js'
import { formatBookingTimestamp, formatScheduleTime } from '../utils/scheduleFormatters.js'
import { getPrebookingPolicy, serviceRequiresPrebooking } from '../utils/serviceDivisions.js'
import { isSupportedReceiptFile, PREVIEWABLE_IMAGE_MIME_TYPES, RECEIPT_FILE_ACCEPT, RECEIPT_FILE_LABEL } from '../utils/fileTypes.js'
import ClientBookingFiles from './ClientBookingFiles.jsx'

export default function RequestDrawer({ request, initialAction, presentation = 'drawer', showReviewer = false, onClose, onReviewed }) {
  const [detail, setDetail] = useState(null)
  const [loading, setLoading] = useState(false)
  const [remark, setRemark] = useState('')
  const [receiptFile, setReceiptFile] = useState(null)
  const [receiptPreview, setReceiptPreview] = useState('')
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [savingAction, setSavingAction] = useState('')
  const [nocEmployer, setNocEmployer] = useState('')
  const [nocScheduleDate, setNocScheduleDate] = useState('')
  const [nocRequirementsVerified, setNocRequirementsVerified] = useState(false)
  const [nocGenerated, setNocGenerated] = useState(false)
  const [signedNocFile, setSignedNocFile] = useState(null)
  const [nocSaving, setNocSaving] = useState(false)
  const [nocMessage, setNocMessage] = useState('')
  const isCard = presentation === 'card'
  const requiresPrebooking = detail ? serviceRequiresPrebooking(detail.service_title) : true
  const prebookingPolicy = detail ? getPrebookingPolicy(detail.service_title) : null
  const isRecruitmentRequest = detail
    ? ['local recruitment activity', 'special recruitment activity'].includes(detail.service_title.trim().toLowerCase())
    : false

  useEffect(() => {
    if (!request) return undefined
    let active = true
    setLoading(true)
    setDetail(null)
    setRemark('')
    setReceiptFile(null)
    setError('')
    setNocEmployer('')
    setNocScheduleDate('')
    setNocRequirementsVerified(false)
    setNocGenerated(false)
    setSignedNocFile(null)
    setNocSaving(false)
    setNocMessage('')
    adminBookingService.requestDetail(request.id).then((row) => {
      if (active) {
        setDetail(row)
        setRemark(row.admin_remark || '')
        setNocEmployer(row.company_name || row.full_name || '')
        setNocScheduleDate(row.schedule_date || '')
      }
    }).catch((failure) => { if (active) setError(failure.message) }).finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [request])

  useEffect(() => {
    if (!receiptFile) {
      setReceiptPreview('')
      return undefined
    }
    const url = URL.createObjectURL(receiptFile)
    setReceiptPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [receiptFile])

  const selectReceipt = (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    setReceiptFile(null)
    if (!isSupportedReceiptFile(file)) {
      setError(`Choose a ${RECEIPT_FILE_LABEL.toLowerCase()} receipt.`)
      return
    }
    if (file.size > 5 * 1024 * 1024) {
      setError('The receipt must be no larger than 5 MB.')
      return
    }
    setError('')
    setReceiptFile(file)
  }

  const selectSignedNoc = (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    setSignedNocFile(null)
    if (!isSupportedReceiptFile(file)) {
      setError('Choose the signed NOC scan as a PDF or supported image.')
      return
    }
    if (file.size > 5 * 1024 * 1024) {
      setError('The signed NOC must be no larger than 5 MB.')
      return
    }
    setError('')
    setSignedNocFile(file)
  }

  const generateNoc = async (event) => {
    event.preventDefault()
    if (!detail || !nocRequirementsVerified) return
    setNocSaving(true)
    setError('')
    setNocMessage('')
    try {
      const blob = await adminBookingService.generateRecruitmentNoc(detail.id, nocEmployer, nocScheduleDate)
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      const activityCode = detail.service_title.trim().toLowerCase() === 'local recruitment activity' ? 'LRA' : 'SRA'
      link.href = url
      link.download = `CPESCDO-NOC-${activityCode}-${detail.id}.docx`
      document.body.appendChild(link)
      link.click()
      link.remove()
      window.setTimeout(() => URL.revokeObjectURL(url), 1000)
      setNocGenerated(true)
      setNocMessage('NOC downloaded. Add the department head’s e-signature, then upload the signed PDF or scan below.')
    } catch (failure) {
      setError(failure.message)
    } finally {
      setNocSaving(false)
    }
  }

  const review = async (action) => {
    if (!detail) return
    if (['reject', 'request-details'].includes(action) && !remark.trim()) return setError(action === 'reject' ? 'Add a remark before declining this request.' : 'Explain which details the client needs to provide.')
    setSaving(true)
    setSavingAction(action)
    setError('')
    try {
      const result = action === 'approve'
        ? await adminBookingService.approve(detail.id, remark.trim(), receiptFile)
        : action === 'reject'
          ? await adminBookingService.reject(detail.id, remark.trim())
          : action === 'request-details'
            ? await adminBookingService.requestAdditionalDetails(detail.id, remark.trim())
            : await adminBookingService.prebook(detail.id, isRecruitmentRequest ? signedNocFile : null)
      let updatedDetail = null
      if (action === 'prebook' && isRecruitmentRequest) {
        try {
          updatedDetail = await adminBookingService.requestDetail(detail.id)
        } catch (failure) {
          setError(`The NOC was issued, but booking details could not be refreshed: ${failure.message}`)
        }
      }
      onReviewed(action, result)
      if (result.email_sent === false) {
        setDetail((current) => ({ ...current, ...updatedDetail, approval_status: result.approval_status }))
        setError(`The request was updated and the signed NOC is available in the client account, but the client email could not be sent.${updatedDetail ? '' : ' Booking details could not be refreshed.'}`)
      } else {
        if (updatedDetail) setDetail((current) => ({ ...current, ...updatedDetail }))
        onClose()
      }
    } catch (failure) {
      setError(failure.message)
    } finally {
      setSaving(false)
      setSavingAction('')
    }
  }

  return <AnimatePresence>{request && <motion.div className={isCard ? 'request-review-card-backdrop' : 'drawer-backdrop'} initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onMouseDown={(event) => event.target === event.currentTarget && !saving && !nocSaving && onClose()}>
    <motion.aside className={isCard ? 'request-review-card' : 'request-drawer'} role="dialog" aria-modal="true" aria-labelledby="request-drawer-title" initial={isCard ? { opacity: 0, y: 20, scale: .97 } : { x: '100%' }} animate={isCard ? { opacity: 1, y: 0, scale: 1 } : { x: 0 }} exit={isCard ? { opacity: 0, y: 14, scale: .98 } : { x: '100%' }} transition={isCard ? { type: 'spring', stiffness: 300, damping: 27 } : { type: 'spring', stiffness: 280, damping: 30 }}>
      <header className="request-drawer-head"><div><span className="section-kicker">BOOKING REQUEST</span><h2 id="request-drawer-title">{detail?.full_name || request.full_name}</h2></div><button className="modal-close" type="button" disabled={saving || nocSaving} onClick={onClose} aria-label="Close request details"><X size={19} /></button></header>
      {loading ? <p className="notification-empty">Loading request details…</p> : detail && <>
        <div className="request-contact"><a href={`mailto:${detail.email}`}><Mail size={15} />{detail.email}</a><a href={`tel:${detail.phone}`}><Phone size={15} />{detail.phone}</a></div>
        <div className="request-detail-grid">
          <div><small>SERVICE</small><strong>{detail.service_title}</strong></div><div><small>MEETING TYPE</small><strong>{detail.meeting_type}</strong></div>
          <div><small>DATE</small><strong><CalendarDays size={14} />{format(parseISO(detail.schedule_date), 'MMM d, yyyy')}</strong></div>
          <div><small>TIME</small><strong>{formatScheduleTime(detail.start_time)} – {formatScheduleTime(detail.end_time)}</strong></div>
          {detail.company_name && <div><small>COMPANY / ORGANIZATION</small><strong>{detail.company_name}</strong></div>}
          <div><small>REQUESTED AT</small><strong>{formatBookingTimestamp(detail.created_at)}</strong></div>
          {detail.reviewed_at && <div><small>{detail.approval_status === 'approved' ? 'APPROVED AT' : 'DECLINED AT'}</small><strong>{formatBookingTimestamp(detail.reviewed_at)}</strong></div>}
          {showReviewer && detail.reviewed_at && detail.reviewer_full_name && <div><small>{detail.approval_status === 'approved' ? 'APPROVED BY' : 'DECLINED BY'}</small><strong>{detail.reviewer_full_name} (@{detail.reviewer_username})</strong></div>}
        </div>
        <section className="request-purpose"><h3>Purpose / notes</h3><p>{detail.purpose}</p></section>
        <ClientBookingFiles
          bookingId={Number(detail.id)}
          files={detail.files}
          receipts={requiresPrebooking ? detail.receipts : detail.receipts?.filter((receipt) => receipt.receipt_type !== 'payment')}
        />
        {detail.approval_status === 'pending' && <>
          {initialAction === 'rejected' && <p className="request-review-intent">You chose to decline this request. Add a remark, then confirm below.</p>}
          {isRecruitmentRequest && <section className="request-noc-generator">
            <h3>Generate the {detail.service_title.trim().toLowerCase() === 'local recruitment activity' ? 'LRA' : 'SRA'} NOC</h3>
            <p>Review the original request documents first. The A4 Word document follows the matching LRA or SRA reference and uses the supplied CPESCDO letterhead.</p>
            <form onSubmit={generateNoc}>
              <label className="form-field">Employer / recruitment agency
                <input maxLength="150" required disabled={nocSaving || saving} value={nocEmployer} onChange={(event) => { setNocEmployer(event.target.value); setNocGenerated(false); setSignedNocFile(null); setNocMessage('') }} />
              </label>
              <label className="form-field">Scheduled activity date
                <input type="date" required disabled={nocSaving || saving} value={nocScheduleDate} onChange={(event) => { setNocScheduleDate(event.target.value); setNocGenerated(false); setSignedNocFile(null); setNocMessage('') }} />
              </label>
              <label className="request-noc-confirmation">
                <input type="checkbox" disabled={nocSaving || saving} checked={nocRequirementsVerified} onChange={(event) => { setNocRequirementsVerified(event.target.checked); setNocGenerated(false); setSignedNocFile(null); setNocMessage('') }} />
                <span>I have reviewed the original request and confirmed its required documents are complete.</span>
              </label>
              <button type="submit" className="request-noc-button" disabled={saving || nocSaving || !nocRequirementsVerified || !nocEmployer.trim() || !nocScheduleDate}>
                <Download size={15} />{nocSaving ? 'Generating…' : 'Download editable NOC (.docx)'}
              </button>
              {nocGenerated && <div className="request-noc-upload">
                <label htmlFor="request-signed-noc-file"><FileUp size={16} /><span><strong>Upload signed NOC</strong><small>Required to issue · scanned PDF or image · up to 5 MB</small></span><input id="request-signed-noc-file" type="file" accept={RECEIPT_FILE_ACCEPT} disabled={saving || nocSaving} onChange={selectSignedNoc} /></label>
                {signedNocFile && <div className="request-noc-selected"><span><strong title={signedNocFile.name}>{signedNocFile.name}</strong><small>{(signedNocFile.size / (1024 * 1024)).toFixed(2)} MB · will be emailed and added to the client’s booking</small></span><button type="button" disabled={saving} onClick={() => setSignedNocFile(null)} aria-label="Remove signed NOC"><Trash2 size={15} /></button></div>}
              </div>}
            </form>
            {nocMessage && <p className="request-noc-success" role="status">{nocMessage}</p>}
          </section>}
          {requiresPrebooking && <section className="request-prebook-requirements">
            <h3>{prebookingPolicy ? 'Required after the NOC' : 'Pre-booking requirements'}</h3>
            <ul>{(prebookingPolicy?.requirements || detail.service_requirements || []).map((requirement) => <li key={requirement}>{requirement}</li>)}</ul>
            <p><strong>Accounting receipt instructions:</strong> {prebookingPolicy?.paymentInstructions || detail.service_payment_instructions}</p>
            {prebookingPolicy && <p>Upload the department-head-signed NOC, then issue it with the action below. The client receives the signed copy by email and in their booking account.</p>}
          </section>}
          <label className="form-field request-remark">Admin message <span className="optional">(required to decline or request details)</span><textarea rows="3" maxLength="2000" value={remark} onChange={(event) => setRemark(event.target.value)} placeholder="Explain what information or documents the client needs to provide." /></label>
        </>}
        {error && <p className="form-error" role="alert">{error}</p>}
        {detail.approval_status === 'pending' && <div className="request-review-actions">
          <button type="button" disabled={saving || nocSaving} onClick={() => review('reject')} className="request-reject-button"><X size={15} />{savingAction === 'reject' ? 'Saving…' : 'Decline'}</button>
          <button type="button" disabled={saving || nocSaving} onClick={() => review('request-details')} className="request-pending-button"><MessageSquare size={15} />{savingAction === 'request-details' ? 'Saving…' : 'Request details'}</button>
          {requiresPrebooking
            ? <button type="button" disabled={saving || nocSaving || !(prebookingPolicy || (detail.service_requirements?.length && detail.service_payment_instructions)) || (isRecruitmentRequest && (!nocGenerated || !signedNocFile))} onClick={() => review('prebook')} className="request-prebook-button"><Check size={15} />{savingAction === 'prebook' ? 'Issuing NOC…' : 'Issue NOC · request documents'}</button>
            : <button type="button" disabled={saving || nocSaving} onClick={() => review('approve')} className="request-approve-button"><Check size={15} />{savingAction === 'approve' ? 'Saving…' : 'Approve booking'}</button>}
        </div>}
        {detail.approval_status === 'prebooked' && requiresPrebooking && <>
          <section className="request-prebook-requirements">
            <h3>Post-NOC requirements</h3>
            <ul>{(detail.prebook_requirements || []).map((requirement) => <li key={requirement}>{requirement}</li>)}</ul>
            <p><strong>Accounting receipt:</strong> {detail.prebook_payment_instructions}</p>
            {detail.prebook_submitted_at
              ? <p className="request-prebook-submitted">Client submission received {formatBookingTimestamp(detail.prebook_submitted_at)}. Review the post-NOC documents and accounting receipt above.</p>
              : <p className="request-prebook-not-submitted">The client has not submitted their post-NOC documents and accounting receipt yet.</p>}
          </section>
          <label className="form-field request-remark">Admin remark <span className="optional">(required to decline)</span><textarea rows="3" maxLength="2000" value={remark} onChange={(event) => setRemark(event.target.value)} placeholder="Add a reason if you need to decline this request." /></label>
          <div className="request-receipt-upload">
            <label htmlFor="request-receipt-file"><FileUp size={16} /><span><strong>Schedule receipt</strong><small>Optional · {RECEIPT_FILE_LABEL} · up to 5 MB</small></span><input id="request-receipt-file" type="file" accept={RECEIPT_FILE_ACCEPT} onChange={selectReceipt} /></label>
            {receiptFile && <div className="request-receipt-selected">
              <div className="request-receipt-preview">
                {receiptFile.type === 'application/pdf'
                  ? <iframe title={`Preview of ${receiptFile.name}`} src={receiptPreview} />
                  : PREVIEWABLE_IMAGE_MIME_TYPES.has(receiptFile.type)
                    ? <img src={receiptPreview} alt={`Preview of ${receiptFile.name}`} />
                    : <span>Preview unavailable for this image format. It will still be attached.</span>}
              </div>
              <div className="request-receipt-file"><strong title={receiptFile.name}>{receiptFile.name}</strong><small>{(receiptFile.size / (1024 * 1024)).toFixed(2)} MB</small></div>
              <button type="button" className="request-receipt-remove" onClick={() => setReceiptFile(null)} aria-label="Remove receipt"><Trash2 size={15} /></button>
            </div>}
          </div>
          <div className="request-review-actions">
            <button type="button" disabled={saving} onClick={() => review('reject')} className="request-reject-button"><X size={15} />{savingAction === 'reject' ? 'Saving…' : 'Decline'}</button>
            <button type="button" disabled={saving || !detail.prebook_submitted_at || !detail.receipts?.some((receipt) => receipt.receipt_type === 'payment') || (detail.prebook_requirements?.length > 0 && (detail.files?.filter((file) => Boolean(file.is_prebook_submission)).length || 0) < detail.prebook_requirements.length)} onClick={() => review('approve')} className="request-approve-button"><Check size={15} />{savingAction === 'approve' ? 'Saving…' : 'Approve as booked'}</button>
          </div>
        </>}
        {detail.approval_status === 'prebooked' && !requiresPrebooking && <>
          <label className="form-field request-remark">Admin remark <span className="optional">(required to decline)</span><textarea rows="3" maxLength="2000" value={remark} onChange={(event) => setRemark(event.target.value)} placeholder="Add a reason if you need to decline this request." /></label>
          <div className="request-review-actions">
            <button type="button" disabled={saving} onClick={() => review('reject')} className="request-reject-button"><X size={15} />{savingAction === 'reject' ? 'Saving…' : 'Decline'}</button>
            <button type="button" disabled={saving} onClick={() => review('approve')} className="request-approve-button"><Check size={15} />{savingAction === 'approve' ? 'Saving…' : 'Approve booking'}</button>
          </div>
        </>}
      </>}
    </motion.aside>
  </motion.div>}</AnimatePresence>
}

RequestDrawer.propTypes = {
  request: PropTypes.object,
  initialAction: PropTypes.oneOf(['approved', 'rejected']),
  presentation: PropTypes.oneOf(['drawer', 'card']),
  showReviewer: PropTypes.bool,
  onClose: PropTypes.func.isRequired,
  onReviewed: PropTypes.func.isRequired,
}
