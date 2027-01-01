import { useUi } from './store'

export class ApiError extends Error {
  code?: string
  status: number
  constructor(message: string, status: number, code?: string) {
    super(message)
    this.status = status
    this.code = code
  }
}

const GUEST_KEY = 'zk-guest-id'
let cachedGuestId: string | null = null

/**
 * 本浏览器的匿名访客标识（localStorage 持久化）。
 * 未登录时的学习记录按它归属在本机；登录 / 注册时随请求带给后端并合并到账号。
 */
export function getGuestId(): string {
  if (typeof window === 'undefined') return ''
  if (cachedGuestId) return cachedGuestId
  try {
    let id = window.localStorage.getItem(GUEST_KEY)
    if (!id || !/^[A-Za-z0-9\-_]{8,64}$/.test(id)) {
      id =
        typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
          ? crypto.randomUUID()
          : `g-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`
      window.localStorage.setItem(GUEST_KEY, id)
    }
    cachedGuestId = id
    return id
  } catch {
    return ''
  }
}

export async function api<T>(
  path: string,
  opts: { method?: string; body?: unknown } = {},
): Promise<T> {
  const method = opts.method ?? 'GET'
  const state = useUi.getState()
  const isForm = typeof FormData !== 'undefined' && opts.body instanceof FormData
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (opts.body !== undefined && !isForm) headers['Content-Type'] = 'application/json'
  const guestId = getGuestId()
  if (guestId) headers['X-Guest-Id'] = guestId
  const token =
    state.token ?? (typeof window !== 'undefined' ? window.localStorage.getItem('zk-token') : null)
  if (token) headers.Authorization = `Bearer ${token}`

  let res: Response
  try {
    res = await fetch(`/api${path}`, {
      method,
      headers,
      body:
        opts.body !== undefined
          ? isForm
            ? (opts.body as FormData)
            : JSON.stringify(opts.body)
          : undefined,
    })
  } catch {
    throw new ApiError(
      '无法连接后端服务，请确认 Laravel API（127.0.0.1:8000）已启动。',
      0,
      'network',
    )
  }

  // 登录态失效（token 被登出 / 过期）：清掉本地登录态，按游客身份继续，不阻塞当前页面
  if (res.status === 401 && token) {
    state.clearAuth()
  }

  const text = await res.text()
  type ErrorPayload = { message?: string; errors?: Record<string, string[]>; code?: string }
  let data: (T & ErrorPayload) | null = null
  try {
    data = text ? (JSON.parse(text) as T & ErrorPayload) : null
  } catch {
    data = null
  }
  if (!res.ok) {
    const message =
      data?.message ||
      (res.status === 422 && data?.errors
        ? Object.values(data.errors).flat().join('；')
        : `请求失败（${res.status}）`)
    throw new ApiError(message, res.status, data?.code)
  }
  return data as T
}

export const errMsg = (e: unknown) => (e instanceof Error ? e.message : '操作失败，请重试')
