import { describe, it, expect, beforeEach, afterEach } from 'vitest'
import { AxiosError, type InternalAxiosRequestConfig } from 'axios'
import api from '../api'

const originalLocation = window.location
const originalAdapter = api.defaults.adapter

function setLocation(pathname: string) {
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: { pathname, href: `http://localhost${pathname}` },
  })
}

describe('api 401 handling', () => {
  beforeEach(() => {
    localStorage.setItem('auth_token', 'stale-token')
    localStorage.setItem('auth_user', '{"id":"1","email":"a@b.c"}')

    // Every request, the token refresh included, is rejected as unauthenticated.
    api.defaults.adapter = (config: InternalAxiosRequestConfig) => {
      const response = { status: 401, statusText: 'Unauthorized', data: {}, headers: {}, config }
      return Promise.reject(
        new AxiosError('Unauthorized', 'ERR_BAD_REQUEST', config, null, response),
      )
    }
  })

  afterEach(() => {
    api.defaults.adapter = originalAdapter
    Object.defineProperty(window, 'location', { configurable: true, value: originalLocation })
    localStorage.clear()
  })

  it.each(['/setup', '/sign-in', '/forgot-password', '/reset-password/abc', '/accept-invite/abc'])(
    'does not reload the public page %s',
    async (pathname) => {
      setLocation(pathname)

      await expect(api.get('/api/applications/topologies/nodes')).rejects.toBeDefined()

      expect(window.location.href).toBe(`http://localhost${pathname}`)
      expect(localStorage.getItem('auth_token')).toBeNull()
    },
  )

  it('sends a signed-out user on a protected page to /sign-in', async () => {
    setLocation('/dashboard')

    await expect(api.get('/api/applications/topologies/nodes')).rejects.toBeDefined()

    expect(window.location.href).toBe('/sign-in')
    expect(localStorage.getItem('auth_token')).toBeNull()
  })
})
