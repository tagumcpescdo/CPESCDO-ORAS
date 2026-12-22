import Calendar from '../components/Calendar.jsx'
import Footer from '../components/Footer.jsx'
import Navbar from '../components/Navbar.jsx'

export default function SchedulePage() {
  return <div className="schedule-page"><Navbar /><Calendar isAdmin={false} /><Footer /></div>
}
