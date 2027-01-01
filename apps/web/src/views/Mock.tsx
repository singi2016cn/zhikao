'use client'

import { useEffect, useMemo, useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useCurrentExam, useExamDetail } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Empty, ErrorBox, KindTag, Loading, Modal, Spinner } from '../components/ui'
import { fmtDate, fmtScore, relTime } from '../lib/format'
import type { Counts, PaperSummary, Template } from '../types'

const TEMPLATE_ORDER = ['mock', 'standard', 'targeted', 'diagnostic']

const TEMPLATE_META: Record<string, { icon: string; tip: string }> = {
  mock: { icon: 'award', tip: '整卷限时，还原考场节奏，检验真实水平。' },
  standard: { icon: 'papers', tip: '按章节均衡抽题，检验综合掌握情况。' },
  targeted: { icon: 'sparkles', tip: '聚焦当前薄弱知识点，按掌握度动态出题。' },
  diagnostic: { icon: 'target', tip: '覆盖全大纲，快速定位薄弱章节。' },
}

const REC_NOTE: Record<string, string> = {
  diagnostic: '当前掌握度偏低，先用它定位薄弱章节',
  targeted: '按当前掌握度，集中突破薄弱知识点',
  mock: '掌握度不错，用整卷检验真实水平',
}

const totalQuestions = (c: Counts) =>
  (c.single ?? 0) + (c.multiple ?? 0) + (c.judge ?? 0) + (c.short ?? 0)

/** 进行中置顶 → 未作答 → 已提交；组内按新建时间倒序 */
function paperRank(p: PaperSummary): number {
  if (p.active_attempt) return 0
  if (!p.latest_submitted && (p.attempts_count ?? 0) === 0) return 1
  return 2
}

export default function Mock() {
  const { exam, examId, isLoading: examLoading } = useCurrentExam()
  const {
    data: detailData,
    isLoading: detailLoading,
    error: detailError,
    refetch: refetchDetail,
  } = useExamDetail(examId)
  const {
    data: paperData,
    isLoading: papersLoading,
    error: papersError,
    refetch: refetchPapers,
  } = useQuery({
    queryKey: ['papers', examId],
    queryFn: () => api<{ papers: PaperSummary[] }>(`/exams/${examId}/papers`),
    enabled: !!examId,
  })
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)

  const [busy, setBusy] = useState<string | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<PaperSummary | null>(null)
  const [yearChoice, setYearChoice] = useState<number | 'all' | null>(null)
  const [paperQuery, setPaperQuery] = useState('')

  const templates = useMemo<Template[]>(() => {
    const all = detailData?.exam.templates ?? []
    return TEMPLATE_ORDER.map((id) => all.find((t) => t.id === id)).filter(
      (t): t is Template => !!t,
    )
  }, [detailData])

  const papers = useMemo(() => {
    const list = [...(paperData?.papers ?? [])]
    list.sort((a, b) => paperRank(a) - paperRank(b) || b.id - a.id)
    return list
  }, [paperData])

  // 考试可用年份（官方展示卷 + 自己组过的卷中出现过的年份，结合考纲版本年份）
  const years = useMemo(() => {
    const set = new Set<number>()
    for (const p of paperData?.papers ?? []) {
      if (p.year != null) set.add(Number(p.year))
    }
    for (const y of detailData?.exam?.syllabus_years ?? []) set.add(Number(y))
    return [...set].sort((a, b) => b - a)
  }, [paperData, detailData])

  const defaultYear = years[0] ?? detailData?.exam?.default_year ?? null
  // 未手动选择时默认最新年份；选「全部年份」为 'all'
  const activeYear: number | 'all' | null =
    yearChoice === null ? (defaultYear ?? 'all') : yearChoice

  // 切换考试时回到最新年份
  useEffect(() => {
    setYearChoice(null)
    setPaperQuery('')
  }, [examId])

  const yearCount = useMemo(() => {
    const m: Record<string, number> = {}
    for (const p of papers) {
      const k = p.year != null ? String(p.year) : 'none'
      m[k] = (m[k] ?? 0) + 1
    }
    return m
  }, [papers])

  const kw = paperQuery.trim().toLowerCase()
  const visiblePapers = useMemo(() => {
    return papers.filter((p) => {
      if (activeYear !== 'all' && activeYear !== null) {
        const sameYear = (p.year != null ? p.year : null) === activeYear
        // 作答中的试卷不隐藏，避免用户找不到继续作答入口
        if (!sameYear && !p.active_attempt) return false
      }
      if (kw && !p.title.toLowerCase().includes(kw) && !String(p.year ?? '').includes(kw))
        return false
      return true
    })
  }, [papers, activeYear, kw])

  const masteryAvg = exam?.mastery_avg ?? 0
  const recommended = masteryAvg < 30 ? 'diagnostic' : masteryAvg < 65 ? 'targeted' : 'mock'

  const createAndStart = async (tpl: Template) => {
    if (!examId || busy) return
    setBusy(`new-${tpl.id}`)
    try {
      const { paper } = await api<{ paper: PaperSummary }>(`/exams/${examId}/papers`, {
        method: 'POST',
        body: {
          kind: tpl.id,
          source: 'hybrid',
          ...(activeYear !== 'all' && activeYear !== null
            ? { year: activeYear }
            : { any_year: true }),
        },
      })
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setBusy(null)
    }
  }

  const startExisting = async (paper: PaperSummary) => {
    if (paper.active_attempt) {
      router.push(`/run/${paper.active_attempt.id}`)
      return
    }
    if (busy) return
    setBusy(`p-${paper.id}`)
    try {
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setBusy(null)
    }
  }

  const doDelete = async () => {
    if (!deleteTarget) return
    setBusy(`del-${deleteTarget.id}`)
    try {
      await api(`/papers/${deleteTarget.id}`, { method: 'DELETE' })
      notify('试卷已删除')
      setDeleteTarget(null)
      qc.invalidateQueries({ queryKey: ['papers', examId] })
      qc.invalidateQueries({ queryKey: ['home'] })
      qc.invalidateQueries({ queryKey: ['dashboard', examId] })
    } catch (e) {
      notify(errMsg(e), 'error')
    } finally {
      setBusy(null)
    }
  }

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

  const activeCount = papers.filter((p) => p.active_attempt).length

  return (
    <div className="page">
      <div className="page-head">
        <div>
          <div className="eyebrow">{exam.name}</div>
          <h1 className="page-title">模拟考试</h1>
          <p className="page-sub">
            一键动态组卷，无需手动配置题量：系统根据你的掌握程度抽题，交卷后立即出分并定位薄弱点。
          </p>
        </div>
        <div className="page-actions">
          <Link href="/center/study" className="btn btn-ghost">
            <Icon name="book" size={15} /> 去学习教材
          </Link>
        </div>
      </div>

      {years.length > 0 && (
        <section className="card mock-year-card" aria-label="试卷与习题年份">
          <div className="mock-year-head">
            <div>
              <b>年份选择</b>
              <span className="mock-year-hint">
                默认推荐最新年份的试卷与习题；往年试卷可切换年份或搜索查看
              </span>
            </div>
            <div className="year-tabs" role="tablist" aria-label="选择年份">
              {years.map((y) => (
                <button
                  key={y}
                  type="button"
                  role="tab"
                  aria-selected={activeYear === y}
                  className={`year-tab${activeYear === y ? ' on' : ''}`}
                  onClick={() => setYearChoice(y)}
                >
                  <span className="num">{y}</span>
                  {y === defaultYear && <em className="year-latest">最新</em>}
                  <b className="year-count num">{yearCount[String(y)] ?? 0}</b>
                </button>
              ))}
              <button
                type="button"
                role="tab"
                aria-selected={activeYear === 'all'}
                className={`year-tab year-tab-all${activeYear === 'all' ? ' on' : ''}`}
                onClick={() => setYearChoice('all')}
              >
                全部年份
              </button>
            </div>
          </div>
          <div className="mock-year-body muted small">
            {activeYear === 'all' ? (
              <span>当前显示全部年份试卷，快速开考将跨年份抽题。</span>
            ) : (
              <span>
                当前聚焦 <b className="num">{activeYear}</b> 年：下方试卷记录优先展示 {activeYear}{' '}
                年试卷，「快速开考」也将优先抽取 {activeYear}{' '}
                年题目（同年题不足时自动用其他年份题补足）。
              </span>
            )}
          </div>
        </section>
      )}

      <section className="mock-quick">
        <div className="section-head">
          <div className="section-head-main">
            <h2 className="section-title">快速开考</h2>
            <span className="section-hint">选择一种模式，题目由系统按你的掌握度动态生成</span>
          </div>
        </div>
        {detailLoading ? (
          <Loading label="正在准备组卷模板…" />
        ) : detailError ? (
          <ErrorBox message={errMsg(detailError)} onRetry={() => refetchDetail()} />
        ) : (
          <div className="mock-grid">
            {templates.map((tpl) => {
              const meta = TEMPLATE_META[tpl.id] ?? { icon: 'papers', tip: tpl.desc }
              const rec = tpl.id === recommended
              return (
                <article
                  className={`mock-card card mock-card-${tpl.id} ${rec ? 'is-rec' : ''}`}
                  key={tpl.id}
                >
                  <div className="mock-card-top">
                    <span className="mock-icon">
                      <Icon name={meta.icon} size={20} />
                    </span>
                    {rec ? (
                      <span className="chip chip-warm xs">
                        <Icon name="sparkles" size={11} /> 推荐
                      </span>
                    ) : (
                      <span className="chip chip-soft xs">动态组卷</span>
                    )}
                  </div>
                  <h3 className="mock-card-title">{tpl.name}</h3>
                  <p className="mock-card-desc">{meta.tip}</p>
                  {rec && (
                    <p className="mock-rec-note">
                      <Icon name="lightbulb" size={13} /> {REC_NOTE[tpl.id] ?? REC_NOTE.targeted}
                    </p>
                  )}
                  <div className="mock-card-meta">
                    <span>
                      约 <b className="num">{totalQuestions(tpl.counts)}</b> 题
                    </span>
                    <span>
                      <b className="num">{tpl.minutes}</b> 分钟
                    </span>
                    <span className="mock-card-mix">
                      单选 {tpl.counts.single} · 多选 {tpl.counts.multiple} · 判断{' '}
                      {tpl.counts.judge}
                    </span>
                  </div>
                  <button
                    className={`btn btn-block ${rec ? 'btn-primary' : 'btn-ghost mock-btn-soft'}`}
                    onClick={() => createAndStart(tpl)}
                    disabled={busy !== null}
                  >
                    {busy === `new-${tpl.id}` ? (
                      <Spinner size={15} />
                    ) : (
                      <Icon name="play" size={14} />
                    )}
                    {busy === `new-${tpl.id}` ? '正在动态组卷…' : `开始${tpl.name}`}
                  </button>
                </article>
              )
            })}
          </div>
        )}
      </section>

      <section className="card card-pad mock-history">
        <div className="card-head mock-history-head">
          <div>
            <h3 className="card-title">试卷记录</h3>
            <p className="card-sub">
              {activeYear === 'all'
                ? `共 ${papers.length} 份`
                : `${activeYear} 年显示 ${visiblePapers.length} 份（全部年份共 ${papers.length} 份）`}
              {activeCount > 0 ? ` · ${activeCount} 份作答中` : ''} ·
              官方展示卷可直接作答，自组卷可删除
            </p>
          </div>
          {years.length > 0 && (
            <div className="search-box mock-paper-search">
              <Icon name="search" size={14} />
              <input
                value={paperQuery}
                onChange={(e) => setPaperQuery(e.target.value)}
                placeholder="搜索试卷名称或年份（如 2025、真题）…"
                aria-label="搜索试卷"
              />
              {paperQuery && (
                <button
                  type="button"
                  className="search-clear"
                  onClick={() => setPaperQuery('')}
                  aria-label="清空试卷搜索"
                >
                  <Icon name="x" size={13} />
                </button>
              )}
            </div>
          )}
        </div>
        {papersLoading ? (
          <Loading />
        ) : papersError ? (
          <ErrorBox message={errMsg(papersError)} onRetry={() => refetchPapers()} />
        ) : visiblePapers.length === 0 ? (
          <Empty
            icon="papers"
            title={papers.length === 0 ? '还没有试卷' : '该年份暂无匹配试卷'}
            desc={
              papers.length === 0
                ? '点上方任意一种模式，系统会立即为你动态组卷。'
                : '可切换其他年份或“全部年份”查看往年试卷，或清空搜索关键词。'
            }
          >
            {papers.length > 0 && (
              <button
                type="button"
                className="btn btn-ghost btn-sm"
                onClick={() => {
                  setYearChoice('all')
                  setPaperQuery('')
                }}
              >
                查看全部年份试卷
              </button>
            )}
          </Empty>
        ) : (
          <div className="mock-list">
            {visiblePapers.map((p) => {
              const latest = p.latest_submitted
              const passed = latest ? latest.score >= p.pass_score : false
              const answeredRatio = p.active_attempt
                ? Math.round((p.active_attempt.answered / Math.max(1, p.question_count)) * 100)
                : 0
              return (
                <article className={`mock-paper ${p.active_attempt ? 'is-active' : ''}`} key={p.id}>
                  <div className="mock-paper-main">
                    <div className="mock-paper-top">
                      {p.year != null && (
                        <span
                          className={`pill xs ${years.length && p.year === defaultYear ? 'pill-jade' : 'pill-muted'}`}
                          title={`${p.year} 年份试卷`}
                        >
                          {p.year} 年
                        </span>
                      )}
                      <KindTag kind={p.kind} label={p.kind_label} />
                      {p.meta?.showcase === true && (
                        <span
                          className="pill pill-jade mock-official"
                          title="官方公开展示卷，所有访客都可练习，不可删除"
                        >
                          官方
                        </span>
                      )}
                      <span className="muted small" title={fmtDate(p.created_at, true)}>
                        {relTime(p.created_at)}
                      </span>
                    </div>
                    <h4 className="mock-paper-title">{p.title}</h4>
                    <div className="mock-paper-meta">
                      <span>{p.question_count} 题</span>
                      <span>满分 {fmtScore(p.total_score)}</span>
                      <span>及格 {fmtScore(p.pass_score)}</span>
                      <span>{p.duration_min} 分钟</span>
                      {(p.attempts_count ?? 0) > 0 && <span>已作答 {p.attempts_count} 次</span>}
                    </div>
                    {p.active_attempt && (
                      <div
                        className="mock-paper-progress"
                        title={`已答 ${p.active_attempt.answered}/${p.question_count}`}
                      >
                        <span style={{ width: `${answeredRatio}%` }} />
                      </div>
                    )}
                  </div>
                  <div className="mock-paper-side">
                    {p.active_attempt ? (
                      <span className="pill pill-warm">
                        作答中 {p.active_attempt.answered}/{p.question_count}
                      </span>
                    ) : latest ? (
                      <span className={`pill ${passed ? 'pill-jade' : 'pill-rose'}`}>
                        {passed ? '通过' : '未通过'} {fmtScore(latest.score)}/
                        {fmtScore(latest.total_score)}
                      </span>
                    ) : (
                      <span className="pill pill-muted">未作答</span>
                    )}
                    <div className="mock-paper-actions">
                      {latest && (
                        <Link href={`/center/report/${latest.id}`} className="btn btn-ghost btn-xs">
                          报告
                        </Link>
                      )}
                      <button
                        className={`btn btn-xs ${p.active_attempt || !latest ? 'btn-primary' : 'btn-ghost'}`}
                        onClick={() => startExisting(p)}
                        disabled={busy !== null}
                      >
                        {busy === `p-${p.id}` ? (
                          <Spinner size={12} />
                        ) : (
                          <Icon name="play" size={13} />
                        )}
                        {p.active_attempt ? '继续作答' : latest ? '再做一次' : '开始作答'}
                      </button>
                      {p.is_owner !== false && (
                        <button
                          type="button"
                          className="icon-btn mock-del"
                          onClick={() => setDeleteTarget(p)}
                          title="删除试卷"
                          aria-label="删除试卷"
                        >
                          <Icon name="trash" size={14} />
                        </button>
                      )}
                    </div>
                  </div>
                </article>
              )
            })}
          </div>
        )}
      </section>

      <Modal
        open={!!deleteTarget}
        onClose={() => !busy && setDeleteTarget(null)}
        title="删除试卷"
        width={440}
        footer={
          <>
            <button
              className="btn btn-ghost"
              onClick={() => setDeleteTarget(null)}
              disabled={busy === `del-${deleteTarget?.id}`}
            >
              取消
            </button>
            <button
              className="btn btn-danger"
              onClick={doDelete}
              disabled={busy === `del-${deleteTarget?.id}`}
            >
              {busy === `del-${deleteTarget?.id}` ? (
                <Spinner size={15} />
              ) : (
                <Icon name="trash" size={15} />
              )}{' '}
              删除
            </button>
          </>
        }
      >
        <p className="confirm-text">
          确定删除试卷「{deleteTarget?.title}」吗？该试卷下的作答记录与报告会一并删除，且无法恢复。
        </p>
      </Modal>
    </div>
  )
}
