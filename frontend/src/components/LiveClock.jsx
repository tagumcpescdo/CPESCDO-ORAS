import { Clock3 } from 'lucide-react'
import useLiveClock from '../hooks/useLiveClock.js'

export default function LiveClock() {
  const { date, time } = useLiveClock()

  return (
    <div className="live-clock" role="group" aria-label={`Current time in Tagum City: ${time}`}>
      <span className="live-clock-icon"><Clock3 size={17} /></span>
      <span className="live-clock-copy">
        <time className="live-clock-time" aria-live="off">{time}</time>
        <span className="live-clock-meta"><i />Tagum City · {date}</span>
      </span>
    </div>
  )
}
