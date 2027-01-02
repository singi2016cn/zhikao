'use client'

import { useState, type FormEvent } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Spinner } from '../components/ui'

type DeleteResponse = { ok: boolean; message: string }

export default function Account() {
  const router = useRouter()
  const qc = useQueryClient()
  const user = useUi((s) => s.user)
  const hydrated = useUi((s) => s.hydrated)
  const clearAuth = useUi((s) => s.clearAuth)
  const notify = useUi((s) => s.notify)

  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const remove = async (e: FormEvent) => {
    e.preventDefault()
    if (busy) return
    setError('')
    if (!password) return setError('请输入当前密码以确认注销。')
    if (
      !window.confirm(
        '确认永久注销账号？你的学习记录、错题、试卷与邮箱订阅都会被删除，且无法恢复。',
      )
    ) {
      return
    }

    setBusy(true)
    try {
      const res = await api<DeleteResponse>('/account', {
        method: 'DELETE',
        body: { password },
      })
      clearAuth()
      qc.clear()
      notify(res.message || '账号已注销', 'success')
      router.replace('/')
    } catch (err) {
      setError(errMsg(err))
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

        {!hydrated ? (
          <div className="unsub-state">
            <Spinner />
            <span>正在读取账号信息…</span>
          </div>
        ) : !user ? (
          <>
            <h1 className="unsub-title">请先登录</h1>
            <p className="unsub-desc">登录后才能查看账号信息或注销账号。</p>
            <div className="unsub-actions">
              <Link href="/login?next=%2Faccount" className="btn btn-primary">
                去登录
              </Link>
              <Link href="/" className="btn btn-ghost">
                回到首页
              </Link>
            </div>
          </>
        ) : (
          <>
            <h1 className="unsub-title">账号设置</h1>
            <div className="unsub-meta">
              <div>
                <span>昵称</span>
                <strong>{user.name}</strong>
              </div>
              <div>
                <span>邮箱</span>
                <strong>{user.email}</strong>
              </div>
            </div>

            <div className="account-danger">
              <div className="account-danger-title">
                <Icon name="alert" size={15} /> 注销账号
              </div>
              <p className="unsub-desc">
                注销后将永久删除该账号的学习记录、错题本、试卷与同邮箱的考试订阅，无法恢复。如果只是不想再收邮件，可在邮件底部直接退订。
              </p>
              <form className="unsub-form" onSubmit={remove} noValidate>
                <label className="field">
                  <span className="field-label">输入当前密码确认</span>
                  <input
                    className="input"
                    type="password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="当前登录密码"
                    autoComplete="current-password"
                  />
                </label>
                {error && (
                  <p className="unsub-error" role="alert">
                    {error}
                  </p>
                )}
                <div className="unsub-actions">
                  <button type="submit" className="btn btn-danger" disabled={busy}>
                    {busy ? <Spinner size={15} /> : <Icon name="trash" size={15} />}
                    {busy ? '正在注销…' : '永久注销账号'}
                  </button>
                </div>
              </form>
            </div>

            <div className="unsub-actions">
              <Link href="/center" className="btn btn-ghost">
                回到学习工作台
              </Link>
              <Link href="/forgot-password" className="btn btn-ghost">
                修改 / 找回密码
              </Link>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
