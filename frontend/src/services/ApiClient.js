export class ApiError extends Error {
  constructor(message, status = 0, data = null) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.data = data
  }
}

const defaultApiBase = import.meta.env.PROD
  ? import.meta.env.VITE_API_BASE_PROD || '/schedpro-api'
  : import.meta.env.VITE_API_BASE || '/api'

export default class ApiClient {
  constructor(baseUrl = defaultApiBase) {
    this.baseUrl = baseUrl.replace(/\/$/, '')
    this.csrfToken = ''
    this.unauthorizedHandler = null
  }

  setCsrfToken(token) {
    this.csrfToken = token || ''
  }

  setUnauthorizedHandler(handler) {
    this.unauthorizedHandler = handler
  }

  async request(path, { method = 'GET', body, csrf = false, redirectOnUnauthorized = true } = {}) {
    const headers = { Accept: 'application/json' }
    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData
    if (body !== undefined && !isFormData) headers['Content-Type'] = 'application/json'
    if (csrf) {
      if (!this.csrfToken) throw new ApiError('A security token is required. Refresh and try again.', 403)
      headers['X-CSRF-Token'] = this.csrfToken
    }

    let response
    try {
      response = await fetch(`${this.baseUrl}/${path.replace(/^\/+/, '')}`, {
        method,
        headers,
        credentials: 'include',
        ...(body !== undefined ? { body: isFormData ? body : JSON.stringify(body) } : {}),
      })
    } catch {
      throw new ApiError('Unable to reach the scheduling service. Please try again.')
    }

    let result
    try {
      result = await response.json()
    } catch {
      throw new ApiError('The scheduling service returned an invalid response.', response.status)
    }
    if (!response.ok || !result.success) {
      const error = new ApiError(result.message || 'The request could not be completed.', response.status, result.data)
      if (response.status === 401 && redirectOnUnauthorized && this.unauthorizedHandler) {
        this.unauthorizedHandler()
      }
      throw error
    }
    return result.data
  }

  async download(path, { method = 'GET', body, csrf = false } = {}) {
    const headers = { Accept: 'application/octet-stream' }
    if (body !== undefined) headers['Content-Type'] = 'application/json'
    if (csrf) {
      if (!this.csrfToken) throw new ApiError('A security token is required. Refresh and try again.', 403)
      headers['X-CSRF-Token'] = this.csrfToken
    }

    let response
    try {
      response = await fetch(`${this.baseUrl}/${path.replace(/^\/+/, '')}`, {
        method,
        headers,
        credentials: 'include',
        ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
      })
    } catch {
      throw new ApiError('Unable to reach the scheduling service. Please try again.')
    }

    if (!response.ok) {
      let message = 'The file could not be loaded.'
      try {
        const result = await response.json()
        if (typeof result.message === 'string') message = result.message
      } catch {
        // Keep the generic message when the server does not return the API envelope.
      }
      if (response.status === 401 && this.unauthorizedHandler) this.unauthorizedHandler()
      throw new ApiError(message, response.status)
    }

    const blob = await response.blob()
    if (blob.size === 0) throw new ApiError('This uploaded file is empty.', response.status)
    return blob
  }
}
