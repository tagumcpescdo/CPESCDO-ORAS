import ApiClient from './ApiClient.js'
import ScheduleModel from './ScheduleModel.js'

export default class ScheduleService {
  constructor(client = new ApiClient()) {
    this.client = client
  }

  async list(month, isAdmin = false, serviceId = '') {
    const query = `month=${encodeURIComponent(month)}${isAdmin ? '' : `&public=1${serviceId ? `&serviceId=${encodeURIComponent(serviceId)}` : ''}`}`
    return ScheduleModel.collection(await this.client.request(`schedules/list.php?${query}`))
  }

  async day(date, isAdmin = false, serviceId = '') {
    const query = `date=${encodeURIComponent(date)}${isAdmin ? '' : `&public=1${serviceId ? `&serviceId=${encodeURIComponent(serviceId)}` : ''}`}`
    return ScheduleModel.collection(await this.client.request(`schedules/day.php?${query}`))
  }

  async suggestions(month, serviceId = '') {
    const queryParams = new URLSearchParams()
    if (month) queryParams.set('month', month)
    if (serviceId) queryParams.set('serviceId', serviceId)
    const queryString = queryParams.toString()
    const query = queryString ? `?${queryString}` : ''
    const rows = await this.client.request(`schedules/suggestions.php${query}`)
    return Array.isArray(rows) ? rows.map((row) => ({
      schedule_date: String(row.schedule_date || ''),
      free_slot_count: Number(row.free_slot_count || 0),
    })) : []
  }

  async notifications() {
    const rows = await this.client.request('schedules/notifications.php')
    return Array.isArray(rows) ? rows.map((row) => ({
      notification_key: String(row.notification_key || ''),
      schedule_date: String(row.schedule_date || ''),
      start_time: String(row.start_time || ''),
      end_time: String(row.end_time || ''),
      status: row.status === 'booked' ? 'booked' : 'available',
    })) : []
  }

  create(schedule) {
    return this.client.request('schedules/create.php', { method: 'POST', body: schedule, csrf: true })
  }

  update(schedule) {
    return this.client.request('schedules/update.php', { method: 'PUT', body: schedule, csrf: true })
  }

  remove(id) {
    return this.client.request(`schedules/delete.php?id=${encodeURIComponent(id)}`, { method: 'DELETE', csrf: true })
  }
}
