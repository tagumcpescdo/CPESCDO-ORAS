export default class ScheduleModel {
  constructor(data) {
    this.id = data.id == null ? null : Number(data.id)
    this.title = typeof data.title === 'string' ? data.title : ''
    this.description = typeof data.description === 'string' ? data.description : null
    this.type = typeof data.type === 'string' ? data.type : 'meeting'
    this.schedule_date = String(data.schedule_date || '')
    this.start_time = String(data.start_time || '')
    this.end_time = String(data.end_time || '')
    this.status = data.status === 'available' ? 'available' : 'booked'
    this.is_event = data.is_event === true
    this.created_at = data.created_at || null
    this.updated_at = data.updated_at || null
    this.source = data.source === 'client_booking' ? 'client_booking' : 'schedule'
    this.booking_status = typeof data.booking_status === 'string' ? data.booking_status : null
    this.client_name = typeof data.client_name === 'string' ? data.client_name : null
    this.client_email = typeof data.client_email === 'string' ? data.client_email : null
    this.meeting_type = typeof data.meeting_type === 'string' ? data.meeting_type : null
    this.service_title = typeof data.service_title === 'string' ? data.service_title : null
    this.is_owned_by_client = data.is_owned_by_client === true
    this.is_client_booking = data.is_client_booking === true
  }

  static fromApi(data) {
    return new ScheduleModel(data)
  }

  static collection(data) {
    return Array.isArray(data) ? data.map(ScheduleModel.fromApi) : []
  }
}
