'use client'

import { useState, type FormEvent } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { api, errMsg } from '../api'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Spinner } from '../components/ui'

type ResetResponse = { ok: boolean; message: string }

export default function ResetPassword() {
  const router = useRouter()
  const params = useSearchParams()
  const notify = useUi((s) => s.notify)

  const token = params.get('token') ?? ''
  const initialEmail = params.get('email') ?? ''

  const [email, setEmail] = useState(initialEmail)
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [done, setDone] = useState(false)

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    if (busy) return
    setError('')

    const mail = email.trim()
    if (!mail) return setError('请填写邮箱。')
    if (password.length < 6) return setError('新密码至少 6 位。')
    if (password !== confirm) return setError('两次输入的密码不一致。')

    setBusy(true)
    try {
      const res = await api<ResetResponse>('/auth/reset-password', {
        method: 'POST',
        body: { token, email: mail, password, password_confirmation: confirm },
      })
      setDone(true)
      notify(res.message || '密码已重置，请使用新密码登录', 'success')
      setTimeout(() => router.replace('/login'), 1200)
    } catch (err) {
      setError(errMsg(err))
      setBusy(false)
    }
  }

  if (!token) {
    return (
      <div className="unsub-page">
        <div className="unsub-card">
          <Link href="/" className="unsub-brand">
            <Icon name="book" size={18} />
            <span>知考 · 智能备考</span>
          </Link>
          <h1 className="unsub-title">重置链接无效</h1>
          <p className="unsub-desc">链接缺少重置令牌，请重新申请找回密码。</p>
          <div className="unsub-actions">
            <Link href="/forgot-password" className="btn btn-primary">
              重新申请
            </Link>
            <Link href="/login" className="btn btn-ghost">
              返回登录
            </Link>
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className="unsub-page">
      <div className="unsub-card">
        <Link href="/" className="unsub-brand">
          <Icon name="book" size={18} />
          <span>知考 · 智能备考</span>
        </Link>

        <h1 className="unsub-title">设置新密码</h1>
        <p className="unsub-desc">
          为你的知考账号设置一个新密码，重置后其他设备上的登录状态会自动失效。
        </p>

        {done ? (
          <>
            <div className="unsub-meta">
              <div>
                <span>状态</span>
                <strong>密码已重置，正在前往登录页…</strong>
              </div>
            </div>
            <div className="unsub-actions">
              <Link href="/login" className="btn btn-primary">
                立即登录
              </Link>
            </div>
          </>
        ) : (
          <form className="unsub-form" onSubmit={submit} noValidate>
            <label className="field">
              <span className="field-label">注册邮箱</span>
              <input
                className="input"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="name@example.com"
                autoComplete="email"
                inputMode="email"
              />
            </label>
            <label className="field">
              <span className="field-label">新密码</span>
              <input
                className="input"
                type="password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder="至少 6 位"
                autoComplete="new-password"
                autoFocus
              />
            </label>
            <label className="field">
              <span className="field-label">确认新密码</span>
              <input
                className="input"
                type="password"
                value={confirm}
                onChange={(e) => setConfirm(e.target.value)}
                placeholder="再输入一次新密码"
                autoComplete="new-password"
              />
            </label>
            {error && (
              <p className="unsub-error" role="alert">
                {error}
              </p>
            )}
            <div className="unsub-actions">
              <button type="submit" className="btn btn-primary" disabled={busy}>
                {busy ? <Spinner size={15} /> : <Icon name="check" size={15} />}
                {busy ? '正在保存…' : '确认重置密码'}
              </button>
            </div>
            <div className="auth-switch">
              链接失效了？
              <Link href="/forgot-password" className="link">
                重新申请
              </Link>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}
