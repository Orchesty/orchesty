import { describe, expect, it } from 'vitest'
import { getApiErrorMessage } from './apiError'

describe('getApiErrorMessage', () => {
  it('returns backend message', () => {
    const error = { response: { data: { message: "Topology with name 'a' already exists" } } }

    expect(getApiErrorMessage(error, 'Failed')).toBe("Topology with name 'a' already exists")
  })

  it('returns fallback without backend message', () => {
    expect(getApiErrorMessage(new Error('Network Error'), 'Failed')).toBe('Failed')
    expect(getApiErrorMessage({ response: { data: { message: '  ' } } }, 'Failed')).toBe('Failed')
    expect(getApiErrorMessage({ response: { data: { message: 42 } } }, 'Failed')).toBe('Failed')
    expect(getApiErrorMessage(null, 'Failed')).toBe('Failed')
  })
})
