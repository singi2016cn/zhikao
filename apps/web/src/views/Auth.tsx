'use client'

import { useEffect, useState, type FormEvent } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api, errMsg, getGuestId } from '../api'
import { useGuestSummary } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Spinner } from '../components/ui'
import type { AuthResponse } from '../types'

const BENEFITS = [
  { icon: 'clock', title: '做题历史长期保存', desc: '每一次作答、成绩与用时都留档，不会随浏览器清理而丢失' },
  { icon: 'target', title: '针对薄弱点动态组卷', desc: '系统按你的掌握程度和错题，持续生成只属于你的练习卷' },
  { icon: 'review', title: '错题本与复习排期', desc: '错题自动归档，间隔重复提醒你何时该复习哪个知识点' },
  { icon: 'layers', title: '换设备接着学', desc: '登录同一账号，手机和电脑上的进度保持一致' },
]

const DEMO_EMAIL = 'demo@zhikao.local'
const DEMO_PASSWORD = 'zhikao123456'

function safeNext(raw: string | null): string {
  if (!raw || !raw.startsWith('/') || raw.startsWith('//')) return '/center'
  return raw
}

export default function Auth({ mode }: { mode: 'login' | 'register' }) {
  const isLogin = mode === 'login'
  const router = useRouter()
  const searchParams = useSearchParams()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)
  const toggleTheme = useUi((s) => s.toggleTheme)
  const setAuth = useUi((s) => s.setAuth)
  const user = useUi((s) => s.user)
  const hydrated = useUi((s) => s.hydrated)

  const next = safeNext(searchParams?.get('next') ?? null)
  const nextQuery = next !== '/center' ? `?next=${encodeURIComponent(next)}` : ''

  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const summary = useGuestSummary(!user)
  const guestAttempts = summary.data?.attempts ?? 0
  const guestMistakes = summary.data?.mistakes ?? 0

  // 已登录时直接回到目标页
  useEffect(() => {
    if (hydrated && user) router.replace(next)
  }, [hydrated, user, next, router])

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    if (busy) return
    setError(null)

    const mail = email.trim()
    if (!mail) return setError('请填写邮箱。')
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) return setError('邮箱格式不正确，请检查后重试。')
    if (!password) return setError('请填写密码。')
    if (!isLogin) {
      if (password.length < 6) return setError('密码至少 6 位。')
      if (password !== confirm) return setError('两次输入的密码不一致。')
    }

    setBusy(true)
    try {
      const body = isLogin
        ? { email: mail, password, guest_id: getGuestId() }
        : { name: name.trim() || undefined, email: mail, password, password_confirmation: confirm, guest_id: getGuestId() }
      const res = await api<AuthResponse>(isLogin ? '/auth/login' : '/auth/register', { method: 'POST', body })
      setAuth(res.token, res.user)
      qc.clear()
      const merged = res.merged?.attempts ?? 0
      if (isLogin) {
        notify(merged > 0 ? `欢迎回来，已把本浏览器的 ${merged} 份作答记录合并到账号` : `欢迎回来，${res.user.name}`, 'success')
      } else {
        notify(merged > 0 ? `注册成功，已把本浏览器的 ${merged} 份作答记录合并到账号` : '注册成功，开始你的备考吧', 'success')
      }
      router.replace(next)
    } catch (err) {
      setError(errMsg(err))
      setBusy(false)
    }
  }

  const fillDemo = () => {
    setEmail(DEMO_EMAIL)
    setPassword(DEMO_PASSWORD)
    setError(null)
  }

  return (
    <div className="auth-page">
      <header className="auth-top">
        <Link href="/" className="brand" title="返回首页">
          <span className="brand-seal">知</span>
          <span className="brand-text">
            <b>知考</b>
            <small>智能备考</small>
          </span>
        </Link>
        <div className="auth-top-actions">
          <Link href="/" className="landing-nav-link">
            <Icon name="arrowLeft" size={14} /> 返回首页
          </Link>
          <button className="icon-btn" onClick={toggleTheme} aria-label="切换主题" title="切换浅色 / 深色">
            <Icon name="sun" size={17} className="theme-sun" />
            <Icon name="moon" size={17} className="theme-moon" />
          </button>
        </div>
      </header>

      <main className="auth-main">
        <section className="auth-intro">
          <div className="eyebrow">{isLogin ? '欢迎回来' : '创建账号'}</div>
          <h1 className="auth-title">
            {isLogin ? (
              <>
                登录后，接着<em>上次的进度</em>往下学。
              </>
            ) : (
              <>
                把每一次练习，<em>攒成自己的底子</em>。
              </>
            )}
          </h1>
          <p className="auth-lead">
            不登录也能直接体验，做题记录会保存在当前浏览器；登录后历史、错题本与掌握度跟着账号走，换一台设备也能接着学。
          </p>
          <ul className="auth-benefits">
            {BENEFITS.map((b) => (
              <li key={b.title} className="auth-benefit">
                <span className="auth-benefit-icon">
                  <Icon name={b.icon} size={17} />
                </span>
                <div>
                  <b>{b.title}</b>
                  <span>{b.desc}</span>
                </div>
              </li>
            ))}
          </ul>
        </section>

        <section className="auth-card card">
          <div className="auth-card-head">
            <h2>{isLogin ? '登录' : '注册'}</h2>
            <span>
              {isLogin ? '还没有账号？' : '已有账号？'}
              <Link href={`${isLogin ? '/register' : '/login'}${nextQuery}`} className="link">
                {isLogin ? '免费注册' : '去登录'}
              </Link>
            </span>
          </div>

          {guestAttempts > 0 && (
            <div className="auth-merge-note">
              <Icon name="sparkles" size={15} />
              <span>
                检测到本浏览器有 <b>{guestAttempts}</b> 份作答记录{guestMistakes > 0 ? `、${guestMistakes} 道待攻克错题` : ''}，
                {isLogin ? '登录' : '注册'}后将自动合并到你的账号。
              </span>
            </div>
          )}

          <form className="auth-form" onSubmit={submit} noValidate>
            {!isLogin && (
              <label className="field">
                <span className="field-label">昵称（可选）</span>
                <input
                  className="input"
                  type="text"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="怎么称呼你？留空则用邮箱前缀"
                  autoComplete="nickname"
                  maxLength={40}
                />
              </label>
            )}
            <label className="field">
              <span className="field-label">邮箱</span>
              <input
                className="input"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="name@example.com"
                autoComplete="email"
                autoFocus
                inputMode="email"
              />
            </label>
            <label className="field">
              <span className="field-label">密码</span>
              <input
                className="input"
                type="password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder={isLogin ? '输入密码' : '至少 6 位'}
                autoComplete={isLogin ? 'current-password' : 'new-password'}
              />
            </label>
            {!isLogin && (
              <label className="field">
                <span className="field-label">确认密码</span>
                <input
                  className="input"
                  type="password"
                  value={confirm}
                  onChange={(e) => setConfirm(e.target.value)}
                  placeholder="再输入一次密码"
                  autoComplete="new-password"
                />
              </label>
            )}

            {error && (
              <p className="auth-error" role="alert">
                <Icon name="alert" size={15} /> {error}
              </p>
            )}

            <button type="submit" className="btn btn-primary btn-lg btn-block auth-submit" disabled={busy}>
              {busy ? <Spinner size={16} /> : <Icon name={isLogin ? 'arrowRight' : 'check'} size={16} />}
              {busy ? (isLogin ? '正在登录…' : '正在注册…') : isLogin ? '登录' : '注册并开始学习'}
            </button>
          </form>

          <div className="auth-switch">
            {isLogin ? (
              <>
                第一次来？<Link href={`/register${nextQuery}`} className="link">创建一个账号</Link>，或先以游客身份试用。
              </>
            ) : (
              <>注册后可在任意设备登录同一账号，接着你的学习进度。</>
            )}
          </div>

          <div className="auth-guest">
            <Link href="/center" className="link">
              <Icon name="arrowRight" size={13} /> 先以游客身份体验
            </Link>
            <span>记录只保存在本浏览器</span>
          </div>

          {isLogin && (
            <div className="auth-demo">
              <div className="auth-demo-row">
                <b>想先看看完整的学习记录？</b>
                <button type="button" className="link" onClick={fillDemo}>
                  填入演示账号
                </button>
              </div>
              <div className="auth-demo-creds">
                <code>{DEMO_EMAIL}</code>
                <span>/</span>
                <code>{DEMO_PASSWORD}</code>
              </div>
              <small>演示账号里有 4 份作答、掌握度与错题本；登录时会把你在这个浏览器里的游客进度一并合并进去。</small>
            </div>
          )}
        </section>
      </main>

      <footer className="auth-foot">考试、题库与 AI 模型由管理后台统一维护，题目按你的掌握程度动态生成。</footer>
    </div>
  )
}
