/**
 * Returns the backend error message from an Axios error response, or the fallback when there is none.
 */
export function getApiErrorMessage(error: unknown, fallback: string): string {
  const message = (error as { response?: { data?: { message?: unknown } } })?.response?.data?.message

  return typeof message === 'string' && message.trim() !== '' ? message : fallback
}
