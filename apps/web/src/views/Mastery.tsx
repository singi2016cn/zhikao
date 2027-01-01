'use client'

import { Suspense, useEffect, useMemo, useRef, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useCurrentExam } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Dots, Empty, ErrorBox, LevelBadge, Loading, MasteryBar, Ring } from '../components/ui'
import { LEVEL_COLORS, LEVEL_LABELS, LEVEL_ORDER } from '../lib/constants'
import { fmtDate } from '../lib/format'
import type { Kp, KpLevel, MasteryResponse, PaperSummary } from '../types'

type Filter = 'all' | KpLevel

function dueText(state: Kp['state']): string {
  if (!state || state.due_at === null) return '—'
  if (state.due) return '现在到期'
  return fmtDate(new Date(state.due_at * 1000).toISOString())
}

export default function Mastery() {
  return (
    <Suspense fallback={<Loading />}>
      <MasteryInner />
    </Suspense>
  )
}

function MasteryInner() {
  const search = useSearchParams()
  const focusKp = Number(search.get('kp')) || null
  const { exam, examId, isLoading: examLoading } = useCurrentExam()
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)
  const [launching, setLaunching] = useState(false)
  const [busyKp, setBusyKp] = useState<number | null>(null)
  const [filter, setFilter] = useState<Filter>('all')
  const [query, setQuery] = useState('')
  const [expanded, setExpanded] = useState<Record<number, boolean> | null>(null)
  const focusRef = useRef<HTMLDivElement | null>(null)

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['mastery', examId],
    queryFn: () => api<MasteryResponse>(`/exams/${examId}/mastery`),
    enabled: !!examId,
  })

  const launchTargeted = async () => {
    if (!examId || launching) return
    setLaunching(true)
    try {
      const { paper } = await api<{ paper: PaperSummary }>(`/exams/${examId}/papers`, {
        method: 'POST',
        body: { kind: 'targeted', source: 'hybrid' },
      })
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setLaunching(false)
    }
  }

  const launchKp = async (kpId: number) => {
    if (!examId || busyKp !== null) return
    setBusyKp(kpId)
    try {
      const { paper } = await api<{ paper: PaperSummary }>(`/exams/${examId}/papers`, {
        method: 'POST',
        body: { kind: 'chapter', source: 'hybrid', kp_ids: [kpId] },
      })
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setBusyKp(null)
    }
  }

  // 初始展开：包含定位知识点 / 薄弱 / 到期的章节
  useEffect(() => {
    if (!data || expanded !== null) return
    const init: Record<number, boolean> = {}
    data.chapters.forEach((ch, i) => {
      const hasFocus = focusKp ? ch.kps.some((k) => k.id === focusKp) : false
      const hasAttention = ch.kps.some((k) => k.state?.due || k.state?.level === 'weak')
      init[ch.id] = hasFocus || hasAttention || (i === 0 && !focusKp)
    })
    setExpanded(init)
  }, [data, expanded, focusKp])

  useEffect(() => {
    if (focusKp && focusRef.current) {
      const t = window.setTimeout(
        () => focusRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' }),
        250,
      )
      return () => window.clearTimeout(t)
    }
  }, [focusKp, expanded])

  const summary = data?.summary
  const chapters = data?.chapters ?? []
  const kw = query.trim().toLowerCase()
  const filtering = filter !== 'all' || kw !== ''

  const matchKp = (kp: Kp) => {
    const lv = kp.state?.level ?? 'untouched'
    if (filter !== 'all' && lv !== filter) return false
    if (kw && !`${kp.name} ${kp.summary ?? ''}`.toLowerCase().includes(kw)) return false
    return true
  }

  const chapterRows = useMemo(
    () =>
      chapters.map((ch) => {
        const kps = ch.kps.filter(matchKp)
        return { ch, kps }
      }),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [chapters, filter, kw],
  )

  const visibleRows = filtering ? chapterRows.filter((r) => r.kps.length > 0) : chapterRows
  const totalMatched = visibleRows.reduce((s, r) => s + r.kps.length, 0)

  if (examLoading) return <Loading />
  if (!exam || !examId) {
    return (
      <div className="page">
        <Empty
          icon="book"
          title="还没有添加想学习的考试"
          desc="去首页「考试分类」挑选想备考的考试，点击「开始学习」后就会出现在你的学习台。"
        >
          <Link href="/#directory" className="btn btn-primary">
            <Icon name="search" size={15} /> 去添加考试
          </Link>
        </Empty>
      </div>
    )
  }

  return (
    <div className="page">
      <div className="page-head">
        <div>
          <div className="eyebrow">{exam.name}</div>
          <h1 className="page-title">掌握地图</h1>
          <p className="page-sub">考纲里的每一个知识点，掌握度、作答记录与下次复习时间一目了然。</p>
        </div>
        <div className="page-actions">
          <button className="btn btn-primary" onClick={launchTargeted} disabled={launching}>
            {launching ? <span className="spinner" /> : <Icon name="target" size={15} />}
            {launching ? '正在动态组卷…' : '薄弱点专项训练'}
          </button>
        </div>
      </div>

      {isLoading ? (
        <Loading label="正在展开知识地图…" />
      ) : error ? (
        <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />
      ) : !data || !summary ? (
        <ErrorBox message="暂无掌握度数据" />
      ) : (
        <>
          <section className="mastery-summary card">
            <div className="mastery-summary-ring">
              <Ring value={summary.avg} size={140} stroke={11}>
                <div className="ring-num">
                  {Math.round(summary.avg)}
                  <small>%</small>
                </div>
                <div className="ring-cap">平均掌握度</div>
              </Ring>
            </div>
            <div className="mastery-summary-main">
              <div className="mastery-summary-head">
                <div>
                  <h2>大纲掌握概览</h2>
                  <p className="muted">
                    共 {summary.total} 个知识点 · 已掌握 {summary.mastered} 个 · 今日到期{' '}
                    {summary.due} 个
                  </p>
                </div>
                <Link href="/center/review" className="link">
                  去复习 <Icon name="arrowRight" size={14} />
                </Link>
              </div>
              <div className="level-stack" aria-hidden>
                {LEVEL_ORDER.map((lv) => {
                  const count = summary[lv] ?? 0
                  if (count === 0) return null
                  return (
                    <span
                      key={lv}
                      style={{
                        width: `${(count / Math.max(1, summary.total)) * 100}%`,
                        background: LEVEL_COLORS[lv],
                      }}
                      title={`${LEVEL_LABELS[lv]} ${count}`}
                    />
                  )
                })}
              </div>
              <div className="level-legend">
                {LEVEL_ORDER.map((lv) => (
                  <button
                    key={lv}
                    type="button"
                    className={`level-legend-item ${filter === lv ? 'active' : ''}`}
                    onClick={() => setFilter((f) => (f === lv ? 'all' : lv))}
                  >
                    <i className="dot" style={{ background: LEVEL_COLORS[lv] }} />
                    <span>{LEVEL_LABELS[lv]}</span>
                    <b className="num">{summary[lv] ?? 0}</b>
                    <small className="muted">
                      {Math.round(((summary[lv] ?? 0) / Math.max(1, summary.total)) * 100)}%
                    </small>
                  </button>
                ))}
              </div>
            </div>
          </section>

          <div className="toolbar card">
            <div className="tabs">
              <button
                type="button"
                className={`tab ${filter === 'all' ? 'active' : ''}`}
                onClick={() => setFilter('all')}
              >
                全部 {summary.total}
              </button>
              {LEVEL_ORDER.map((lv) => (
                <button
                  key={lv}
                  type="button"
                  className={`tab ${filter === lv ? 'active' : ''}`}
                  onClick={() => setFilter(lv)}
                >
                  {LEVEL_LABELS[lv]} {summary[lv] ?? 0}
                </button>
              ))}
            </div>
            <div className="toolbar-right">
              <div className="search-box">
                <Icon name="search" size={15} />
                <input
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder="搜索知识点…"
                />
                {query && (
                  <button
                    className="icon-btn xs"
                    onClick={() => setQuery('')}
                    aria-label="清空搜索"
                  >
                    <Icon name="x" size={13} />
                  </button>
                )}
              </div>
              <button
                className="btn btn-ghost btn-sm"
                onClick={() => {
                  const allOpen = visibleRows.every((r) => expanded?.[r.ch.id])
                  const next: Record<number, boolean> = {}
                  visibleRows.forEach((r) => (next[r.ch.id] = !allOpen))
                  setExpanded(next)
                }}
              >
                <Icon name="list" size={14} />{' '}
                {visibleRows.every((r) => expanded?.[r.ch.id]) ? '全部折叠' : '全部展开'}
              </button>
            </div>
          </div>

          {filtering && (
            <div className="filter-note">
              筛选结果：{totalMatched} 个知识点（
              {filter !== 'all' ? LEVEL_LABELS[filter] : '全部等级'}
              {kw ? ` · 关键词「${query.trim()}」` : ''}）
              <button
                className="link"
                onClick={() => {
                  setFilter('all')
                  setQuery('')
                }}
              >
                清除筛选
              </button>
            </div>
          )}

          {visibleRows.length === 0 ? (
            <Empty icon="search" title="没有符合条件的内容" desc="换个关键词或清除筛选条件试试。" />
          ) : (
            <div className="chapter-list mastery-chapters">
              {visibleRows.map(({ ch, kps }) => {
                const allKps = ch.kps
                const chAvg = allKps.length
                  ? allKps.reduce((s, k) => s + (k.state?.mastery ?? 0), 0) / allKps.length
                  : 0
                const isOpen = filtering ? true : !!expanded?.[ch.id]
                return (
                  <div className={`chapter card ${isOpen ? '' : 'collapsed'}`} key={ch.id}>
                    <div
                      className="chapter-head"
                      role="button"
                      tabIndex={0}
                      onClick={() =>
                        !filtering && setExpanded((e) => ({ ...(e ?? {}), [ch.id]: !e?.[ch.id] }))
                      }
                      onKeyDown={(e) => {
                        if (!filtering && (e.key === 'Enter' || e.key === ' ')) {
                          e.preventDefault()
                          setExpanded((ex) => ({ ...(ex ?? {}), [ch.id]: !ex?.[ch.id] }))
                        }
                      }}
                    >
                      <span className="chapter-idx num">
                        {String(chapters.findIndex((c) => c.id === ch.id) + 1).padStart(2, '0')}
                      </span>
                      <div className="chapter-main">
                        <div className="chapter-title-row">
                          <h3>{ch.name}</h3>
                          {filtering && kps.length !== allKps.length && (
                            <span className="chip chip-soft xs">
                              匹配 {kps.length}/{allKps.length}
                            </span>
                          )}
                        </div>
                        <div className="chapter-sub">
                          <span>{allKps.length} 个知识点</span>
                          <div className="chapter-bar">
                            <MasteryBar
                              value={chAvg}
                              level={
                                chAvg >= 85
                                  ? 'mastered'
                                  : chAvg >= 70
                                    ? 'familiar'
                                    : chAvg >= 50
                                      ? 'learning'
                                      : chAvg > 0
                                        ? 'weak'
                                        : 'untouched'
                              }
                            />
                          </div>
                          <span className="num muted">掌握 {Math.round(chAvg)}%</span>
                        </div>
                      </div>
                      {!filtering && (
                        <Icon
                          name={isOpen ? 'chevronDown' : 'chevronRight'}
                          size={18}
                          className="chapter-chevron"
                        />
                      )}
                    </div>

                    {isOpen && (
                      <div className="chapter-body">
                        <div className="kp-grid">
                          {kps.map((kp) => {
                            const st = kp.state
                            const level = st?.level ?? 'untouched'
                            const mastery = st?.mastery ?? 0
                            const isFocus = focusKp === kp.id
                            return (
                              <div
                                className={`kp-card ${isFocus ? 'focus' : ''}`}
                                key={kp.id}
                                ref={isFocus ? focusRef : undefined}
                              >
                                <div className="kp-card-head">
                                  <div className="kp-card-name">
                                    <span>{kp.name}</span>
                                    <Dots n={kp.importance} />
                                  </div>
                                  <LevelBadge level={level} />
                                </div>
                                {kp.summary && <p className="kp-card-summary">{kp.summary}</p>}
                                <div className="kp-card-bar">
                                  <MasteryBar value={mastery} level={level} height={7} />
                                  <b className="num">{Math.round(mastery)}%</b>
                                </div>
                                <div className="kp-card-meta">
                                  {st ? (
                                    <>
                                      <span>
                                        作答 <b className="num">{st.attempts}</b> · 答对{' '}
                                        <b className="num">{st.correct}</b>
                                        {st.correct_streak > 0 && (
                                          <>
                                            {' '}
                                            · 连对 <b className="num">{st.correct_streak}</b>
                                          </>
                                        )}
                                      </span>
                                      <span className={st.due ? 'due-now' : ''}>
                                        <Icon name="clock" size={12} /> 下次复习 {dueText(st)}
                                      </span>
                                    </>
                                  ) : (
                                    <span className="muted">
                                      <Icon name="info" size={12} />{' '}
                                      尚未练习，做一套诊断卷或靶向卷即可点亮
                                    </span>
                                  )}
                                </div>
                                <div className="kp-card-actions">
                                  <button
                                    type="button"
                                    className="btn btn-ghost btn-xs"
                                    onClick={() => launchKp(kp.id)}
                                    disabled={busyKp !== null}
                                  >
                                    {busyKp === kp.id ? (
                                      <span className="spinner" style={{ width: 12, height: 12 }} />
                                    ) : (
                                      <Icon name="target" size={13} />
                                    )}
                                    {busyKp === kp.id ? '组卷中…' : '练这个知识点'}
                                  </button>
                                </div>
                                {isFocus && (
                                  <div className="kp-card-focus-note">
                                    <Icon name="target" size={13} /> 已定位到该知识点
                                  </div>
                                )}
                              </div>
                            )
                          })}
                        </div>
                      </div>
                    )}
                  </div>
                )
              })}
            </div>
          )}
        </>
      )}
    </div>
  )
}
