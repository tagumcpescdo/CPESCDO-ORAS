import { format, parseISO } from 'date-fns'
import { useEffect, useRef, useState } from 'react'
import PropTypes from 'prop-types'
import { ArrowUpRight, Sparkles } from 'lucide-react'

const CARD_WIDTH = 218
const ITEM_GAP = 10

export default function SuggestionMarquee({ suggestions, onSelect }) {
  const viewport = useRef(null)
  const drag = useRef(null)
  const [viewportWidth, setViewportWidth] = useState(() => window.innerWidth)

  useEffect(() => {
    const updateViewportWidth = () => setViewportWidth(window.innerWidth)
    window.addEventListener('resize', updateViewportWidth)
    return () => window.removeEventListener('resize', updateViewportWidth)
  }, [])

  if (!suggestions.length) {
    return <section className="suggestion-strip empty-suggestions"><div className="suggestion-heading"><Sparkles size={17} /> A little breathing room</div><p>No upcoming office days are available just yet. Check back soon!</p></section>
  }

  const uniqueSuggestions = Array.from(
    new Map(suggestions.map((item) => [item.schedule_date, item])).values(),
  )
  const shouldLoop = uniqueSuggestions.length * (CARD_WIDTH + ITEM_GAP) > viewportWidth

  const beginDrag = (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) return
    drag.current = {
      pointerId: event.pointerId,
      startX: event.clientX,
      startScroll: viewport.current.scrollLeft,
      moved: false,
    }
  }

  const moveDrag = (event) => {
    if (!drag.current || drag.current.pointerId !== event.pointerId) return
    const delta = drag.current.startX - event.clientX
    if (Math.abs(delta) > 5 && !drag.current.moved) {
      drag.current.moved = true
      event.currentTarget.setPointerCapture(event.pointerId)
      event.currentTarget.classList.add('is-dragging')
    }
    viewport.current.scrollLeft = drag.current.startScroll + delta
  }

  const endDrag = (event) => {
    if (!drag.current || drag.current.pointerId !== event.pointerId) return
    if (drag.current.moved) event.currentTarget.classList.remove('is-dragging')
    drag.current = null
    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId)
    }
  }

  const renderCards = (groupIndex) => uniqueSuggestions.map((item) => {
    const repeatedItem = groupIndex > 0
    const date = parseISO(item.schedule_date)
    return (
      <button
        type="button"
        className="suggestion-card"
        aria-hidden={repeatedItem || undefined}
        tabIndex={repeatedItem ? -1 : undefined}
        onClick={(event) => {
          onSelect(item.schedule_date)
        }}
        key={`${groupIndex}-${item.schedule_date}`}
      >
        <span className="suggestion-date">{format(date, 'EEE, MMM d')}</span>
        <span className="suggestion-free">Full office day open</span>
        <ArrowUpRight size={16} />
      </button>
    )
  })

  return (
    <section className="suggestion-strip" aria-label="Suggested available dates">
      <div className="suggestion-heading"><Sparkles size={17} /> Suggested dates <span>— find your next open office day</span></div>
      <div
        className="suggestion-viewport"
        ref={viewport}
        onPointerDown={beginDrag}
        onPointerMove={moveDrag}
        onPointerUp={endDrag}
        onPointerCancel={endDrag}
      >
        <div className={`suggestion-track${shouldLoop ? '' : ' is-static'}`}>
          {(shouldLoop ? [0, 1] : [0]).map((groupIndex) => (
            <div className="suggestion-group" aria-hidden={groupIndex === 1 || undefined} key={groupIndex}>
              {renderCards(groupIndex)}
            </div>
          ))}
        </div>
      </div>
    </section>
  )
}

SuggestionMarquee.propTypes = {
  suggestions: PropTypes.arrayOf(PropTypes.shape({
    schedule_date: PropTypes.string.isRequired,
    free_slot_count: PropTypes.number.isRequired,
  })).isRequired,
  onSelect: PropTypes.func.isRequired,
}
