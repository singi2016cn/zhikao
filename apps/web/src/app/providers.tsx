'use client'

import { useEffect, useState, type ReactNode } from 'react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useAuth } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import FeedbackWidget from '../components/FeedbackWidget'

function Toaster() {
  const toast = useUi((s) => s.toast)
  const clearToast = useUi((s) => s.clearToast)
  if (!toast) return null
  const icon = toast.type === 'error' ? 'alert' : toast.type === 'info' ? 'info' : 'check'
  return (
    <div className={`toast toast-${toast.type}`} role="status" onClick={clearToast}>
      <Icon name={icon} size={16} />
      <span>{toast.message}</span>
    </div>
  )
}

export function Providers({ children }: { children: ReactNode }) {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: { staleTime: 10_000, refetchOnWindowFocus: false, retry: 1 },
        },
      }),
  )
  const hydrate = useUi((s) => s.hydrate)
  const theme = useUi((s) => s.theme)

  // 恢复本地登录态（zk-token → /auth/me），全站任意页面都可用 useUi((s) => s.user)
  useAuth()

  useEffect(() => {
    hydrate()
  }, [hydrate])

  useEffect(() => {
    if (typeof document !== 'undefined') document.documentElement.dataset.theme = theme
  }, [theme])

  return (
    <QueryClientProvider client={client}>
      {children}
      <FeedbackWidget />
      <Toaster />
    </QueryClientProvider>
  )
}
