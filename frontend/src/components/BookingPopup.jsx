import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { CalendarDays, Check, ChevronDown, Clock3, X } from 'lucide-react'
import { format, parseISO } from 'date-fns'
import PropTypes from 'prop-types'
import { api, bookingService } from '../services/api.js'
import { isRecruitmentServiceTitle, isTemporarilyUnavailableServiceTitle, normalizeServiceTitle } from '../utils/serviceRules.js'
import { getBookingServiceOptions } from '../utils/serviceDivisions.js'
import FileDropzone from './FileDropzone.jsx'

function getBookingServices(services, excludedServiceTitles, initialServiceId) {
  const excludedTitles = new Set(excludedServiceTitles.map(normalizeServiceTitle))
  const requestingAnotherService = excludedServiceTitles.length > 0
  const initialService = services.find((service) => String(service.id) === initialServiceId)
  const scopedServiceIds = initialService
    ? new Set((isRecruitmentServiceTitle(initialService.title)
      ? services.filter((service) => isRecruitmentServiceTitle(service.title))
      : [initialService]).map((service) => String(service.id)))
    : null
  return services.filter((service) =>
    !isTemporarilyUnavailableServiceTitle(service.title)
    && (!scopedServiceIds || scopedServiceIds.has(String(service.id)))
    && (!requestingAnotherService || isRecruitmentServiceTitle(service.title))
    && !excludedTitles.has(normalizeServiceTitle(service.title)))
}

const DOCUMENT_REQUIREMENTS = {
  'local recruitment activity': [{
    documents: [
      'Letter of Intent (LOI)',
      'Photocopy of BIR Form 2303',
      'Photocopy of Business Permit',
      'Complete Details of Job Vacancies',
    ],
  }],
  'special recruitment activity': [
    {
      employerType: 'Overseas employers',
      documents: [
        'Letter of Intent (LOI)',
        'Copy of the Latest Valid Company License',
        'Copy of Approved Job Order issued by DMW',
      ],
    },
  ],
}

const CAREER_ACTIVITIES = {
  'career-guidance': {
    title: 'Career Guidance (Grades 6, 10, and 12)',
    requirements: ['Total number of participants'],
    afterConfirmation: [
      'Download the CDSP DOLE attendance sheet.',
      'Distribute the Career Survey Form to participants.',
    ],
  },
  'work-immersion': {
    title: 'Work Immersion Deployment',
    requirements: ['Attach a photocopy of the Memorandum of Agreement (MOA)', 'Total number of participants'],
  },
  'labor-education': {
    title: 'Labor Education for Graduating Students',
    requirements: ['Total number of participants'],
    afterConfirmation: ['Download the CDSP DOLE attendance sheet.'],
  },
}

const CAREER_SURVEY_FOLDER = 'https://drive.google.com/drive/folders/1xMVNri0XLppVSCcWT7BTVfuS1o4PdRta?usp=sharing'
const RECRUITMENT_TYPES = ['overseas']

export default function BookingPopup({ dates, initialServiceId, initialCareerActivity, initialRecruitmentType, excludedServiceTitles, schedules, onClose, onChangeDates, onSubmitted }) {
  const [services, setServices] = useState([])
  const [meetingTypes, setMeetingTypes] = useState([])
  const [serviceId, setServiceId] = useState('')
  const [careerActivity, setCareerActivity] = useState(CAREER_ACTIVITIES[initialCareerActivity] ? initialCareerActivity : 'career-guidance')
  const [recruitmentType, setRecruitmentType] = useState(RECRUITMENT_TYPES.includes(initialRecruitmentType) ? initialRecruitmentType : '')
  const [participantCount, setParticipantCount] = useState('')
  const [adoptedSshs, setAdoptedSshs] = useState('')
  const [workImmersionHours, setWorkImmersionHours] = useState('')
  const [orientationDate, setOrientationDate] = useState('')
  const [meetingTypeId, setMeetingTypeId] = useState('')
  const [companyName, setCompanyName] = useState('')
  const [purpose, setPurpose] = useState('')
  const [files, setFiles] = useState([])
  const [fileError, setFileError] = useState('')
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [uploadProgress, setUploadProgress] = useState(0)
  const [completedDateKeys, setCompletedDateKeys] = useState([])
  const dateKeys = dates.map((date) => format(date, 'yyyy-MM-dd'))
  const dateKeySignature = dateKeys.join('|')
  const isMultiDate = dateKeys.length > 1
  const remainingDateKeys = dateKeys.filter((dateKey) => !completedDateKeys.includes(dateKey))
  const bookingServices = getBookingServices(services, excludedServiceTitles, initialServiceId)
  const bookingServiceOptions = getBookingServiceOptions(bookingServices)
  const selectedService = bookingServices.find((service) => String(service.id) === serviceId)
  const selectedServiceTitle = normalizeServiceTitle(selectedService?.title)
  const isSpecialRecruitmentService = selectedServiceTitle === 'special recruitment activity'
  const allDocumentRequirements = DOCUMENT_REQUIREMENTS[selectedServiceTitle] || []
  const documentRequirements = isSpecialRecruitmentService
    ? allDocumentRequirements.filter(({ employerType }) => RECRUITMENT_TYPES.includes(recruitmentType) && employerType?.toLowerCase().startsWith(recruitmentType))
    : allDocumentRequirements
  const isCareerService = normalizeServiceTitle(selectedService?.title) === 'career guidance'
  const selectedServiceOption = bookingServiceOptions.find((option) =>
    option.serviceId === serviceId
    && option.careerActivity === (isCareerService ? careerActivity : '')
    && option.recruitmentType === (isSpecialRecruitmentService ? recruitmentType : ''))
  const selectedCareerActivity = CAREER_ACTIVITIES[careerActivity] || CAREER_ACTIVITIES['career-guidance']
  const careerDetailsReady = !isCareerService || (
    Number.isInteger(Number(participantCount)) && Number(participantCount) > 0
    && (careerActivity !== 'work-immersion'
      || (adoptedSshs !== ''
        && (adoptedSshs !== 'yes' || ['320', '640'].includes(workImmersionHours))
        && orientationDate !== ''))
  )
  const recruitmentDetailsReady = !isSpecialRecruitmentService || RECRUITMENT_TYPES.includes(recruitmentType)
  const hasAvailability = isMultiDate || schedules.some((schedule) => schedule.status === 'available')
    || Boolean(excludedServiceTitles.length > 0 && bookingServices.length > 0)
  const lockDetails = completedDateKeys.length > 0

  useEffect(() => {
    if (dates.length === 0) return undefined
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => { document.body.style.overflow = previousOverflow }
  }, [dates.length > 0])

  useEffect(() => {
    if (!dateKeySignature) return
    let active = true
    setCompanyName('')
    setPurpose('')
    setFiles([])
    setParticipantCount('')
    setAdoptedSshs('')
    setWorkImmersionHours('')
    setOrientationDate('')
    setFileError('')
    setError('')
    setCompletedDateKeys([])
    Promise.all([api.services(), api.meetingTypes()])
      .then(([serviceRows, typeRows]) => {
        if (!active) return
        setServices(serviceRows)
        setMeetingTypes(typeRows)
        const allowedServices = getBookingServices(serviceRows, excludedServiceTitles, initialServiceId)
        const requestedService = allowedServices.find((service) => String(service.id) === initialServiceId)
        setServiceId(String(requestedService?.id || allowedServices[0]?.id || ''))
        setCareerActivity(CAREER_ACTIVITIES[initialCareerActivity] ? initialCareerActivity : 'career-guidance')
        setRecruitmentType(
          RECRUITMENT_TYPES.includes(initialRecruitmentType) || initialRecruitmentType === 'local'
            ? 'overseas'
            : normalizeServiceTitle(requestedService?.title) === 'special recruitment activity'
              ? 'overseas'
              : ''
        )
        setMeetingTypeId(String(typeRows[0]?.id || ''))
      })
      .catch((requestError) => { if (active) setError(requestError.message) })
    return () => { active = false }
  }, [dateKeySignature, initialServiceId, initialCareerActivity, initialRecruitmentType, excludedServiceTitles])

  const submit = async (event) => {
    event.preventDefault()
    const bookingPurpose = isCareerService
      ? [
          `Career service: ${selectedCareerActivity.title}`,
          `Total number of participants: ${participantCount}`,
          ...(careerActivity === 'work-immersion' ? [
            `School adopted the Strengthened Senior High School (SSHS) Work Immersion curriculum: ${adoptedSshs === 'yes' ? 'Yes' : 'No'}`,
            ...(adoptedSshs === 'yes' ? [`Work immersion hours: ${workImmersionHours}`] : []),
            `Preferred date for Work Immersion Orientation and PESLA: ${orientationDate}`,
          ] : []),
          `Client notes: ${purpose.trim()}`,
        ].join('\n')
      : isSpecialRecruitmentService
        ? [
            'Recruitment activity: Special Overseas Recruitment Activity (SRA)',
            `Client notes: ${purpose.trim()}`,
          ].join('\n')
        : purpose.trim()
    if (dateKeys.length === 0 || !hasAvailability || !bookingServices.some((service) => String(service.id) === serviceId) || !meetingTypeId || !purpose.trim() || !careerDetailsReady || !recruitmentDetailsReady) {
      setError('Choose an available office day, service, and meeting type, complete the required service details, and tell us what you need help with.')
      return
    }
    if (bookingPurpose.length > 5000) {
      setError('Purpose and service details cannot exceed 5,000 characters.')
      return
    }
    if (remainingDateKeys.length === 0) return
    setSaving(true)
    setError('')
    let sent = 0
    let failedDateKey = ''
    let failureMessage = ''
    try {
      for (const dateKey of remainingDateKeys) {
        try {
          await bookingService.create({
            service_id: serviceId,
            meeting_type_id: meetingTypeId,
            schedule_date: dateKey,
            start_time: '08:00:00',
            end_time: '17:00:00',
            company_name: companyName.trim(),
            purpose: bookingPurpose,
          }, files, setUploadProgress)
          setCompletedDateKeys((current) => [...current, dateKey])
          sent++
        } catch (requestError) {
          failedDateKey = dateKey
          failureMessage = requestError.message
          break
        }
      }

      const failed = remainingDateKeys.length - sent
      await onSubmitted({ sent, failed, total: remainingDateKeys.length })
      if (failedDateKey) {
        const failedLabel = format(parseISO(failedDateKey), 'EEEE, MMMM d')
        setError(`${sent} of ${remainingDateKeys.length} requests were sent. The request for ${failedLabel} and later dates were not sent: ${failureMessage} You can retry the remaining dates.`)
      } else {
        onClose()
      }
    } catch (requestError) {
      setError(requestError.message)
    } finally {
      setSaving(false)
      setUploadProgress(0)
    }
  }

  return createPortal(
    <AnimatePresence>
      {dates.length > 0 && <motion.div className="modal-backdrop booking-backdrop" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onMouseDown={(event) => event.target === event.currentTarget && !saving && onClose()}>
        <motion.section className="schedule-modal booking-modal" role="dialog" aria-modal="true" aria-labelledby="booking-title" initial={{ opacity: 0, y: 24, scale: .96 }} animate={{ opacity: 1, y: 0, scale: 1 }} exit={{ opacity: 0, y: 18, scale: .96 }} transition={{ type: 'spring', stiffness: 300, damping: 26 }}>
          <div className="modal-head"><div><span className="section-kicker">REQUEST AN APPOINTMENT</span><h2 id="booking-title">{excludedServiceTitles.length ? 'Request another service' : isMultiDate ? 'Request multiple dates' : 'Request a day'}<span className="heading-period">.</span></h2></div><button className="modal-close" type="button" onClick={onClose} disabled={saving} aria-label="Close booking"><X size={19} /></button></div>
          <div className="booking-slot-summary">
            <span><CalendarDays size={15} /><span>{dateKeys.map((dateKey) => format(parseISO(dateKey), isMultiDate ? 'EEE, MMM d' : 'EEEE, MMMM d, yyyy')).join(', ')}</span></span>
            <span><Clock3 size={15} /><span>Full office day · 8:00 AM–5:00 PM</span></span>
            {isMultiDate && <span className="booking-multi-date-note">{dates.length} separate requests; the same service and details will be used for each date.</span>}
            {lockDetails && <span className="booking-multi-date-note">{completedDateKeys.length} of {dateKeys.length} requests sent. Details are locked so remaining requests match.</span>}
          </div>
          {!excludedServiceTitles.length && !lockDetails && <button className="booking-date-selection-button" type="button" onClick={onChangeDates} disabled={saving}>
            <CalendarDays size={15} />{isMultiDate ? 'Change selected dates' : 'Select multiple dates'}
          </button>}
          <form onSubmit={submit}>
            <label className="form-field">Service<span className="select-wrap"><select value={selectedServiceOption?.value || ''} onChange={(event) => {
              const option = bookingServiceOptions.find((item) => item.value === event.target.value)
              if (!option) return
              setServiceId(option.serviceId)
              setCareerActivity(option.careerActivity || 'career-guidance')
              setRecruitmentType(option.recruitmentType)
              if (serviceRequiresPrebooking(services.find((service) => String(service.id) === option.serviceId)?.title)) {
                setFiles([])
                setFileError('')
              }
              setParticipantCount('')
              setAdoptedSshs('')
              setWorkImmersionHours('')
              setOrientationDate('')
            }} required disabled={saving || lockDetails}>
              <option value="" disabled>Select a service</option>
              {bookingServiceOptions.map((option) => <option value={option.value} key={option.value}>{option.label}</option>)}
            </select><ChevronDown size={16} /></span></label>
            {isCareerService && <section className="booking-requirements career-booking-requirements" aria-labelledby="career-requirements-title">
              <h3 id="career-requirements-title">Requirements before requesting</h3>
              <p>Prepare the following for your school’s appointment. You may attach the letter and supporting documents below.</p>
              <div className="career-letter-address">
                <strong>Letter of Intent, addressed to:</strong>
                <span>Hon. Rey T. Uy<br />City Mayor of Tagum<br />J.V. Ayala Avenue, Apokon, Tagum City</span>
                <strong>Thru:</strong>
                <span>Ms. Mae-Ann M. Ang<br />Career Guidance Department<br />City Public Employment Service and Capability Development Office</span>
              </div>
              <ol>
                {selectedCareerActivity.requirements.map((requirement) => <li key={requirement}>{requirement}</li>)}
                {selectedCareerActivity.afterConfirmation && <li>Upon confirmation of booking, the school shall:
                  <ol className="career-confirmation-steps">{selectedCareerActivity.afterConfirmation.map((instruction, index) => <li key={instruction}>{instruction}{careerActivity === 'career-guidance' && index === 1 && <> <a href={CAREER_SURVEY_FOLDER} target="_blank" rel="noopener noreferrer">Link to the forms</a></>}</li>)}</ol>
                </li>}
                {careerActivity === 'work-immersion' && <li>Indicate whether your school adopted the Strengthened Senior High School (SSHS) Work Immersion curriculum, the work immersion hours, and your preferred orientation date.</li>}
              </ol>
            </section>}
            {(documentRequirements.length > 0 || isSpecialRecruitmentService) && <section className="booking-requirements" aria-labelledby="booking-requirements-title">
              <h3 id="booking-requirements-title">{isSpecialRecruitmentService ? 'Required documents for this activity' : 'Required documents'}</h3>
              <p>Prepare these original documents for your request. You may attach them below.</p>
              {documentRequirements.map(({ employerType, documents }) => <div className="booking-requirement-group" key={employerType || 'default'}>
                {employerType && <h4>{employerType}</h4>}
                <ol>{documents.map((requirement) => <li key={requirement}>{requirement}</li>)}</ol>
              </div>)}
              <p>If the admin pre-books your request and sends the NOC, you will then submit the Mayor’s Permit and Accounting Office receipt. SRA also requires the applicable DMW permit or document.</p>
            </section>}
            {isCareerService && <>
              <label className="form-field">Total number of participants<input type="number" min="1" max="10000" step="1" value={participantCount} onChange={(event) => setParticipantCount(event.target.value)} placeholder="Enter the participant count" required disabled={saving || lockDetails} /></label>
              {careerActivity === 'work-immersion' && <>
                <label className="form-field">Has your school adopted the SSHS Work Immersion curriculum?<span className="select-wrap"><select value={adoptedSshs} onChange={(event) => { setAdoptedSshs(event.target.value); if (event.target.value !== 'yes') setWorkImmersionHours('') }} required disabled={saving || lockDetails}><option value="">Select yes or no</option><option value="yes">Yes</option><option value="no">No</option></select><ChevronDown size={16} /></span></label>
                {adoptedSshs === 'yes' && <label className="form-field">Number of work immersion hours<span className="select-wrap"><select value={workImmersionHours} onChange={(event) => setWorkImmersionHours(event.target.value)} required disabled={saving || lockDetails}><option value="">Select hours</option><option value="320">320 hours</option><option value="640">640 hours</option></select><ChevronDown size={16} /></span></label>}
                <label className="form-field">Preferred date for Work Immersion Orientation and PESLA<input type="date" value={orientationDate} onChange={(event) => setOrientationDate(event.target.value)} required disabled={saving || lockDetails} /></label>
              </>}
            </>}
            <label className="form-field">Meeting type<span className="select-wrap"><select value={meetingTypeId} onChange={(event) => setMeetingTypeId(event.target.value)} required disabled={saving || lockDetails}><option value="" disabled>Select a meeting type</option>{meetingTypes.map((type) => <option value={type.id} key={type.id}>{type.name}</option>)}</select><ChevronDown size={16} /></span></label>
            <label className="form-field">Company / organization (if applicable)<input type="text" maxLength="255" value={companyName} onChange={(event) => setCompanyName(event.target.value)} placeholder="Enter your company or organization" disabled={saving || lockDetails} /></label>
            <label className="form-field">Purpose / notes<textarea rows="3" maxLength={isCareerService ? 4500 : 5000} value={purpose} onChange={(event) => setPurpose(event.target.value)} placeholder="Briefly tell us what you would like help with." required disabled={saving || lockDetails} /></label>
            <FileDropzone files={files} onChange={(nextFiles, message) => { setFiles(nextFiles); setFileError(message) }} error={fileError} disabled={saving || lockDetails} />
            {saving && files.length > 0 && <div className="upload-progress" role="status" aria-live="polite"><div><span>Uploading files</span><strong>{uploadProgress}%</strong></div><span className="upload-progress-track"><i style={{ width: `${uploadProgress}%` }} /></span></div>}
            {error && <p className="form-error" role="alert">{error}</p>}
            <p className="booking-pending-note">{excludedServiceTitles.length ? 'This adds the other Local or Special Recruitment Activity request for the same day. Each service may be requested once.' : isMultiDate ? 'Each date is reviewed as its own booking request. You can choose different services for another request later.' : 'This request covers the full office day. Different services can be requested for the same day, and each requires office approval.'}</p>
            {excludedServiceTitles.length > 0 && bookingServices.length === 0 && <p className="form-error" role="status">No additional LRA or SRA service is available for this date.</p>}
            <button className="save-button" type="submit" disabled={saving || !hasAvailability || !bookingServices.length || !meetingTypes.length || remainingDateKeys.length === 0 || !careerDetailsReady || !recruitmentDetailsReady}>{saving ? isMultiDate ? 'Submitting requests…' : 'Submitting…' : <><Check size={17} /> {isMultiDate ? `Send ${remainingDateKeys.length} request${remainingDateKeys.length === 1 ? '' : 's'}` : 'Send appointment request'}</>}</button>
          </form>
        </motion.section>
      </motion.div>}
    </AnimatePresence>,
    document.body,
  )
}

BookingPopup.propTypes = {
  dates: PropTypes.arrayOf(PropTypes.instanceOf(Date)).isRequired,
  initialServiceId: PropTypes.string,
  initialCareerActivity: PropTypes.string,
  initialRecruitmentType: PropTypes.string,
  excludedServiceTitles: PropTypes.arrayOf(PropTypes.string).isRequired,
  schedules: PropTypes.arrayOf(PropTypes.shape({
    status: PropTypes.string.isRequired,
  })).isRequired,
  onClose: PropTypes.func.isRequired,
  onChangeDates: PropTypes.func.isRequired,
  onSubmitted: PropTypes.func.isRequired,
}
