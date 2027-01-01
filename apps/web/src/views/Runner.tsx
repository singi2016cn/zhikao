'use client'

import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import Link from 'next/link'
import { useParams, useRouter } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { ErrorBox, KindTag, Loading, Modal, Spinner } from '../components/ui'
import { TYPE_LABELS } from '../lib/constants'
import { fmtDuration } from '../lib/format'
import type { AttemptReport, RunnerData, RunnerQuestion } from '../types'

const JUDGE_FALLBACK = [
  { key: 'A', text: '正确' },
  { key: 'B', text: '错误' },
]

function optionsOf(q: RunnerQuestion) {
  if (q.options && q.options.length > 0) return q.options
  return q.type === 'judge' ? JUDGE_FALLBACK : []
}

function diffLabel(d: number): string {
  if (d <= 1) return '易'
  if (d === 2) return '较易'
  if (d === 3) return '中'
  if (d === 4) return '较难'
  return '难'
}

export default function Runner() {
  const params = useParams<{ attemptId: string }>()
  const attemptId = Number(params?.attemptId)
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)

  const [data, setData] = useState<RunnerData | null>(null)
  const [loadError, setLoadError] = useState<string | null>(null)

  const [answers, setAnswers] = useState<Record<string, string[]>>({})
  const [flagged, setFlagged] = useState<Record<string, boolean>>({})
  const [index, setIndex] = useState(0)
  const [remaining, setRemaining] = useState(0)
  const [sheetOpen, setSheetOpen] = useState(false)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [gradeOpen, setGradeOpen] = useState(false)
  const [selfGrades, setSelfGrades] = useState<Record<string, boolean>>({})
  const [submitting, setSubmitting] = useState(false)
  const [savedAt, setSavedAt] = useState<number | null>(null)

  const answersRef = useRef<Record<string, string[]>>({})
  const flaggedRef = useRef<Record<string, boolean>>({})
  const timeRef = useRef<Record<string, number>>({})
  const indexRef = useRef(0)
  const dirtyRef = useRef(false)
  const submittingRef = useRef(false)
  const deadlineRef = useRef<number>(0)
  const expiredRef = useRef(false)
  const dataRef = useRef<RunnerData | null>(null)

  indexRef.current = index
  dataRef.current = data

  // ---- 读取作答数据 ----
  useEffect(() => {
    let alive = true
    if (!Number.isFinite(attemptId)) {
      setLoadError('无效的作答编号')
      return
    }
    api<{ status: string; runner?: RunnerData; report?: AttemptReport }>(`/attempts/${attemptId}`)
      .then((res) => {
        if (!alive) return
        if (res.status === 'submitted' || !res.runner) {
          router.replace(`/center/report/${attemptId}`)
          return
        }
        const r = res.runner
        const p = (r.attempt.progress ?? {}) as RunnerData['attempt']['progress']
        const initAnswers = (p?.answers ?? {}) as Record<string, string[]>
        const initFlagged = (p?.flagged ?? {}) as Record<string, boolean>
        answersRef.current = initAnswers
        flaggedRef.current = initFlagged
        timeRef.current = { ...((p?.time_by_q ?? {}) as Record<string, number>) }
        const startIdx = Math.max(0, Math.min(r.questions.length - 1, Number(p?.current) || 0))
        indexRef.current = startIdx
        deadlineRef.current =
          new Date(r.attempt.started_at).getTime() + r.paper.duration_min * 60_000
        setAnswers(initAnswers)
        setFlagged(initFlagged)
        setIndex(startIdx)
        setData(r)
        setRemaining(Math.max(0, Math.round((deadlineRef.current - Date.now()) / 1000)))
      })
      .catch((e) => {
        if (alive) setLoadError(errMsg(e))
      })
    return () => {
      alive = false
    }
  }, [attemptId, router])

  const questions = data?.questions ?? []
  const current = questions[index]

  // ---- 保存进度 ----
  const persist = useCallback(
    async (force = false) => {
      const d = dataRef.current
      if (!d || submittingRef.current) return
      if (!force && !dirtyRef.current) return
      dirtyRef.current = false
      try {
        await api(`/attempts/${attemptId}/progress`, {
          method: 'POST',
          body: {
            progress: {
              answers: answersRef.current,
              flagged: flaggedRef.current,
              time_by_q: timeRef.current,
              current: indexRef.current,
            },
          },
        })
        setSavedAt(Date.now())
      } catch {
        dirtyRef.current = true
      }
    },
    [attemptId],
  )

  // 定时保存 + 切后台 / 离开前保存
  useEffect(() => {
    if (!data) return
    const timer = window.setInterval(() => {
      if (dirtyRef.current) persist()
    }, 6000)
    const onChange = () => {
      if (dirtyRef.current) persist(true)
    }
    const onVis = () => {
      if (document.visibilityState === 'hidden') onChange()
    }
    window.addEventListener('beforeunload', onChange)
    document.addEventListener('visibilitychange', onVis)
    return () => {
      window.clearInterval(timer)
      window.removeEventListener('beforeunload', onChange)
      document.removeEventListener('visibilitychange', onVis)
    }
  }, [data, persist])

  // 作答变更后 1 秒防抖保存
  useEffect(() => {
    if (!data) return
    const t = window.setTimeout(() => {
      if (dirtyRef.current) persist()
    }, 1000)
    return () => window.clearTimeout(t)
  }, [answers, flagged, index, data, persist])

  // ---- 计时 ----
  useEffect(() => {
    if (!data) return
    const timer = window.setInterval(() => {
      const left = Math.max(0, Math.round((deadlineRef.current - Date.now()) / 1000))
      setRemaining(left)
      const q = dataRef.current?.questions[indexRef.current]
      if (q) {
        const key = String(q.id)
        timeRef.current[key] = (timeRef.current[key] || 0) + 1
        dirtyRef.current = true
      }
    }, 1000)
    return () => window.clearInterval(timer)
  }, [data])

  // ---- 更新作答 ----
  const updateAnswers = (updater: (prev: Record<string, string[]>) => Record<string, string[]>) => {
    setAnswers((prev) => {
      const next = updater(prev)
      answersRef.current = next
      dirtyRef.current = true
      return next
    })
  }

  const setAnswerFor = (qid: number, value: string[]) => {
    updateAnswers((prev) => {
      const next = { ...prev }
      if (value.length === 0 || (value.length === 1 && value[0] === '')) delete next[String(qid)]
      else next[String(qid)] = value
      return next
    })
  }

  const toggleFlag = (qid: number) => {
    setFlagged((prev) => {
      const next = { ...prev, [String(qid)]: !prev[String(qid)] }
      flaggedRef.current = next
      dirtyRef.current = true
      return next
    })
  }

  const goTo = (i: number) => {
    if (i < 0 || i >= questions.length) return
    setIndex(i)
    setSheetOpen(false)
    dirtyRef.current = true
    if (typeof window !== 'undefined') window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  // ---- 交卷 ----
  const buildCleanAnswers = () => {
    const d = dataRef.current
    const clean: Record<string, { answer: string[]; time_sec: number; flagged: boolean }> = {}
    if (!d) return clean
    for (const q of d.questions) {
      const key = String(q.id)
      const raw = (answersRef.current[key] ?? []).map((v) => v.trim()).filter((v) => v !== '')
      if (raw.length === 0) continue
      const answer = q.type === 'multiple' ? [...new Set(raw)].sort() : raw
      clean[key] = {
        answer,
        time_sec: Math.max(0, Math.round(timeRef.current[key] || 0)),
        flagged: !!flaggedRef.current[key],
      }
    }
    return clean
  }

  const doSubmit = async (grades: Record<string, boolean>, auto = false) => {
    if (submittingRef.current) return
    submittingRef.current = true
    setSubmitting(true)
    setConfirmOpen(false)
    setGradeOpen(false)
    try {
      const clean = buildCleanAnswers()
      const res = await api<{ status: string; report: AttemptReport }>(
        `/attempts/${attemptId}/submit`,
        {
          method: 'POST',
          body: { answers: clean, selfGrades: grades },
        },
      )
      dirtyRef.current = false
      qc.invalidateQueries()
      if (auto) notify('已自动交卷，正在生成成绩报告…', 'info')
      router.replace(`/center/report/${res.report.attempt.id}`)
    } catch (e) {
      submittingRef.current = false
      setSubmitting(false)
      notify(errMsg(e), 'error')
      if (!auto) setConfirmOpen(true)
    }
  }

  const shortAnswered = useMemo(
    () =>
      questions.filter(
        (q) => q.type === 'short' && (answers[String(q.id)] ?? []).some((v) => v.trim() !== ''),
      ),
    [questions, answers],
  )
  const answeredCount = useMemo(
    () =>
      questions.filter((q) => {
        const a = answers[String(q.id)] ?? []
        return a.some((v) => v.trim() !== '')
      }).length,
    [questions, answers],
  )
  const unanswered = questions.length - answeredCount
  const unansweredIndexes = useMemo(
    () =>
      questions
        .map((qq, i) => ({ i, ok: (answers[String(qq.id)] ?? []).some((v) => v.trim() !== '') }))
        .filter((x) => !x.ok)
        .map((x) => x.i),
    [questions, answers],
  )
  const flaggedCount = Object.values(flagged).filter(Boolean).length

  const requestSubmit = () => {
    if (!data || submitting) return
    if (shortAnswered.length > 0) {
      const init: Record<string, boolean> = {}
      for (const q of shortAnswered) init[String(q.id)] = selfGrades[String(q.id)] ?? true
      setSelfGrades(init)
      setGradeOpen(true)
    } else {
      setConfirmOpen(true)
    }
  }

  const submitWithSelfGrades = () => {
    const grades: Record<string, boolean> = {}
    for (const q of shortAnswered) grades[String(q.id)] = selfGrades[String(q.id)] ?? true
    doSubmit(grades)
  }

  // 时间耗尽自动交卷
  useEffect(() => {
    if (!data || expiredRef.current || submittingRef.current) return
    if (remaining <= 0) {
      expiredRef.current = true
      const grades: Record<string, boolean> = {}
      for (const q of data.questions) {
        if (
          q.type === 'short' &&
          (answersRef.current[String(q.id)] ?? []).some((v) => v.trim() !== '')
        )
          grades[String(q.id)] = true
      }
      notify('考试时间已到，正在自动交卷…', 'info')
      doSubmit(grades, true)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [remaining, data])

  // ---- 键盘快捷键 ----
  useEffect(() => {
    if (!data || confirmOpen || gradeOpen) return
    const onKey = (e: KeyboardEvent) => {
      const el = e.target as HTMLElement | null
      if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.isContentEditable))
        return
      if (e.key === 'Escape') {
        setSheetOpen(false)
        return
      }
      const q = dataRef.current?.questions[indexRef.current]
      if (e.key === 'ArrowLeft') {
        e.preventDefault()
        goTo(indexRef.current - 1)
      } else if (e.key === 'ArrowRight') {
        e.preventDefault()
        goTo(indexRef.current + 1)
      } else if (q && (e.key === 'f' || e.key === 'F')) {
        e.preventDefault()
        toggleFlag(q.id)
      } else if (q && (q.type === 'single' || q.type === 'multiple' || q.type === 'judge')) {
        const opts = optionsOf(q)
        const key = (e.key.length === 1 ? e.key : '').toUpperCase()
        let target: string | null = null
        const letterIdx = 'ABCDEFGH'.indexOf(key)
        const numIdx = '12345678'.indexOf(key)
        if (letterIdx >= 0 && letterIdx < opts.length) target = opts[letterIdx].key
        if (numIdx >= 0 && numIdx < opts.length) target = opts[numIdx].key
        if (!target) return
        if (q.type === 'multiple') {
          const cur = answersRef.current[String(q.id)] ?? []
          const next = cur.includes(target)
            ? cur.filter((k) => k !== target)
            : [...cur, target].sort()
          setAnswerFor(q.id, next)
        } else {
          setAnswerFor(q.id, [target])
        }
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data, confirmOpen, gradeOpen])

  // 切题时记录当前题号并标记待保存
  useEffect(() => {
    indexRef.current = index
    if (data) dirtyRef.current = true
  }, [index, data])

  if (loadError) {
    return (
      <div className="runner-error">
        <ErrorBox message={loadError} onRetry={() => router.push('/center')} />
        <Link href="/center" className="btn btn-ghost">
          <Icon name="arrowLeft" size={15} /> 返回个人中心
        </Link>
      </div>
    )
  }
  if (!data) return <Loading label="正在准备试卷…" />
  if (questions.length === 0) {
    return (
      <div className="runner-error">
        <ErrorBox message="这份试卷暂时没有题目" />
        <Link href="/center" className="btn btn-ghost">
          返回个人中心
        </Link>
      </div>
    )
  }
  if (!current) return <Loading />

  const q = current
  const qid = String(q.id)
  const myAns = answers[qid] ?? []
  const opts = optionsOf(q)
  const isFlagged = !!flagged[qid]
  const lowTime = remaining <= 300

  return (
    <div className="runner">
      <header className="runner-top">
        <div className="runner-top-left">
          <Link
            href="/center"
            className="icon-btn"
            title="返回个人中心（进度已自动保存）"
            aria-label="返回个人中心"
          >
            <Icon name="arrowLeft" size={18} />
          </Link>
          <div className="runner-title">
            <div className="runner-title-main">
              <span className="runner-paper-title">{data.paper.title}</span>
              <KindTag kind={data.paper.kind} label={data.paper.kind_label} />
            </div>
            <div className="runner-title-sub">
              {data.exam.name}
              {savedAt && (
                <span className="runner-saved">
                  <Icon name="check" size={12} /> 已自动保存{' '}
                  {new Date(savedAt).toLocaleTimeString('zh-CN', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: false,
                  })}
                </span>
              )}
            </div>
          </div>
        </div>
        <div className={`runner-timer ${lowTime ? 'low' : ''}`} title="剩余时间">
          <Icon name="clock" size={16} />
          <span className="num">{fmtDuration(remaining)}</span>
          <small>剩余</small>
        </div>
        <div className="runner-top-right">
          <button className="btn btn-ghost btn-sm sheet-toggle" onClick={() => setSheetOpen(true)}>
            <Icon name="list" size={15} /> <span className="sheet-toggle-label">答题卡</span>{' '}
            {answeredCount}/{questions.length}
          </button>
          <button className="btn btn-primary btn-sm" onClick={requestSubmit} disabled={submitting}>
            {submitting ? <Spinner size={14} /> : <Icon name="send" size={14} />} 交卷
          </button>
        </div>
      </header>

      <div className="runner-progress">
        <span style={{ width: `${(answeredCount / questions.length) * 100}%` }} />
      </div>

      <div className="runner-body">
        <main className="runner-main">
          <section className="q-card card">
            <div className="q-head">
              <div className="q-head-left">
                <span className="q-index">
                  第 <b className="num">{index + 1}</b> / {questions.length} 题
                </span>
                <span className={`q-type type-${q.type}`}>{TYPE_LABELS[q.type]}</span>
                <span className="q-score num">{q.score} 分</span>
                <span className={`q-diff diff-${q.difficulty}`}>{diffLabel(q.difficulty)}</span>
              </div>
              <button
                className={`flag-btn ${isFlagged ? 'on' : ''}`}
                onClick={() => toggleFlag(q.id)}
                aria-pressed={isFlagged}
              >
                <Icon name="flag" size={15} /> {isFlagged ? '已标记' : '标记'}
              </button>
            </div>

            {q.kp_names.length > 0 && (
              <div className="q-kps">
                {q.kp_names.map((n) => (
                  <span className="chip chip-soft xs" key={n}>
                    {n}
                  </span>
                ))}
              </div>
            )}

            <div className="q-stem">{q.stem}</div>

            {q.type === 'short' ? (
              <div className="q-short">
                <textarea
                  className="input textarea short-input"
                  rows={6}
                  placeholder="在这里写下你的答案。交卷后可与参考答案对照并自评。"
                  value={myAns[0] ?? ''}
                  onChange={(e) =>
                    setAnswerFor(q.id, e.target.value === '' ? [] : [e.target.value])
                  }
                />
                <div className="q-short-hint">
                  <Icon name="lightbulb" size={14} />{' '}
                  简答题不计字数：写出关键要点（名词、步骤、公式）即可；交卷前会有一次参考答案自评。
                </div>
              </div>
            ) : (
              <div className={`q-options ${q.type === 'multiple' ? 'multi' : 'single'}`}>
                {opts.map((opt, i) => {
                  const selected = myAns.includes(opt.key)
                  return (
                    <button
                      key={opt.key}
                      type="button"
                      className={`q-option ${selected ? 'selected' : ''}`}
                      onClick={() => {
                        if (q.type === 'multiple') {
                          const next = selected
                            ? myAns.filter((k) => k !== opt.key)
                            : [...myAns, opt.key].sort()
                          setAnswerFor(q.id, next)
                        } else {
                          setAnswerFor(q.id, [opt.key])
                        }
                      }}
                    >
                      <span className="q-option-key">{opt.key}</span>
                      <span className="q-option-text">{opt.text}</span>
                      <span className="q-option-mark">
                        {q.type === 'multiple' ? (
                          <i className={`sq ${selected ? 'on' : ''}`} />
                        ) : (
                          <i className={`rd ${selected ? 'on' : ''}`} />
                        )}
                        <small className="q-option-hotkey">{String.fromCharCode(65 + i)}</small>
                      </span>
                    </button>
                  )
                })}
                {q.type === 'multiple' && (
                  <div className="q-multi-hint">多选题：选出所有正确选项，少选、错选均不得分。</div>
                )}
              </div>
            )}
          </section>

          <div className="runner-nav">
            <button
              className="btn btn-ghost"
              onClick={() => goTo(index - 1)}
              disabled={index === 0}
            >
              <Icon name="arrowLeft" size={15} /> 上一题
            </button>
            <div className="runner-nav-mid">
              <span>
                已答 {answeredCount} / {questions.length}
              </span>
              {isFlagged && (
                <span className="runner-nav-flag">
                  <Icon name="flag" size={12} /> 已标记，待回看
                </span>
              )}
            </div>
            <button
              className="btn btn-primary"
              onClick={() => (index === questions.length - 1 ? requestSubmit() : goTo(index + 1))}
            >
              {index === questions.length - 1 ? '完成并交卷' : '下一题'}{' '}
              <Icon name="arrowRight" size={15} />
            </button>
          </div>
          <div className="runner-kbd-hint">
            快捷键：← → 切题 · A/B/C/D 选择 · F 标记
            {Object.keys(flagged).length > 0 ? ` · 已标记 ${flaggedCount} 题` : ''}
          </div>
        </main>

        <aside className={`sheet ${sheetOpen ? 'open' : ''}`}>
          <div className="sheet-head">
            <div>
              <b>答题卡</b>
              <span className="muted">
                已答 {answeredCount} · 未答 {unanswered} · 标记{' '}
                {Object.values(flagged).filter(Boolean).length}
              </span>
            </div>
            <button
              className="icon-btn sheet-close"
              onClick={() => setSheetOpen(false)}
              aria-label="收起答题卡"
            >
              <Icon name="x" size={18} />
            </button>
          </div>
          <div className="sheet-grid">
            {questions.map((qq, i) => {
              const a = (answers[String(qq.id)] ?? []).some((v) => v.trim() !== '')
              const f = !!flagged[String(qq.id)]
              return (
                <button
                  key={qq.id}
                  type="button"
                  className={`sheet-cell ${i === index ? 'current' : ''} ${a ? 'answered' : ''} ${f ? 'flagged' : ''}`}
                  onClick={() => goTo(i)}
                  title={`第 ${i + 1} 题 · ${TYPE_LABELS[qq.type]}`}
                >
                  {i + 1}
                  {f && <i className="flag-dot" />}
                </button>
              )
            })}
          </div>
          <div className="sheet-legend">
            <span>
              <i className="lg answered" /> 已答
            </span>
            <span>
              <i className="lg" /> 未答
            </span>
            <span>
              <i className="lg current" /> 当前
            </span>
            <span>
              <i className="lg flagged" /> 标记
            </span>
          </div>
          <button
            className="btn btn-primary btn-block"
            onClick={requestSubmit}
            disabled={submitting}
          >
            {submitting ? <Spinner size={15} /> : <Icon name="send" size={15} />} 交卷并查看报告
          </button>
          <p className="sheet-tip">作答进度会自动保存；即使现在关闭页面，回来也能接着做。</p>
        </aside>
        {sheetOpen && <div className="sheet-mask" onClick={() => setSheetOpen(false)} />}
      </div>

      {/* 交卷确认 */}
      <Modal
        open={confirmOpen}
        onClose={() => !submitting && setConfirmOpen(false)}
        title="确认交卷？"
        width={440}
        footer={
          <>
            <button
              className="btn btn-ghost"
              onClick={() => setConfirmOpen(false)}
              disabled={submitting}
            >
              再检查一下
            </button>
            <button className="btn btn-primary" onClick={() => doSubmit({})} disabled={submitting}>
              {submitting ? <Spinner size={15} /> : <Icon name="check" size={15} />} 确认交卷
            </button>
          </>
        }
      >
        <div className="confirm-body">
          {unanswered > 0 ? (
            <>
              <p className="confirm-warn">
                <Icon name="alert" size={16} />
                <span>
                  还有 <b>{unanswered}</b> 题未作答，未作答的题将按 0 分计。点题号可直接跳过去：
                </span>
              </p>
              <div className="confirm-jump" aria-label="未作答题号">
                {unansweredIndexes.map((i) => (
                  <button
                    key={i}
                    type="button"
                    className="confirm-jump-item num"
                    onClick={() => {
                      setConfirmOpen(false)
                      goTo(i)
                    }}
                    title={`跳到第 ${i + 1} 题`}
                  >
                    {i + 1}
                  </button>
                ))}
              </div>
            </>
          ) : (
            <p className="confirm-ok">
              <Icon name="check" size={16} /> 全部 {questions.length} 题已作答。
            </p>
          )}
          {flaggedCount > 0 && (
            <p className="confirm-flagged">
              <Icon name="flag" size={15} /> 还有 {flaggedCount} 题被标记待回看。
            </p>
          )}
          <p className="confirm-text">交卷后会立即判分，并更新知识点掌握度、错题本与复习排期。</p>
        </div>
      </Modal>

      {/* 简答题自评 */}
      <Modal
        open={gradeOpen}
        onClose={() => !submitting && setGradeOpen(false)}
        title="简答题自评"
        width={640}
        footer={
          <>
            <button
              className="btn btn-ghost"
              onClick={() => setGradeOpen(false)}
              disabled={submitting}
            >
              返回检查
            </button>
            <button
              className="btn btn-primary"
              onClick={submitWithSelfGrades}
              disabled={submitting}
            >
              {submitting ? <Spinner size={15} /> : <Icon name="check" size={15} />} 提交自评并交卷
            </button>
          </>
        }
      >
        <div className="grade-body">
          {unanswered > 0 && (
            <p className="confirm-warn">
              <Icon name="alert" size={16} />
              <span>
                还有 <b>{unanswered}</b> 题未作答，未作答的题将按 0 分计。
              </span>
            </p>
          )}
          <p className="muted">对照参考答案，判断你的作答是否答到了关键要点：</p>
          {shortAnswered.map((sq) => {
            const ok = selfGrades[String(sq.id)] ?? true
            return (
              <div className="grade-item" key={sq.id}>
                <div className="grade-stem">
                  <b>
                    第 {sq.index} 题 · {sq.score} 分
                  </b>
                  <span>{sq.stem}</span>
                </div>
                <div className="grade-answer">
                  <div>
                    <span className="grade-label">你的答案</span>
                    <p>{answers[String(sq.id)]?.[0]}</p>
                  </div>
                  <div>
                    <span className="grade-label">参考答案</span>
                    <p>{sq.reference_answer || '（暂无参考答案）'}</p>
                  </div>
                </div>
                <div className="grade-toggle">
                  <button
                    type="button"
                    className={`seg-item ${ok ? 'active jade' : ''}`}
                    onClick={() => setSelfGrades((g) => ({ ...g, [String(sq.id)]: true }))}
                  >
                    <Icon name="check" size={14} /> 答对了
                  </button>
                  <button
                    type="button"
                    className={`seg-item ${!ok ? 'active rose' : ''}`}
                    onClick={() => setSelfGrades((g) => ({ ...g, [String(sq.id)]: false }))}
                  >
                    <Icon name="x" size={14} /> 没答对
                  </button>
                </div>
              </div>
            )
          })}
        </div>
      </Modal>
    </div>
  )
}
