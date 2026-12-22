import ApiClient from './ApiClient.js'

export default class AuthService {
  constructor(client = new ApiClient()) {
    this.client = client
  }

  async csrf() {
    const result = await this.client.request('auth/csrf.php')
    this.client.setCsrfToken(result.csrfToken)
    return result.csrfToken
  }

  async me() {
    const result = await this.client.request('auth/me.php', { redirectOnUnauthorized: false })
    this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async login(credentials) {
    if (!this.client.csrfToken) await this.csrf()
    const result = await this.client.request('auth/login.php', {
      method: 'POST',
      body: credentials,
      csrf: true,
      redirectOnUnauthorized: false,
    })
    this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async logout() {
    const result = await this.client.request('auth/logout.php', { method: 'POST', csrf: true })
    this.client.setCsrfToken('')
    return result
  }
}
