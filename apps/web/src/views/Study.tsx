'use client'

import { useEffect, useMemo, useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useCurrentExam, useExamDetail } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Dots, Empty, ErrorBox, LevelBadge, Loading, MasteryBar, Spinner } from '../components/ui'
import { LEVEL_LABELS } from '../lib/constants'
import type { Chapter, Kp, KpLevel, PaperSummary } from '../types'

type LevelFilter = 'all' | KpLevel

const FILTERS: { key: LevelFilter; label: string }[] = [
  { key: 'all', label: '全部' },
  { key: 'untouched', label: '未学习' },
  { key: 'weak', label: '薄弱' },
  { key: 'learning', label: '巩固中' },
  { key: 'familiar', label: '熟悉' },
  { key: 'mastered', label: '已掌握' },
]

const levelOf = (mastery: number, attempted: boolean): KpLevel => {
  if (!attempted) return 'untouched'
  if (mastery >= 85) return 'mastered'
  if (mastery >= 70) return 'familiar'
  if (mastery >= 50) return 'learning'
  return 'weak'
}

export default function Study() {
  const { exam, examId, isLoading: examLoading } = useCurrentExam()
  const [year, setYear] = useState<number | null>(null)
  const { data, isLoading, error, refetch } = useExamDetail(examId, year)
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)

  const [query, setQuery] = useState('')
  const [level, setLevel] = useState<LevelFilter>('all')
  const [open, setOpen] = useState<Record<number, boolean>>({})
  const [expandAll, setExpandAll] = useState(false)
  const [activeId, setActiveId] = useState<number | null>(null)
  const [busy, setBusy] = useState<string | null>(null)

  const detail = data?.exam
  const chapters = detail?.chapters ?? []
  const syllabusYears = detail?.syllabus_years ?? []
  const defaultYear = detail?.default_year ?? null
  const activeYear = detail?.selected_year ?? year ?? defaultYear

  // 切换考试时重置回默认最新年份
  useEffect(() => {
    setYear(null)
    setQuery('')
  }, [examId])
  const kw = query.trim().toLowerCase()
  const filtering = kw !== '' || level !== 'all'

  // 各掌握等级的知识点数量（左侧筛选的计数）
  const counts = useMemo(() => {
    const c: Record<LevelFilter, number> = {
      all: 0,
      untouched: 0,
      weak: 0,
      learning: 0,
      familiar: 0,
      mastered: 0,
    }
    for (const ch of chapters) {
      for (const kp of ch.kps) {
        c.all++
        c[(kp.state?.level ?? 'untouched') as KpLevel]++
      }
    }
    return c
  }, [chapters])

  // 搜索 + 等级筛选：命中时展示所有命中章节；否则按展开状态显示
  const visible = useMemo(() => {
    return chapters
      .map((ch) => ({
        ch,
        kps: ch.kps.filter((k) => {
          const lv = (k.state?.level ?? 'untouched') as KpLevel
          if (level !== 'all' && lv !== level) return false
          if (!kw) return true
          return `${k.name} ${k.summary ?? ''}`.toLowerCase().includes(kw)
        }),
      }))
      .filter((row) => (filtering ? row.kps.length > 0 : true))
  }, [chapters, kw, level, filtering])

  const visibleCount = visible.reduce((s, r) => s + r.kps.length, 0)
  const anyOpen = chapters.some((ch, i) =>
    filtering ? true : (open[ch.id] ?? (expandAll || i === 0)),
  )

  const isOpen = (ch: Chapter, index: number) =>
    filtering ? true : (open[ch.id] ?? (expandAll || index === 0))

  const toggle = (id: number, current: boolean) => setOpen((prev) => ({ ...prev, [id]: !current }))

  const toggleAll = () => {
    if (anyOpen) {
      setExpandAll(false)
      setOpen(Object.fromEntries(chapters.map((ch) => [ch.id, false])))
    } else {
      setExpandAll(true)
      setOpen({})
    }
  }

  const resetFilters = () => {
    setQuery('')
    setLevel('all')
  }

  const goChapter = (ch: Chapter) => {
    if (
      !isOpen(
        ch,
        chapters.findIndex((c) => c.id === ch.id),
      )
    )
      setOpen((prev) => ({ ...prev, [ch.id]: true }))
    setActiveId(ch.id)
    window.setTimeout(
      () =>
        document
          .getElementById(`chapter-${ch.id}`)
          ?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
      30,
    )
  }

  // 滚动联动：高亮当前看到的章节
  useEffect(() => {
    if (typeof window === 'undefined' || chapters.length === 0) return
    const sections = chapters
      .map((ch) => document.getElementById(`chapter-${ch.id}`))
      .filter((el): el is HTMLElement => !!el)
    if (sections.length === 0) return
    const io = new IntersectionObserver(
      (entries) => {
        const hit = entries
          .filter((e) => e.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0]
        if (hit) {
          const id = Number(hit.target.id.replace('chapter-', ''))
          if (Number.isFinite(id)) setActiveId(id)
        }
      },
      { rootMargin: '-12% 0px -70% 0px', threshold: 0 },
    )
    sections.forEach((s) => io.observe(s))
    return () => io.disconnect()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [chapters.length, visible.length, filtering])

  const launch = async (key: string, body: Record<string, unknown>) => {
    if (!examId || busy) return
    setBusy(key)
    try {
      const { paper } = await api<{ paper: PaperSummary }>(`/exams/${examId}/papers`, {
        method: 'POST',
        body: { source: 'hybrid', ...body },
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
          <h1 className="page-title">学习教材</h1>
          <p className="page-sub">
            按章节通读知识点要点；读完可直接练这一章，题目会按你的掌握程度动态生成。
          </p>
        </div>
        <div className="page-actions">
          <Link href="/center/mock" className="btn btn-ghost">
            <Icon name="papers" size={15} /> 去模拟考试
          </Link>
        </div>
      </div>

      {isLoading ? (
        <Loading label="正在打开教材…" />
      ) : error ? (
        <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />
      ) : !detail ? (
        <ErrorBox message="暂无教材内容" />
      ) : (
        <div className="study-layout">
          <aside className="study-toc card">
            <div className="study-toc-title">目录</div>
            <div className="search-box study-search">
              <Icon name="search" size={15} />
              <input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder={activeYear ? `搜索${activeYear}年知识点/讲义…` : '搜索知识点…'}
                aria-label="搜索知识点"
              />
              {query && (
                <button
                  type="button"
                  className="search-clear"
                  onClick={() => setQuery('')}
                  aria-label="清空搜索"
                >
                  <Icon name="x" size={13} />
                </button>
              )}
            </div>
            <nav className="study-toc-list">
              {chapters.map((ch, i) => {
                const attempted = ch.kps.filter((k) => (k.state?.attempts ?? 0) > 0)
                const avg =
                  attempted.length > 0
                    ? attempted.reduce((s, k) => s + (k.state?.mastery ?? 0), 0) / attempted.length
                    : 0
                const lv = levelOf(avg, attempted.length > 0)
                return (
                  <button
                    key={ch.id}
                    type="button"
                    className={`study-toc-item ${activeId === ch.id ? 'active' : ''}`}
                    onClick={() => goChapter(ch)}
                    title={ch.name}
                  >
                    <span className="num study-toc-idx">{String(i + 1).padStart(2, '0')}</span>
                    <span className="study-toc-name">{ch.name.replace(/^第\d+章\s*/, '')}</span>
                    <i className={`toc-dot lv-bg-${lv}`} />
                    <span className="num study-toc-count">{ch.kps.length}</span>
                  </button>
                )
              })}
            </nav>
          </aside>

          <div className="study-main">
            {syllabusYears.length > 0 && (
              <section className="study-edition card" aria-label="大纲与教材年份">
                <div className="study-edition-head">
                  <div>
                    <b>考试大纲与教材版本</b>
                    <span className="study-edition-hint">
                      默认推荐最新年份；往年大纲与教材可自行切换、搜索查看
                    </span>
                  </div>
                  <div className="year-tabs" role="tablist" aria-label="选择考纲与教材年份">
                    {syllabusYears.map((y) => (
                      <button
                        key={y}
                        type="button"
                        role="tab"
                        aria-selected={activeYear === y}
                        className={`year-tab${activeYear === y ? ' on' : ''}`}
                        onClick={() => setYear(y)}
                      >
                        <span className="num">{y}</span>
                        {y === defaultYear && <em className="year-latest">最新</em>}
                      </button>
                    ))}
                  </div>
                </div>
                {detail?.syllabus_edition && (
                  <div className="study-edition-body">
                    <div className="study-edition-title">
                      <b>{detail.syllabus_edition.label}</b>
                      {detail.syllabus_edition.is_latest ? (
                        <span className="chip chip-jade xs">默认推荐 · 最新考纲</span>
                      ) : (
                        <span className="chip chip-warm xs">往年版本</span>
                      )}
                    </div>
                    {detail.syllabus_edition.note && (
                      <p className="study-edition-note">{detail.syllabus_edition.note}</p>
                    )}
                    {detail.syllabus_edition.changes.length > 0 && (
                      <ul className="study-edition-changes">
                        {detail.syllabus_edition.changes.map((c, i) => (
                          <li key={i}>{c}</li>
                        ))}
                      </ul>
                    )}
                    <div className="study-edition-foot muted small">
                      知识点掌握度与错题记录跨年份共享，切换年份不会丢失学习进度；点击「练这一章 /
                      练这个知识点」将优先抽取 {activeYear} 年题目。
                    </div>
                  </div>
                )}
              </section>
            )}
            <div className="study-toolbar card">
              <div className="study-filters" role="tablist" aria-label="按掌握度筛选">
                {FILTERS.map((f) => (
                  <button
                    key={f.key}
                    type="button"
                    role="tab"
                    aria-selected={level === f.key}
                    className={`filter-chip ${level === f.key ? 'on' : ''}`}
                    onClick={() => setLevel(f.key)}
                  >
                    {f.key !== 'all' && <i className={`dot lv-bg-${f.key}`} />}
                    {f.label}
                    <b className="num">{counts[f.key]}</b>
                  </button>
                ))}
              </div>
              <button
                type="button"
                className="btn btn-ghost btn-sm study-expand"
                onClick={toggleAll}
              >
                <Icon name={anyOpen ? 'chevronDown' : 'chevronRight'} size={14} />
                {anyOpen ? '收起全部' : '展开全部'}
              </button>
            </div>

            {filtering && (
              <div className="filter-note study-filter-note">
                <span>
                  {level !== 'all' && `筛选「${LEVEL_LABELS[level]}」`}
                  {level !== 'all' && kw && ' + '}
                  {kw && `搜索「${query.trim()}」`}：命中 {visible.length} 个章节、{visibleCount}{' '}
                  个知识点
                </span>
                <button type="button" className="link" onClick={resetFilters}>
                  清除筛选 <Icon name="x" size={13} />
                </button>
              </div>
            )}

            {visible.length === 0 && (
              <Empty
                icon="search"
                title="没有符合条件的知识点"
                desc="换个关键词，或清除筛选查看全部章节。"
              >
                <button type="button" className="btn btn-ghost" onClick={resetFilters}>
                  清除筛选
                </button>
              </Empty>
            )}

            {visible.map(({ ch, kps }) => {
              const idx = chapters.findIndex((c) => c.id === ch.id)
              const opened = isOpen(ch, idx)
              const total = ch.kps.length
              const mastered = ch.kps.filter((k) => k.state?.level === 'mastered').length
              const attempted = ch.kps.filter((k) => (k.state?.attempts ?? 0) > 0)
              const avg =
                attempted.length > 0
                  ? attempted.reduce((s, k) => s + (k.state?.mastery ?? 0), 0) / attempted.length
                  : 0
              const chLevel = levelOf(avg, attempted.length > 0)
              return (
                <section
                  className={`study-chapter card ${opened ? '' : 'collapsed'}`}
                  id={`chapter-${ch.id}`}
                  key={ch.id}
                >
                  <div className="study-chapter-head">
                    <button
                      type="button"
                      className="study-chapter-toggle"
                      onClick={() => toggle(ch.id, opened)}
                      aria-expanded={opened}
                    >
                      <span className="chapter-idx num">{String(idx + 1).padStart(2, '0')}</span>
                      <span className="study-chapter-title">
                        <b>{ch.name}</b>
                        <small>
                          {total} 个知识点 · 已掌握 {mastered}
                          {attempted.length > 0 && ` · 平均掌握度 ${Math.round(avg)}%`}
                          {ch.description ? ` · ${ch.description}` : ''}
                        </small>
                        {ch.year_note && (
                          <small className="study-chapter-year-note">{ch.year_note}</small>
                        )}
                        {attempted.length > 0 && (
                          <span className="study-chapter-bar">
                            <MasteryBar value={avg} level={chLevel} height={4} />
                          </span>
                        )}
                      </span>
                      <Icon
                        name={opened ? 'chevronDown' : 'chevronRight'}
                        size={17}
                        className="muted"
                      />
                    </button>
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm study-chapter-practice"
                      onClick={() =>
                        launch(`ch-${ch.id}`, {
                          kind: 'chapter',
                          chapter_ids: [ch.id],
                          year: activeYear ?? undefined,
                        })
                      }
                      disabled={busy !== null}
                    >
                      {busy === `ch-${ch.id}` ? (
                        <Spinner size={14} />
                      ) : (
                        <Icon name="edit" size={14} />
                      )}
                      {busy === `ch-${ch.id}` ? '组卷中…' : '练这一章'}
                    </button>
                  </div>

                  {opened && (
                    <div className="study-kp-list">
                      {kps.length === 0 ? (
                        <div className="muted small">本章暂无知识点。</div>
                      ) : (
                        kps.map((kp) => (
                          <KpRow
                            key={kp.id}
                            kp={kp}
                            year={activeYear}
                            busy={busy}
                            onPractice={() =>
                              launch(`kp-${kp.id}`, {
                                kind: 'chapter',
                                kp_ids: [kp.id],
                                year: activeYear ?? undefined,
                              })
                            }
                          />
                        ))
                      )}
                    </div>
                  )}
                </section>
              )
            })}
          </div>
        </div>
      )}
    </div>
  )
}

function KpRow({
  kp,
  year,
  busy,
  onPractice,
}: {
  kp: Kp
  year?: number | null
  busy: string | null
  onPractice: () => void
}) {
  const level = kp.state?.level ?? 'untouched'
  const mastery = kp.state?.mastery ?? 0
  const attempted = (kp.state?.attempts ?? 0) > 0
  return (
    <article className="study-kp">
      <div className="study-kp-head">
        <div className="study-kp-name">
          <b>{kp.name}</b>
          {year && (
            <span className="pill pill-muted xs study-kp-year">
              {kp.summary_year ?? year} 版教材
            </span>
          )}
          <Dots n={kp.importance} />
          {attempted ? (
            <LevelBadge level={level} />
          ) : (
            <span className="pill pill-muted">未学习</span>
          )}
        </div>
        <div className="study-kp-actions">
          <button
            type="button"
            className="btn btn-primary btn-xs"
            onClick={onPractice}
            disabled={busy !== null}
          >
            {busy === `kp-${kp.id}` ? <Spinner size={12} /> : <Icon name="target" size={13} />}{' '}
            练这个知识点
          </button>
          <Link href={`/center/mastery?kp=${kp.id}`} className="btn btn-ghost btn-xs">
            掌握度
          </Link>
        </div>
      </div>
      {kp.summary ? (
        <p className="study-kp-summary">{kp.summary}</p>
      ) : (
        <p className="study-kp-summary muted">暂无要点摘要。</p>
      )}
      <div className="study-kp-foot">
        <MasteryBar value={mastery} level={level} />
        <span className="num muted small">
          {attempted
            ? `掌握度 ${Math.round(mastery)}% · 作答 ${kp.state?.attempts ?? 0} 次`
            : '还没有练习过'}
        </span>
      </div>
    </article>
  )
}
