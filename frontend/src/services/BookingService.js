import { ApiError } from './ApiClient.js'

export default class BookingService {
  constructor(client) {
    this.client = client
  }

  async create(booking, files, onProgress = () => {}) {
    return this.sendMultipart('bookings/create.php', booking, files, onProgress)
  }

  async updateDetails(id, purpose, companyName, files, onProgress = () => {}) {
    return this.sendMultipart('bookings/update.php', { id, purpose, company_name: companyName }, files, onProgress)
  }

  async submitPrebooking(id, confirmations, files, paymentReceipt, onProgress = () => {}) {
    const body = new FormData()
    body.append('id', id)
    body.append('confirmations', JSON.stringify(confirmations))
    for (const file of files) body.append('files[]', file, file.name)
    body.append('payment_receipt', paymentReceipt, paymentReceipt.name)
    return this.sendFormData('bookings/prebook-submit.php', body, onProgress)
  }

  sendMultipart(path, fields, files, onProgress) {
    const body = new FormData()
    for (const [key, value] of Object.entries(fields)) body.append(key, value)
    for (const file of files) body.append('files[]', file, file.name)
    return this.sendFormData(path, body, onProgress)
  }

  sendFormData(path, body, onProgress) {
    return new Promise((resolve, reject) => {
      const request = new XMLHttpRequest()
      request.open('POST', `${this.client.baseUrl}/${path}`)
      request.withCredentials = true
      request.setRequestHeader('Accept', 'application/json')
      if (!this.client.csrfToken) {
        reject(new Error('A security token is required. Refresh and try again.'))
        return
      }
      request.setRequestHeader('X-CSRF-Token', this.client.csrfToken)
      request.upload.addEventListener('progress', (event) => {
        if (event.lengthComputable) onProgress(Math.round((event.loaded / event.total) * 100))
      })
      request.addEventListener('error', () => reject(new Error('Unable to reach the scheduling service. Please try again.')))
      request.addEventListener('load', () => {
        let result
        try {
          result = JSON.parse(request.responseText)
        } catch {
          reject(new Error('The scheduling service returned an invalid response.'))
          return
        }
        if (request.status < 200 || request.status >= 300 || !result.success) {
          reject(new Error(result.message || 'The request could not be completed.'))
          return
        }
        onProgress(100)
        resolve(result.data)
      })
      request.send(body)
    })
  }

  async mine() {
    const bookings = await this.client.request('bookings/mine.php', { redirectOnUnauthorized: false })
    if (Array.isArray(bookings)) return bookings

    const responseShape = bookings && typeof bookings === 'object'
      ? Object.keys(bookings).join(', ') || 'empty object'
      : typeof bookings
    throw new ApiError(`The scheduling service returned an unexpected bookings response (received ${responseShape}).`)
  }

  cancel(id) {
    return this.client.request('bookings/cancel.php', { method: 'POST', body: { id }, csrf: true })
  }

  requests(status = 'pending') {
    return this.client.request(`admin/requests/list.php?status=${encodeURIComponent(status)}`)
  }

  requestDetail(id) {
    return this.client.request(`admin/requests/detail.php?id=${encodeURIComponent(id)}`)
  }

  approve(id, remark = '', receipt = null) {
    if (receipt) {
      const body = new FormData()
      body.append('id', id)
      body.append('remark', remark)
      body.append('receipt', receipt, receipt.name)
      return this.client.request('admin/requests/approve.php', { method: 'POST', body, csrf: true })
    }
    return this.client.request('admin/requests/approve.php', { method: 'POST', body: { id, remark }, csrf: true })
  }

  reject(id, remark) {
    return this.client.request('admin/requests/reject.php', { method: 'POST', body: { id, remark }, csrf: true })
  }

  requestAdditionalDetails(id, remark) {
    return this.client.request('admin/requests/request-details.php', { method: 'POST', body: { id, remark }, csrf: true })
  }

  prebook(id, signedNoc = null) {
    if (signedNoc) {
      const body = new FormData()
      body.append('id', id)
      body.append('signed_noc', signedNoc, signedNoc.name)
      return this.client.request('admin/requests/prebook.php', { method: 'POST', body, csrf: true })
    }
    return this.client.request('admin/requests/prebook.php', { method: 'POST', body: { id }, csrf: true })
  }

  generateRecruitmentNoc(id, employerName, scheduleDate) {
    return this.client.download('admin/requests/noc.php', {
      method: 'POST',
      body: {
        id,
        employer_name: employerName,
        schedule_date: scheduleDate,
        requirements_confirmed: true,
      },
      csrf: true,
    })
  }
}
