import ApiClient from './ApiClient.js'
import AuthService from './AuthService.js'
import ScheduleService from './ScheduleService.js'
import ClientAuthService from './ClientAuthService.js'
import BookingService from './BookingService.js'
import NotificationService from './NotificationService.js'

export const apiClient = new ApiClient()
apiClient.setUnauthorizedHandler(() => {
  const adminLoginPath = `${import.meta.env.BASE_URL}admin/login`
  if (typeof window !== 'undefined' && window.location.pathname !== adminLoginPath) {
    window.location.assign(adminLoginPath)
  }
})
export const scheduleService = new ScheduleService(apiClient)
export const authService = new AuthService(apiClient)
export const clientApiClient = new ApiClient()
export const clientAuthService = new ClientAuthService(clientApiClient)
export const bookingService = new BookingService(clientApiClient)
export const notificationService = new NotificationService(clientApiClient, 'client')
export const adminBookingService = new BookingService(apiClient)
export const adminUserService = {
  list: () => apiClient.request('admin/users/list.php'),
}
export const adminAccountService = {
  list: async () => (await apiClient.request('admin/accounts/list.php')).accounts,
  create: (account) => apiClient.request('admin/accounts/create.php', { method: 'POST', body: account, csrf: true }),
  update: (account) => apiClient.request('admin/accounts/update.php', { method: 'PUT', body: account, csrf: true }),
  remove: (id) => apiClient.request(`admin/accounts/delete.php?id=${encodeURIComponent(id)}`, { method: 'DELETE', csrf: true }),
}
export const adminNotificationService = new NotificationService(apiClient, 'admin')
export const fileDownloadUrl = (id) => `${clientApiClient.baseUrl}/files/download.php?id=${encodeURIComponent(id)}`
export const clientReceiptUrl = (id) => `${clientApiClient.baseUrl}/files/receipt.php?id=${encodeURIComponent(id)}`
export const downloadAdminFile = (id) => apiClient.download(`files/download.php?id=${encodeURIComponent(id)}`)
export const downloadAdminReceipt = (id) => apiClient.download(`files/receipt.php?id=${encodeURIComponent(id)}`)
export const downloadClientReceipt = (id) => clientApiClient.download(`files/receipt.php?id=${encodeURIComponent(id)}`)
export const previewAdminDocx = (id) => apiClient.request(`files/preview.php?id=${encodeURIComponent(id)}`)

export const api = {
  list: (month, isAdmin = false, serviceId = '') => scheduleService.list(month, isAdmin, serviceId),
  day: (date, isAdmin = false, serviceId = '') => scheduleService.day(date, isAdmin, serviceId),
  suggestions: (month, serviceId = '') => scheduleService.suggestions(month, serviceId),
  notifications: () => scheduleService.notifications(),
  services: () => apiClient.request('services/list.php'),
  meetingTypes: () => apiClient.request('meeting-types/list.php'),
  pendingCounts: (month) => apiClient.request(`admin/requests/counts.php?month=${encodeURIComponent(month)}`),
  create: (schedule) => scheduleService.create(schedule),
  update: (schedule) => scheduleService.update(schedule),
  remove: (id) => scheduleService.remove(id),
}
