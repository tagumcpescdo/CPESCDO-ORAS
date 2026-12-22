export default class NotificationService {
  constructor(client, recipientType = 'client') {
    this.client = client
    this.recipientType = recipientType
  }

  list() {
    return this.client.request(`notifications/list.php?recipient_type=${this.recipientType}`, { redirectOnUnauthorized: false })
  }

  markRead(id) {
    return this.client.request(`notifications/read.php?recipient_type=${this.recipientType}`, { method: 'POST', body: { id }, csrf: true, redirectOnUnauthorized: false })
  }

  markAllRead() {
    return this.client.request(`notifications/read.php?recipient_type=${this.recipientType}`, { method: 'POST', body: { all: true }, csrf: true, redirectOnUnauthorized: false })
  }
}
