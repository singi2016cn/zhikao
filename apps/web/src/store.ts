'use client'

import { create } from 'zustand'
import type { AuthUser } from './types'

type Theme = 'light' | 'dark'

interface UiState {
  examId: number | null
  setExamId: (id: number | null) => void
  theme: Theme
  setTheme: (t: Theme) => void
  toggleTheme: () => void
  hydrated: boolean
  hydrate: () => void
  toast: { id: number; message: string; type: 'success' | 'error' | 'info' } | null
  notify: (message: string, type?: 'success' | 'error' | 'info') => void
  clearToast: () => void
  /** 登录态：token 持久化在 localStorage（zk-token），请求以 Bearer 发送；未登录即游客模式 */
  token: string | null
  user: AuthUser | null
  setAuth: (token: string, user: AuthUser) => void
  setUser: (user: AuthUser | null) => void
  clearAuth: () => void
}

function applyTheme(theme: Theme) {
  if (typeof document === 'undefined') return
  document.documentElement.dataset.theme = theme
}

function persist(key: string, value: string | null) {
  if (typeof window === 'undefined') return
  try {
    if (value === null) window.localStorage.removeItem(key)
    else window.localStorage.setItem(key, value)
  } catch {
    /* ignore quota / privacy mode */
  }
}

let toastTimer: number | undefined

export const useUi = create<UiState>((set, get) => ({
  examId: null,
  setExamId: (id) => {
    persist('zk-exam-id', id ? String(id) : null)
    set({ examId: id })
  },
  theme: 'light',
  setTheme: (theme) => {
    applyTheme(theme)
    persist('zk-theme', theme)
    set({ theme })
  },
  toggleTheme: () => {
    const next = get().theme === 'dark' ? 'light' : 'dark'
    get().setTheme(next)
  },
  hydrated: false,
  hydrate: () => {
    if (get().hydrated || typeof window === 'undefined') return
    let theme: Theme = 'light'
    let examId: number | null = null
    let token: string | null = null
    try {
      const t = window.localStorage.getItem('zk-theme')
      if (t === 'dark' || t === 'light') theme = t
      const e = Number(window.localStorage.getItem('zk-exam-id'))
      if (Number.isFinite(e) && e > 0) examId = e
      token = window.localStorage.getItem('zk-token') || null
    } catch {
      /* ignore */
    }
    applyTheme(theme)
    set({ theme, examId, token, hydrated: true })
  },
  toast: null,
  notify: (message, type = 'success') => {
    const id = Date.now()
    set({ toast: { id, message, type } })
    if (typeof window === 'undefined') return
    window.clearTimeout(toastTimer)
    toastTimer = window.setTimeout(() => {
      if (get().toast?.id === id) set({ toast: null })
    }, 3400)
  },
  clearToast: () => set({ toast: null }),
  token: null,
  user: null,
  setAuth: (token, user) => {
    persist('zk-token', token)
    set({ token, user })
  },
  setUser: (user) => set({ user }),
  clearAuth: () => {
    persist('zk-token', null)
    set({ token: null, user: null })
  },
}))
