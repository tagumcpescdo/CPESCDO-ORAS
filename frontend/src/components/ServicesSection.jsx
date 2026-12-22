import { useEffect, useState } from 'react'
import { motion } from 'framer-motion'
import { ArrowRight, BriefcaseBusiness, ChevronDown } from 'lucide-react'
import { Link } from 'react-router-dom'
import PropTypes from 'prop-types'
import { api } from '../services/api.js'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'
import { isTemporarilyUnavailableServiceTitle, normalizeServiceTitle } from '../utils/serviceRules.js'
import { serviceDivisions } from '../utils/serviceDivisions.js'

export default function ServicesSection({ fullPage = false }) {
  const [services, setServices] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [selectedDivisionId, setSelectedDivisionId] = useState('')

  useEffect(() => {
    let active = true
    api.services()
      .then((rows) => { if (active) setServices(rows) })
      .catch((requestError) => { if (active) setError(requestError.message) })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [])

  const serviceByTitle = new Map(services
    .filter((service) => !isTemporarilyUnavailableServiceTitle(service.title))
    .map((service) => [normalizeServiceTitle(service.title), service]))
  const selectedDivision = serviceDivisions.find((division) => division.id === selectedDivisionId)
  const visibleDivisions = selectedDivision ? [selectedDivision] : serviceDivisions

  const selectDivision = (divisionId) => {
    setSelectedDivisionId(divisionId)
    window.requestAnimationFrame(() => {
      document.getElementById('what-we-offer')?.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        block: 'start',
      })
    })
  }

  return <>
    <section className={`services-section${fullPage ? ' services-page-content' : ''}`}>
      <div className="section-intro"><span className="section-eyebrow">SUPPORT FOR YOUR NEXT STEP</span><h2>Our services<span>.</span></h2><p>Choose a division to explore the support available to you.</p></div>
      {error && <p className="error-banner" role="alert">{error}</p>}
      {loading ? <div className="division-grid" aria-label="Loading divisions">{serviceDivisions.map((division) => <div className="division-card division-card-skeleton" key={division.id} />)}</div> : (
        <div className="division-grid">
          {serviceDivisions.map(({ id, title, description, image, icon: Icon, services: divisionServices }, index) => {
          return <motion.article className={`division-card${selectedDivisionId === id ? ' is-selected' : ''}`} key={id} initial={{ opacity: 0, y: 18 }} whileInView={{ opacity: 1, y: 0 }} viewport={{ once: true, amount: .15 }} transition={{ delay: index * .08 }}>
            <button
              className="division-card-cover"
              type="button"
              style={{ '--division-image': `url("${publicAssetUrl(image)}")` }}
              aria-label={`View ${title} services`}
              aria-pressed={selectedDivisionId === id}
              onClick={() => selectDivision(id)}
            >
              <span className="division-photo-frame" aria-hidden="true" />
              <span className="division-card-copy">
                <span className="division-card-icon"><Icon size={20} /></span>
                <span className="division-card-number">{String(index + 1).padStart(2, '0')}</span>
                <span className="division-card-title">{title}</span>
                <span className="division-card-description">{description}</span>
                <span className="division-card-action">Explore services<ChevronDown size={16} /></span>
              </span>
            </button>
          </motion.article>
          })}
        </div>
      )}
    </section>
    <section className="offers-section" id="what-we-offer" aria-live="polite">
      <div className="section-intro"><span className="section-eyebrow">FIND THE RIGHT SUPPORT</span><h2>What we offer<span>.</span></h2><p>{selectedDivision ? `Explore the services under ${selectedDivision.title}.` : 'Browse all available services, or choose a division above to narrow the list.'}</p></div>
      {selectedDivision && <div className="service-offerings-filter">
        <span>Showing <strong>{selectedDivision.title}</strong></span>
        <button type="button" onClick={() => setSelectedDivisionId('')}>View all services</button>
      </div>}
      {loading ? <div className="service-offerings-grid">{Array.from({ length: 3 }, (_, index) => <div className="service-offering-card service-offering-card-skeleton" key={index} />)}</div> : (
        <div className="service-offerings-categories">
          {visibleDivisions.map(({ id, title, icon: Icon, services: divisionServices }) => <section className="service-offerings-category" key={id} aria-labelledby={`offerings-${id}-title`}>
            <div className="service-offerings-heading">
              <span className="service-offerings-heading-icon"><Icon size={22} /></span>
              <div><small>{selectedDivision ? 'SELECTED DIVISION' : `DIVISION ${String(serviceDivisions.findIndex((division) => division.id === id) + 1).padStart(2, '0')}`}</small><h3 id={`offerings-${id}-title`}>{title}</h3></div>
              <span className="service-offerings-heading-count">{divisionServices.length} {divisionServices.length === 1 ? 'service' : 'services'}</span>
            </div>
            <div className="service-offerings-grid">
              {divisionServices.map(({ title: serviceTitle, serviceTitle: catalogueTitle, activity, recruitmentType, description: serviceDescription }, serviceIndex) => {
                const service = serviceByTitle.get(normalizeServiceTitle(catalogueTitle))
                const cardContent = <>
                  <span className="service-offering-card-icon"><BriefcaseBusiness size={19} /></span>
                  <span className="service-offering-card-number">{String(serviceIndex + 1).padStart(2, '0')}</span>
                  <strong>{serviceTitle}</strong>
                  <small>{serviceDescription}</small>
                  <span className="service-offering-card-link">{service ? 'Book this' : 'Unavailable'}<ArrowRight size={15} /></span>
                </>
                return service ? <Link
                  className="service-offering-card"
                  key={`${catalogueTitle}-${activity || recruitmentType || ''}`}
                  to={`/schedule?serviceId=${encodeURIComponent(service.id)}${activity ? `&careerActivity=${encodeURIComponent(activity)}` : ''}${recruitmentType ? `&recruitmentType=${encodeURIComponent(recruitmentType)}` : ''}`}
                >{cardContent}</Link> : <article className="service-offering-card is-unavailable" key={serviceTitle}>{cardContent}</article>
              })}
            </div>
          </section>)}
        </div>
      )}
    </section>
  </>
}

ServicesSection.propTypes = { fullPage: PropTypes.bool }
