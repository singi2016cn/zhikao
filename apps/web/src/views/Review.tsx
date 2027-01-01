'use client'

import { useMemo, useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useCurrentExam } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Empty, ErrorBox, LevelBadge, Loading, MasteryBar, Spinner } from '../components/ui'
import type { ReviewResponse } from '../types'

export default function Review() {
  const { exam, examId, isLoading: examLoading } = useCurrentExam()
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)
  const [busy, setBusy] = useState(false)
  const [selectedDay, setSelectedDay] = useState(0)

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['review', examId],
    queryFn: () => api<ReviewResponse>(`/exams/${examId}/review`),
    enabled: !!examId,
  })

  const due = data?.due ?? []
  const upcoming = data?.upcoming ?? []

  const stats = useMemo(() => {
    const overdue = due.filter((d) => (d.overdue_days ?? 0) > 0)
    const maxOverdue = due.reduce((m, d) => Math.max(m, d.overdue_days ?? 0), 0)
    const weekTotal = upcoming.reduce((s, u) => s + u.count, 0)
    return { overdueCount: overdue.length, maxOverdue, weekTotal }
  }, [due, upcoming])

  const maxUpcoming = Math.max(1, ...upcoming.map((u) => u.count))

  const startReview = async () => {
    if (!examId) return
    setBusy(true)
    try {
      const { paper } = await api<{ paper: { id: number } }>(`/exams/${examId}/papers`, {
        method: 'POST',
        body: { kind: 'review', source: 'hybrid' },
      })
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setBusy(false)
    }
  }

  if (examLoading) return <Loading />
  if (!exam || !examId) {
    return (
      <div className="page">
        <Empty
          icon="book"
          title="还没有添加想学习的考试"
          desc="去首页「考试分类」挑选想备考的考试，开始练习后系统会按遗忘曲线为你安排复习。"
        >
          <Link href="/#directory" className="btn btn-primary">
            <Icon name="search" size={15} /> 去添加考试
          </Link>
        </Empty>
      </div>
    )
  }

  const day = upcoming[Math.min(selectedDay, Math.max(0, upcoming.length - 1))]

  return (
    <div className="page">
      <div className="page-head">
        <div>
          <div className="eyebrow">{exam.name}</div>
          <h1 className="page-title">间隔复习</h1>
          <p className="page-sub">
            在知识点即将被遗忘时复习一次：答对就拉长间隔，答错会在 12 小时后重新到期。
          </p>
        </div>
        <div className="page-actions">
          <button
            className="btn btn-primary"
            onClick={startReview}
            disabled={busy || (data?.due_count ?? 0) === 0}
          >
            {busy ? <Spinner size={15} /> : <Icon name="review" size={15} />}
            {busy
              ? '正在组卷…'
              : data?.due_count
                ? `开始今日复习（${data.due_count}）`
                : '今日复习已清空'}
          </button>
        </div>
      </div>

      {isLoading ? (
        <Loading label="正在计算复习排期…" />
      ) : error ? (
        <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />
      ) : !data ? (
        <ErrorBox message="暂无复习数据" />
      ) : (
        <>
          <section className="stat-row">
            <div className="stat-card card">
              <span className="stat-label">今日待复习</span>
              <div className="stat-value num amber">{data.due_count}</div>
              <span className="stat-note">个知识点已到复习时间</span>
            </div>
            <div className="stat-card card">
              <span className="stat-label">已逾期</span>
              <div className="stat-value num rose">{stats.overdueCount}</div>
              <span className="stat-note">最长逾期 {stats.maxOverdue} 天</span>
            </div>
            <div className="stat-card card">
              <span className="stat-label">未来 7 天排期</span>
              <div className="stat-value num">{stats.weekTotal}</div>
              <span className="stat-note">个知识点将陆续到期</span>
            </div>
            <div className="stat-card card">
              <span className="stat-label">复习策略</span>
              <div className="stat-value strategy">1 · 3 · 7 · 15 · 30 天</div>
              <span className="stat-note">答对延长间隔，答错 12 小时后重来</span>
            </div>
          </section>

          <div className="review-layout">
            <section className="card card-pad">
              <div className="card-head">
                <div>
                  <h3 className="card-title">今日到期知识点</h3>
                  <p className="card-sub">
                    按「逾期时长 × 重要度 + 错题 + 掌握度」排序，优先复习排在前面的
                  </p>
                </div>
                {due.length > 0 && <span className="chip chip-warm">{due.length} 个</span>}
              </div>

              {due.length === 0 ? (
                <Empty
                  icon="award"
                  title="今日复习已清空"
                  desc="没有到期的知识点。可以去模拟考试或学习教材，提前巩固薄弱点。"
                >
                  <Link href="/center/mock" className="btn btn-primary">
                    <Icon name="papers" size={15} /> 去模拟考试
                  </Link>
                </Empty>
              ) : (
                <div className="due-list">
                  {due.map((item, i) => {
                    const overdue = item.overdue_days ?? 0
                    return (
                      <Link
                        href={`/center/mastery?kp=${item.kp_id}`}
                        className="due-item"
                        key={item.kp_id}
                      >
                        <span className="weak-rank num">{String(i + 1).padStart(2, '0')}</span>
                        <span className="due-main">
                          <span className="due-name">
                            {item.name}
                            <small>{item.chapter_name.replace(/^第\d+章\s*/, '')}</small>
                          </span>
                          <span className="due-reason">{item.reason}</span>
                          <MasteryBar value={item.mastery} level={item.level} />
                        </span>
                        <span className="due-side">
                          <span className={`pill ${overdue > 0 ? 'pill-rose' : 'pill-warm'}`}>
                            {overdue > 0 ? `逾期 ${overdue} 天` : '今日到期'}
                          </span>
                          <span className="due-pct num">{Math.round(item.mastery)}%</span>
                          <LevelBadge level={item.level} />
                        </span>
                      </Link>
                    )
                  })}
                </div>
              )}
            </section>

            <div className="review-side">
              <section className="card card-pad">
                <div className="card-head">
                  <div>
                    <h3 className="card-title">未来 7 天复习排期</h3>
                    <p className="card-sub">柱子越高，那天需要复习的知识点越多</p>
                  </div>
                </div>
                <div className="upcoming-chart">
                  {upcoming.map((u, i) => (
                    <button
                      key={u.date}
                      type="button"
                      className={`up-col ${i === selectedDay ? 'on' : ''}`}
                      onClick={() => setSelectedDay(i)}
                      title={`${u.label}：${u.count} 个知识点`}
                    >
                      <span className="up-count num">{u.count > 0 ? u.count : ''}</span>
                      <span className="up-bar-wrap">
                        <span
                          className="up-bar"
                          style={{
                            height: `${u.count > 0 ? Math.max(8, (u.count / maxUpcoming) * 100) : 2}%`,
                          }}
                        />
                      </span>
                      <span className="up-label">{u.label}</span>
                    </button>
                  ))}
                </div>
                {day && (
                  <div className="upcoming-detail">
                    <div className="upcoming-detail-head">
                      <b>{day.label}</b>
                      <span className="muted">{day.count} 个知识点</span>
                    </div>
                    {day.count === 0 ? (
                      <p className="muted small">这一天没有到期的知识点。</p>
                    ) : (
                      <div className="upcoming-kps">
                        {day.kps.map((n) => (
                          <span className="chip chip-soft xs" key={n}>
                            {n}
                          </span>
                        ))}
                        {day.count > day.kps.length && (
                          <span className="muted small">等共 {day.count} 个</span>
                        )}
                      </div>
                    )}
                  </div>
                )}
              </section>

              <section className="card card-pad review-how">
                <h3 className="card-title">复习是怎么安排的？</h3>
                <ul className="tip-list">
                  <li>
                    每答对一次，间隔按 <b>1 → 3 → 7 → 15 → 30 → 60 天</b>{' '}
                    逐步拉长；答得越稳，间隔越长。
                  </li>
                  <li>
                    答错或未作答，知识点会在 <b>12 小时后</b>重新到期，并降低下次的间隔。
                  </li>
                  <li>错题本里连续答对 2 次，错题会自动移出「待攻克」。</li>
                  <li>复习卷只抽到期的知识点，题量小、频次高，比考前突击记得更牢。</li>
                </ul>
              </section>
            </div>
          </div>
        </>
      )}
    </div>
  )
}
