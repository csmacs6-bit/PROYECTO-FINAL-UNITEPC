export async function api(path, options = {}) {
  let session
  try { session = JSON.parse(localStorage.getItem('tm_auth_session')) } catch { session = null }
  let response
  let data
  const controller = new AbortController()
  const abort = () => controller.abort()
  const timeout = setTimeout(abort, 25000)
  options.signal?.addEventListener('abort', abort, { once: true })
  if (options.signal?.aborted) abort()
  try {
    response = await fetch(`/api${path}`, {
      ...options,
      signal: controller.signal,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(session?.token ? { Authorization: `Bearer ${session.token}` } : {}), ...options.headers },
      ...(options.body ? { body: JSON.stringify(options.body) } : {}),
    })
    if (response.status !== 204) data = await response.json().catch(error => {
      if (controller.signal.aborted) throw error
      return null
    })
  } catch {
    throw new Error(controller.signal.aborted ? 'La solicitud se canceló o tardó demasiado. Revisa tu conexión e intenta nuevamente.' : 'No se pudo conectar con el servidor. Comprueba tu conexión e intenta nuevamente.')
  } finally {
    clearTimeout(timeout)
    options.signal?.removeEventListener('abort', abort)
  }
  if (response.status === 204) return null
  if (!response.ok || !data) {
    if (response.status === 401) {
      localStorage.removeItem('tm_auth_session')
      if (window.location.pathname !== '/login') window.location.assign('/login')
    }
    const error = new Error(data?.message || 'No se pudo completar la solicitud al backend.')
    error.errors = data?.errors || {}
    error.status = response.status
    throw error
  }
  return data
}
