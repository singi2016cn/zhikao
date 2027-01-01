'use client'

import { useEffect, useState } from 'react'
import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { api, errMsg } from '../api'
import { Icon } from '../components/Icon'
import { Spinner } from '../components/ui'

type SubInfo = {
  email: string
  status: string
  exam_name: string
  directory_name: string
}

type SubResponse = { ok: boolean; message?: string; subscription: SubInfo }

export default function Unsubscribe() {
  const params = useSearchParams()
  const token = params.get('token') ?? ''

  const [info, setInfo] = useState<SubInfo | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [done, setDone] = useState(false)

  useEffect(() => {
    if (!token) {
      setLoading(false)
      setError('退订链接不完整，缺少令牌。')
      return
    }
    let cancelled = false
    api<SubResponse>(`/subscriptions/unsubscribe?token=${encodeURIComponent(token)}`)
      .then((res) => {
        if (!cancelled) setInfo(res.subscription)
      })
      .catch((e) => {
        if (!cancelled) setError(errMsg(e))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [token])

  const confirm = async () => {
    setSubmitting(true)
    setError('')
    try {
      const res = await api<SubResponse>('/subscriptions/unsubscribe', {
        method: 'POST',
        body: { token },
      })
      setInfo(res.subscription)
      setDone(true)
    } catch (e) {
      setError(errMsg(e))
    } finally {
      setSubmitting(false)
    }
  }

  const alreadyStopped = info?.status === 'unsubscribed'

  return (
    <div className="unsub-page">
      <div className="unsub-card">
        <Link href="/" className="unsub-brand">
          <Icon name="book" size={18} />
          <span>知考 · 智能备考</span>
        </Link>

        {loading ? (
          <div className="unsub-state">
            <Spinner />
            <span>正在读取订阅信息…</span>
          </div>
        ) : error && !info ? (
          <>
            <h1 className="unsub-title">退订链接无效</h1>
            <p className="unsub-desc">{error}</p>
            <div className="unsub-actions">
              <Link href="/" className="btn btn-primary">
                回到首页
              </Link>
            </div>
          </>
        ) : info ? (
          <>
            <h1 className="unsub-title">
              {done || alreadyStopped ? '已退订' : '确认退订考试提醒？'}
            </h1>
            <p className="unsub-desc">
              {done || alreadyStopped
                ? `已停止向 ${info.email} 发送「${info.exam_name}」的报名与考试提醒，之后不会再收到相关邮件。`
                : `退订后，${info.email} 将不再收到「${info.exam_name}」的报名提醒与考试最新信息。`}
            </p>
            <div className="unsub-meta">
              <div>
                <span>订阅邮箱</span>
                <strong>{info.email}</strong>
              </div>
              <div>
                <span>订阅考试</span>
                <strong>{info.exam_name}</strong>
              </div>
            </div>
            {error && <p className="unsub-error">{error}</p>}
            {done || alreadyStopped ? (
              <div className="unsub-actions">
                <Link href="/" className="btn btn-primary">
                  回到首页继续备考
                </Link>
              </div>
            ) : (
              <div className="unsub-actions">
                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={confirm}
                  disabled={submitting}
                >
                  {submitting ? '正在退订…' : '确认退订'}
                </button>
                <Link href="/" className="btn btn-ghost">
                  保留订阅，回首页
                </Link>
              </div>
            )}
          </>
        ) : null}
      </div>
    </div>
  )
}
