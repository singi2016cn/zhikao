'use client'

import { useMemo, useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useCurrentExam } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Empty, ErrorBox, Loading, Modal, Spinner, Tabs } from '../components/ui'
import { ERROR_TYPE_LABELS, TYPE_LABELS } from '../lib/constants'
import { fmtDate, relTime } from '../lib/format'
import type { Mistake, MistakeListResponse } from '../types'

type StatusTab = 'open' | 'mastered' | 'all'

export default function Mistakes() {
  const { exam, examId, isLoading: examLoading } = useCurrentExam()
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)

  const [tab, setTab] = useState<StatusTab>('open')
  const [query, setQuery] = useState('')
  const [expanded, setExpanded] = useState<number | null>(null)
  const [noteDraft, setNoteDraft] = useState<Record<number, string>>({})
  const [busyId, setBusyId] = useState<number | null>(null)
  const [starting, setStarting] = useState<string | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<Mistake | null>(null)

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['mistakes', examId],
    queryFn: () => api<MistakeListResponse>(`/exams/${examId}/mistakes`),
    enabled: !!examId,
  })

  const mistakes = data?.mistakes ?? []
  const stats = data?.stats

  const filtered = useMemo(() => {
    const kw = query.trim().toLowerCase()
    return mistakes.filter((m) => {
      if (tab !== 'all' && m.status !== tab) return false
      if (!kw) return true
      const q = m.question
      const hay = [
        q?.stem ?? '',
        q?.explanation ?? '',
        ...(q?.kp_names ?? []),
        m.note ?? '',
        m.error_type_label ?? '',
      ]
        .join(' ')
        .toLowerCase()
      return hay.includes(kw)
    })
  }, [mistakes, tab, query])

  const refresh = () => {
    qc.invalidateQueries({ queryKey: ['mistakes', examId] })
  }

  const patch = async (m: Mistake, body: Record<string, unknown>, okMsg?: string) => {
    setBusyId(m.id)
    try {
      await api(`/mistakes/${m.id}`, { method: 'PATCH', body })
      if (okMsg) notify(okMsg)
      refresh()
    } catch (e) {
      notify(errMsg(e), 'error')
    } finally {
      setBusyId(null)
    }
  }

  const doDelete = async () => {
    if (!deleteTarget) return
    setBusyId(deleteTarget.id)
    try {
      await api(`/mistakes/${deleteTarget.id}`, { method: 'DELETE' })
      notify('已移出错题本')
      setDeleteTarget(null)
      setExpanded(null)
      refresh()
    } catch (e) {
      notify(errMsg(e), 'error')
    } finally {
      setBusyId(null)
    }
  }

  const startMistakePaper = async (key: string, questionIds?: number[]) => {
    if (!examId) return
    setStarting(key)
    try {
      const body: Record<string, unknown> = { kind: 'mistake', source: 'bank' }
      if (questionIds) body.question_ids = questionIds
      const { paper } = await api<{ paper: { id: number } }>(`/exams/${examId}/papers`, {
        method: 'POST',
        body,
      })
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setStarting(null)
    }
  }

  if (examLoading) return <Loading />
  if (!exam || !examId) {
    return (
      <div className="page">
        <Empty
          icon="book"
          title="还没有添加想学习的考试"
          desc="去首页「考试分类」挑选想备考的考试，完成一套试卷后答错的题目会自动收进错题本。"
        >
          <Link href="/#directory" className="btn btn-primary">
            <Icon name="search" size={15} /> 去添加考试
          </Link>
        </Empty>
      </div>
    )
  }

  const openCount = stats?.open ?? 0

  return (
    <div className="page">
      <div className="page-head">
        <div>
          <div className="eyebrow">{exam.name}</div>
          <h1 className="page-title">错题本</h1>
          <p className="page-sub">每道错题都标了错因；重新做对，连续两次就能把它从待攻克里划掉。</p>
        </div>
        <div className="page-actions">
          <button
            className="btn btn-primary"
            onClick={() => startMistakePaper('all')}
            disabled={starting !== null || openCount === 0}
            title={openCount === 0 ? '暂无待攻克的错题' : ''}
          >
            {starting === 'all' ? <Spinner size={15} /> : <Icon name="refresh" size={15} />}
            {starting === 'all' ? '正在组卷…' : `重做全部错题（${openCount}）`}
          </button>
        </div>
      </div>

      <section className="mistake-stats">
        <div className="mistake-stat card">
          <span className="stat-label">待攻克</span>
          <div className="stat-value num rose">{stats?.open ?? 0}</div>
          <span className="stat-note">连续答对 2 次自动移出</span>
        </div>
        <div className="mistake-stat card">
          <span className="stat-label">已攻克</span>
          <div className="stat-value num jade">{stats?.mastered ?? 0}</div>
          <span className="stat-note">已掌握并可随时回看</span>
        </div>
        <div className="mistake-stat card">
          <span className="stat-label">累计做错</span>
          <div className="stat-value num">{stats?.wrong_total ?? 0}</div>
          <span className="stat-note">同一题重复做错会累计次数</span>
        </div>
      </section>

      <div className="toolbar card">
        <Tabs<StatusTab>
          value={tab}
          onChange={(v) => {
            setTab(v)
            setExpanded(null)
          }}
          tabs={[
            { key: 'open', label: `待攻克 ${stats?.open ?? 0}` },
            { key: 'mastered', label: `已掌握 ${stats?.mastered ?? 0}` },
            { key: 'all', label: `全部 ${stats?.total ?? 0}` },
          ]}
        />
        <div className="search-box">
          <Icon name="search" size={15} />
          <input
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="搜索题干、知识点、笔记…"
          />
          {query && (
            <button className="icon-btn xs" onClick={() => setQuery('')} aria-label="清空搜索">
              <Icon name="x" size={13} />
            </button>
          )}
        </div>
      </div>

      {isLoading ? (
        <Loading label="正在翻阅错题本…" />
      ) : error ? (
        <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />
      ) : filtered.length === 0 ? (
        <Empty
          icon={tab === 'open' ? 'award' : 'mistakes'}
          title={
            tab === 'open'
              ? query
                ? '没有匹配的错题'
                : '错题本清空了'
              : query
                ? '没有匹配的错题'
                : '还没有这类记录'
          }
          desc={
            tab === 'open'
              ? query
                ? '换个关键词试试。'
                : '没有待攻克的错题，保持这个状态。'
              : query
                ? '换个关键词试试。'
                : '做完试卷后，答错或未作答的题目会自动收进错题本。'
          }
        >
          {tab === 'open' && !query && mistakes.length > 0 && (
            <button className="btn btn-ghost" onClick={() => setTab('mastered')}>
              看看已攻克的错题
            </button>
          )}
        </Empty>
      ) : (
        <div className="mistake-list">
          {filtered.map((m) => {
            const q = m.question
            const open = expanded === m.id
            const noteVal = noteDraft[m.id] ?? m.note ?? ''
            const busy = busyId === m.id
            return (
              <article className={`mistake-card card ${open ? 'open' : ''} ${m.status}`} key={m.id}>
                <div
                  className="mistake-head"
                  role="button"
                  tabIndex={0}
                  onClick={() => {
                    setExpanded(open ? null : m.id)
                    if (!open) setNoteDraft((d) => ({ ...d, [m.id]: m.note ?? '' }))
                  }}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                      e.preventDefault()
                      setExpanded(open ? null : m.id)
                      if (!open) setNoteDraft((d) => ({ ...d, [m.id]: m.note ?? '' }))
                    }
                  }}
                >
                  <span className={`mistake-status ${m.status}`}>
                    <Icon name={m.status === 'mastered' ? 'check' : 'refresh'} size={15} />
                  </span>
                  <div className="mistake-main">
                    <div className="mistake-tags">
                      <span className={`q-type type-${q?.type ?? 'single'}`}>
                        {TYPE_LABELS[q?.type ?? 'single']}
                      </span>
                      <span className="pill pill-muted">答错 {m.wrong_count} 次</span>
                      {m.error_type_label && (
                        <span className="chip chip-warm xs">{m.error_type_label}</span>
                      )}
                      {m.status === 'open' && m.resolve_streak > 0 && (
                        <span className="chip chip-jade xs">已连续答对 {m.resolve_streak} 次</span>
                      )}
                      {m.status === 'mastered' && <span className="pill pill-jade">已掌握</span>}
                    </div>
                    <div className="mistake-stem">{q?.stem ?? '（题目已删除）'}</div>
                    <div className="mistake-meta">
                      <span>{q?.chapter_name?.replace(/^第\d+章\s*/, '') ?? '未分章'}</span>
                      {q?.kp_names?.slice(0, 3).map((n) => (
                        <span key={n}>· {n}</span>
                      ))}
                      <span>· 最近做错 {relTime(m.last_wrong_at)}</span>
                      {m.note && <span className="mistake-note-flag">· 有笔记</span>}
                    </div>
                  </div>
                  <Icon name={open ? 'chevronDown' : 'chevronRight'} size={18} className="muted" />
                </div>

                {open && q && (
                  <div className="mistake-body">
                    <div className="mistake-question">
                      <div className="review-stem">{q.stem}</div>
                      {q.type === 'short' ? (
                        <div className="review-short">
                          <div className="review-answer-box ref">
                            <span className="grade-label">参考答案</span>
                            <p>{q.reference_answer || '（暂无参考答案）'}</p>
                          </div>
                        </div>
                      ) : (
                        <div className="review-options">
                          {(q.options.length > 0
                            ? q.options
                            : q.type === 'judge'
                              ? [
                                  { key: 'A', text: '正确' },
                                  { key: 'B', text: '错误' },
                                ]
                              : []
                          ).map((opt) => {
                            const ok = q.answer.includes(opt.key)
                            return (
                              <div className={`review-option ${ok ? 'correct' : ''}`} key={opt.key}>
                                <span className="q-option-key">{opt.key}</span>
                                <span className="review-option-text">{opt.text}</span>
                                {ok && (
                                  <span className="review-option-tags">
                                    <span className="opt-tag right">正确答案</span>
                                  </span>
                                )}
                              </div>
                            )
                          })}
                        </div>
                      )}
                      {q.type !== 'short' && (
                        <div className="review-answer-line">
                          <span>
                            正确答案：<b className="ok">{q.answer.join('')}</b>
                          </span>
                        </div>
                      )}
                    </div>

                    {q.explanation && (
                      <div className="review-explain">
                        <span className="review-explain-title">
                          <Icon name="lightbulb" size={14} /> 解析
                        </span>
                        <p>{q.explanation}</p>
                      </div>
                    )}

                    <div className="mistake-edit">
                      <div className="mistake-edit-col">
                        <label className="field-label">错因归类</label>
                        <div className="err-chips">
                          {Object.entries(ERROR_TYPE_LABELS).map(([key, label]) => (
                            <button
                              key={key}
                              type="button"
                              className={`chip-btn ${m.error_type === key ? 'on' : ''}`}
                              onClick={() =>
                                patch(
                                  m,
                                  { error_type: m.error_type === key ? null : key },
                                  '错因已更新',
                                )
                              }
                              disabled={busy}
                            >
                              {label}
                            </button>
                          ))}
                        </div>
                      </div>
                      <div className="mistake-edit-col grow">
                        <label className="field-label">我的笔记</label>
                        <div className="note-row">
                          <textarea
                            className="input textarea"
                            rows={2}
                            value={noteVal}
                            onChange={(e) =>
                              setNoteDraft((d) => ({ ...d, [m.id]: e.target.value }))
                            }
                            placeholder="记下易错点、记忆口诀或下次要注意的地方…"
                          />
                          <button
                            className="btn btn-ghost btn-sm"
                            disabled={busy || noteVal === (m.note ?? '')}
                            onClick={() => patch(m, { note: noteVal }, '笔记已保存')}
                          >
                            <Icon name="check" size={14} /> 保存笔记
                          </button>
                        </div>
                      </div>
                    </div>

                    {m.history.length > 0 && (
                      <div className="mistake-history">
                        <span className="field-label">作答记录（最近 {m.history.length} 次）</span>
                        <div className="history-list">
                          {m.history.map((h, i) => (
                            <span className={`history-item ${h.correct ? 'ok' : 'bad'}`} key={i}>
                              <Icon name={h.correct ? 'check' : 'x'} size={12} />
                              {Array.isArray(h.answer) && h.answer.length > 0
                                ? h.answer.join(' ')
                                : '未作答'}
                              <small>{fmtDate(h.at, true)}</small>
                            </span>
                          ))}
                        </div>
                      </div>
                    )}

                    <div className="mistake-actions">
                      <button
                        className="btn btn-primary btn-sm"
                        onClick={() => startMistakePaper(`one-${m.id}`, [m.question_id])}
                        disabled={starting !== null}
                      >
                        {starting === `one-${m.id}` ? (
                          <Spinner size={14} />
                        ) : (
                          <Icon name="play" size={14} />
                        )}{' '}
                        重做此题
                      </button>
                      {m.status === 'open' ? (
                        <button
                          className="btn btn-ghost btn-sm"
                          onClick={() => patch(m, { status: 'mastered' }, '已标记为掌握')}
                          disabled={busy}
                        >
                          <Icon name="check" size={14} /> 我已掌握，移出待攻克
                        </button>
                      ) : (
                        <button
                          className="btn btn-ghost btn-sm"
                          onClick={() => patch(m, { status: 'open' }, '已重新加入待攻克')}
                          disabled={busy}
                        >
                          <Icon name="refresh" size={14} /> 重新加入待攻克
                        </button>
                      )}
                      <button
                        className="btn btn-ghost btn-sm danger"
                        onClick={() => setDeleteTarget(m)}
                        disabled={busy}
                      >
                        <Icon name="trash" size={14} /> 移出错题本
                      </button>
                    </div>
                  </div>
                )}
              </article>
            )
          })}
        </div>
      )}

      <Modal
        open={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        title="移出错题本"
        width={420}
        footer={
          <>
            <button
              className="btn btn-ghost"
              onClick={() => setDeleteTarget(null)}
              disabled={busyId === deleteTarget?.id}
            >
              取消
            </button>
            <button
              className="btn btn-danger"
              onClick={doDelete}
              disabled={busyId === deleteTarget?.id}
            >
              {busyId === deleteTarget?.id ? (
                <Spinner size={15} />
              ) : (
                <Icon name="trash" size={15} />
              )}{' '}
              移出
            </button>
          </>
        }
      >
        <p className="confirm-text">移出后，这道题不再出现在错题本中（题目本身仍保留在题库里）。</p>
      </Modal>
    </div>
  )
}
