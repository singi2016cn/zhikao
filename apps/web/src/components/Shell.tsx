'use client'

import { useEffect, useRef, useState, type ReactNode } from 'react'
import Link from 'next/link'
import { usePathname, useRouter } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api } from '../api'
import { useCurrentExam } from '../hooks'
import { useUi } from '../store'
import { Icon } from './Icon'

interface NavItem {
  href: string
  label: string
  icon: string
  match: (path: string) => boolean
}

const NAV: { title: string; items: NavItem[] }[] = [
  {
    title: '',
    items: [{ href: '/center', label: '个人中心', icon: 'home', match: (p) => p === '/center' }],
  },
  {
    title: '学习',
    items: [
      {
        href: '/center/study',
        label: '学习教材',
        icon: 'book',
        match: (p) => p.startsWith('/center/study'),
      },
      {
        href: '/center/mastery',
        label: '掌握地图',
        icon: 'map',
        match: (p) => p.startsWith('/center/mastery'),
      },
      {
        href: '/center/review',
        label: '间隔复习',
        icon: 'review',
        match: (p) => p.startsWith('/center/review'),
      },
    ],
  },
  {
    title: '训练',
    items: [
      {
        href: '/center/mock',
        label: '模拟考试',
        icon: 'papers',
        match: (p) => p.startsWith('/center/mock'),
      },
      {
        href: '/center/mistakes',
        label: '错题本',
        icon: 'mistakes',
        match: (p) => p.startsWith('/center/mistakes'),
      },
    ],
  },
]

const MOBILE_NAV: NavItem[] = [
  { href: '/center', label: '个人', icon: 'home', match: (p) => p === '/center' },
  {
    href: '/center/study',
    label: '学习',
    icon: 'book',
    match: (p) => p.startsWith('/center/study'),
  },
  {
    href: '/center/mock',
    label: '模考',
    icon: 'papers',
    match: (p) => p.startsWith('/center/mock'),
  },
  {
    href: '/center/mistakes',
    label: '错题',
    icon: 'mistakes',
    match: (p) => p.startsWith('/center/mistakes'),
  },
  {
    href: '/center/mastery',
    label: '地图',
    icon: 'map',
    match: (p) => p.startsWith('/center/mastery'),
  },
]

export default function Shell({ children }: { children: ReactNode }) {
  const pathname = usePathname() || '/center'
  const router = useRouter()
  const qc = useQueryClient()
  const { exams, exam, examId } = useCurrentExam()
  const theme = useUi((s) => s.theme)
  const toggleTheme = useUi((s) => s.toggleTheme)
  const setExamId = useUi((s) => s.setExamId)
  const user = useUi((s) => s.user)
  const notif = useUi((s) => s.notify)
  const clearAuth = useUi((s) => s.clearAuth)
  const [menuOpen, setMenuOpen] = useState(false)
  const menuRef = useRef<HTMLDivElement | null>(null)

  // 报告页绑定的是旧试卷，切换考试后回到个人中心
  useEffect(() => {
    if (pathname.startsWith('/center/report')) router.prefetch('/center')
  }, [pathname, router])

  // 路由变化时收起移动端账号菜单
  useEffect(() => {
    setMenuOpen(false)
  }, [pathname])

  useEffect(() => {
    if (!menuOpen) return
    const onDown = (e: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(e.target as Node)) setMenuOpen(false)
    }
    document.addEventListener('mousedown', onDown)
    return () => document.removeEventListener('mousedown', onDown)
  }, [menuOpen])

  const logout = async () => {
    try {
      await api('/auth/logout', { method: 'POST' })
    } catch {
      /* 即使请求失败也清掉本地登录态 */
    }
    clearAuth()
    setMenuOpen(false)
    qc.clear()
    notif('已退出登录，当前浏览器以游客身份继续使用', 'info')
    router.push('/')
  }

  const onExamChange = (value: string) => {
    setExamId(Number(value))
    if (pathname.startsWith('/center/report')) router.push('/center')
  }

  const loginHref = `/login?next=${encodeURIComponent(pathname)}`

  return (
    <div className="app">
      <aside className="sidebar">
        <Link href="/" className="brand" title="返回首页">
          <span className="brand-seal">知</span>
          <span className="brand-text">
            <b>知考</b>
            <small>个人中心</small>
          </span>
        </Link>

        <div className="exam-switch">
          <label htmlFor="exam-switch-select">当前考试</label>
          <div className="select-wrap">
            <select
              id="exam-switch-select"
              value={examId ?? ''}
              onChange={(e) => onExamChange(e.target.value)}
              disabled={exams.length === 0}
            >
              {exams.length === 0 && <option value="">暂无学习考试</option>}
              {exams.map((e) => (
                <option key={e.id} value={e.id}>
                  {e.name}
                </option>
              ))}
            </select>
            <Icon name="chevronDown" size={14} />
          </div>
          {exam && (
            <div className="exam-switch-meta">
              <span>
                {exam.chapters_count} 章 · {exam.kps_count} 个知识点
              </span>
              <span className="num">掌握度 {Math.round(exam.mastery_avg)}%</span>
            </div>
          )}
          <Link href="/#directory" className="exam-switch-add">
            <Icon name="plus" size={13} /> 添加想学的考试
          </Link>
        </div>

        <nav className="side-nav">
          {NAV.map((group) => (
            <div className="nav-group" key={group.title || 'top'}>
              {group.title && <div className="nav-title">{group.title}</div>}
              {group.items.map((item) => {
                const active = item.match(pathname)
                return (
                  <Link
                    key={item.href}
                    href={item.href}
                    className={`nav-item ${active ? 'active' : ''}`}
                  >
                    <Icon name={item.icon} size={17} />
                    <span>{item.label}</span>
                  </Link>
                )
              })}
            </div>
          ))}
        </nav>

        <div className="sidebar-foot">
          {user ? (
            <div className="side-user" title={`${user.name} · ${user.email}`}>
              <span className="side-user-avatar">{user.name.slice(0, 1).toUpperCase()}</span>
              <span className="side-user-text">
                <b>{user.name}</b>
                <small>{user.email}</small>
              </span>
              <Link
                href="/account"
                className="side-user-out"
                title="账号设置"
                aria-label="账号设置"
              >
                <Icon name="settings" size={15} />
              </Link>
              <button
                type="button"
                className="side-user-out"
                onClick={logout}
                title="退出登录"
                aria-label="退出登录"
              >
                <Icon name="arrowRight" size={15} />
              </button>
            </div>
          ) : (
            <div className="side-guest">
              <div className="side-guest-text">
                <b>游客模式</b>
                <span>进度仅保存在本浏览器</span>
              </div>
              <Link href={loginHref} className="btn btn-primary btn-sm btn-block">
                <Icon name="user" size={14} /> 登录 / 注册
              </Link>
            </div>
          )}
          <Link href="/" className="sidebar-home">
            <Icon name="arrowLeft" size={14} />
            <span>回到首页</span>
          </Link>
          <button
            className="theme-toggle"
            onClick={toggleTheme}
            aria-label="切换主题"
            title="切换浅色 / 深色"
          >
            <Icon name="sun" size={15} className="theme-sun" />
            <Icon name="moon" size={15} className="theme-moon" />
            <span>{theme === 'dark' ? '墨色夜读' : '宣纸日读'}</span>
          </button>
          <div className="sidebar-note">学而时习之，不亦说乎。</div>
        </div>
      </aside>

      <header className="mobile-top">
        <Link href="/" className="mobile-brand" title="返回首页">
          <span className="brand-seal sm">知</span>
          <b>知考</b>
        </Link>
        <select
          value={examId ?? ''}
          onChange={(e) => onExamChange(e.target.value)}
          disabled={exams.length === 0}
          aria-label="切换考试"
        >
          {exams.length === 0 && <option value="">暂无学习考试</option>}
          {exams.map((e) => (
            <option key={e.id} value={e.id}>
              {e.name}
            </option>
          ))}
        </select>
        <div className="mobile-user" ref={menuRef}>
          {user ? (
            <button
              type="button"
              className="mobile-user-btn"
              onClick={() => setMenuOpen((v) => !v)}
              aria-label="账号菜单"
              aria-expanded={menuOpen}
            >
              {user.name.slice(0, 1).toUpperCase()}
            </button>
          ) : (
            <Link
              href={loginHref}
              className="mobile-user-btn is-guest"
              aria-label="登录 / 注册"
              title="登录 / 注册"
            >
              <Icon name="user" size={16} />
            </Link>
          )}
          {menuOpen && user && (
            <div className="mobile-user-menu card">
              <div className="mobile-user-menu-head">
                <b>{user.name}</b>
                <small>{user.email}</small>
              </div>
              <Link
                href="/account"
                className="btn btn-ghost btn-sm btn-block"
                onClick={() => setMenuOpen(false)}
              >
                <Icon name="settings" size={14} /> 账号设置
              </Link>
              <button type="button" className="btn btn-ghost btn-sm btn-block" onClick={logout}>
                <Icon name="arrowRight" size={14} /> 退出登录
              </button>
            </div>
          )}
        </div>
        <button className="icon-btn" onClick={toggleTheme} aria-label="切换主题">
          <Icon name="sun" size={17} className="theme-sun" />
          <Icon name="moon" size={17} className="theme-moon" />
        </button>
      </header>

      <main className="main">{children}</main>

      <nav className="mobile-nav">
        {MOBILE_NAV.map((item) => {
          const active = item.match(pathname)
          return (
            <Link
              key={item.href}
              href={item.href}
              className={`mobile-nav-item ${active ? 'active' : ''}`}
            >
              <Icon name={item.icon} size={19} />
              <span>{item.label}</span>
            </Link>
          )
        })}
      </nav>
    </div>
  )
}
