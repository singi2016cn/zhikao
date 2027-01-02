'use client'

import { useState, type FormEvent } from 'react'
import Link from 'next/link'
import { api, errMsg } from '../api'
import { Icon } from '../components/Icon'
import { Spinner } from '../components/ui'

type ForgotResponse = { ok: boolean; message: string }

export default function ForgotPassword() {
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    if (busy) return
    setError('')
    const mail = email.trim()
    if (!mail) return setError('请填写注册时使用的邮箱。')
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) return setError('邮箱格式不正确，请检查后重试。')

    setBusy(true)
    try {
      const res = await api<ForgotResponse>('/auth/forgot-password', {
        method: 'POST',
        body: { email: mail },
      })
      setDone(res.message)
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="unsub-page">
      <div className="unsub-card">
        <Link href="/" className="unsub-brand">
          <Icon name="book" size={18} />
          <span>知考 · 智能备考</span>
        </Link>

        <h1 className="unsub-title">找回密码</h1>
        <p className="unsub-desc">
          输入注册时使用的邮箱，我们会发送一封包含重置链接的邮件，链接 60 分钟内有效。
        </p>

        {done ? (
          <>
            <div className="unsub-meta">
              <div>
                <span>提示</span>
                <strong>{done}</strong>
              </div>
            </div>
            <div className="unsub-actions">
              <Link href="/login" className="btn btn-primary">
                返回登录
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
                autoFocus
              />
            </label>
            {error && (
              <p className="unsub-error" role="alert">
                {error}
              </p>
            )}
            <div className="unsub-actions">
              <button type="submit" className="btn btn-primary" disabled={busy}>
                {busy ? <Spinner size={15} /> : <Icon name="mail" size={15} />}
                {busy ? '正在发送…' : '发送重置邮件'}
              </button>
            </div>
            <div className="auth-switch">
              想起密码了？
              <Link href="/login" className="link">
                去登录
              </Link>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}
