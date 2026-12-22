export default class ClientAuthService {
  constructor(client) {
    this.client = client
  }

  async csrf() {
    const result = await this.client.request('auth/client/csrf.php')
    this.client.setCsrfToken(result.csrfToken)
    return result.csrfToken
  }

  async me() {
    const result = await this.client.request('auth/client/me.php', { redirectOnUnauthorized: false })
    this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async requestWithCsrf(path, body, method = 'POST') {
    const options = { method, body, csrf: true, redirectOnUnauthorized: false }
    await this.csrf()
    try {
      return await this.client.request(path, options)
    } catch (error) {
      if (error.status !== 403) throw error
      await this.csrf()
      return this.client.request(path, options)
    }
  }

  async login(credentials) {
    const result = await this.requestWithCsrf('auth/client/login.php', credentials)
    this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async googleLogin(fields) {
    const result = await this.requestWithCsrf('auth/client/google.php', fields)
    if (result.csrfToken) this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async verifyEmailCode(code) {
    const result = await this.requestWithCsrf('auth/client/verify-email-code.php', { code })
    this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async resendEmailCode() {
    return this.requestWithCsrf('auth/client/resend-email-code.php', {})
  }

  async register(fields) {
    const result = await this.requestWithCsrf('auth/client/register.php', fields)
    this.client.setCsrfToken(result.csrfToken)
    return result
  }

  async requestPasswordReset(email) {
    return this.requestWithCsrf('auth/client/password-reset/request.php', { email })
  }

  async resetPassword({ email, code, password, confirm_password }) {
    return this.requestWithCsrf('auth/client/password-reset/complete.php', { email, code, password, confirm_password })
  }

  async logout() {
    const result = await this.requestWithCsrf('auth/client/logout.php', {})
    this.client.setCsrfToken('')
    return result
  }
}
