import { Component } from 'react'
import PropTypes from 'prop-types'

export default class ErrorBoundary extends Component {
  constructor(props) {
    super(props)
    this.state = { failed: false, error: null }
  }

  static getDerivedStateFromError(error) {
    return { failed: true, error }
  }

  componentDidCatch(error) {
    console.error('CPESCDO ORAS UI error:', error)
  }

  render() {
    if (this.state.failed) {
      return <main className="fatal-error" role="alert"><div aria-hidden="true">🌱</div><h1>We hit a little snag.</h1><p>Refresh the page to get back to your calendar.</p>{import.meta.env.DEV && this.state.error && <details className="fatal-error-details"><summary>Technical details</summary><pre>{this.state.error.message}</pre></details>}<button type="button" onClick={() => window.location.reload()}>Refresh</button></main>
    }
    return this.props.children
  }
}

ErrorBoundary.propTypes = { children: PropTypes.node.isRequired }
