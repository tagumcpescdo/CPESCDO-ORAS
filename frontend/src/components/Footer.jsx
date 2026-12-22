import { Globe2, Facebook, Mail, MapPin } from 'lucide-react'
import { Link } from 'react-router-dom'
import { publicAssetUrl } from '../utils/publicAssetUrl.js'

export default function Footer() {
  return (
    <footer className="public-footer">
      <div className="footer-inner">
        <div className="footer-brand">
          <Link className="logo-slot footer-logo" to="/" aria-label="CPESCDO home"><span className="brand-lockup"><img className="cpescdo-seal" src={publicAssetUrl('cpescdo-logo.png?v=3')} alt="CPESCDO seal" /><img className="city-seal" src={publicAssetUrl('tagum-city-seal.png')} alt="City of Tagum seal" /></span></Link>
          <p>Jobs and Skills Are the Key!</p>
        </div>
        <div className="footer-contact" aria-label="Contact details">
          <a href="https://tagumcity.gov.ph/cpescdo"><Globe2 size={17} /> tagumcity.gov.ph/cpescdo</a>
          <a href="https://www.facebook.com/CPESCDOTagum"><Facebook size={17} /> @PESCDOTagum</a>
          <a href="mailto:cpescdo@tagumcity.gov.ph"><Mail size={17} /> cpescdo@tagumcity.gov.ph</a>
          <span><MapPin size={17} /> Tagum City, Davao del Norte</span>
        </div>
        <div className="footer-bottom">
          <span>© {new Date().getFullYear()} CPESCDO · City Public Employment Service and Capability Development Office</span>
          <span className="footer-credit">@jemueluchiha</span>
        </div>
      </div>
    </footer>
  )
}
