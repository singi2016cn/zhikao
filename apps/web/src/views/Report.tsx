'use client'

import { useEffect, useMemo, useState } from 'react'
import Link from 'next/link'
import { useParams, useRouter } from 'next/navigation'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useAiSettings } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import {
  Donut,
  Empty,
  ErrorBox,
  KindTag,
  LevelBadge,
  Loading,
  MasteryBar,
  PassScale,
  Ring,
  Spinner,
  Tabs,
} from '../components/ui'
import { ERROR_TYPE_COLORS, ERROR_TYPE_LABELS, TYPE_LABELS } from '../lib/constants'
import { fmtDate, fmtDuration, fmtDurationText, fmtScore } from '../lib/format'
import type { AttemptReport, ReportQuestion } from '../types'

type QFilter = 'wrong' | 'correct' | 'unanswered' | 'all'

export default function Report() {
  const params = useParams<{ attemptId: string }>()
  const attemptId = Number(params?.attemptId)
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)
  const user = useUi((s) => s.user)
  const ai = useAiSettings()
  const aiConfigured = ai.data?.configured ?? false

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['attempt', attemptId],
    queryFn: () =>
      api<{ status: string; report?: AttemptReport; runner?: unknown }>(`/attempts/${attemptId}`),
    enabled: Number.isFinite(attemptId),
  })

  const [filter, setFilter] = useState<QFilter>('wrong')
  const [filterTouched, setFilterTouched] = useState(false)
  const [aiBusy, setAiBusy] = useState<string | null>(null)
  const [actionBusy, setActionBusy] = useState<string | null>(null)
  const [showAllKps, setShowAllKps] = useState(false)

  const report = data?.report

  // 简答题自评结果未落库前的兜底：用 kp_effects 等字段不需要额外处理

  const errorCounts = useMemo(() => {
    if (!report) return []
    const ec = report.attempt.analysis?.error_type_counts ?? {}
    return Object.entries(ec)
      .map(([type, v]) => ({
        type,
        label: v.label || ERROR_TYPE_LABELS[type] || type,
        count: v.count,
        color: ERROR_TYPE_COLORS[type] ?? '#8A8375',
      }))
      .filter((d) => d.count > 0)
      .sort((a, b) => b.count - a.count)
  }, [report])

  const grouped = useMemo(() => {
    const qs = report?.questions ?? []
    return {
      wrong: qs.filter((q) => q.answered && !q.is_correct),
      correct: qs.filter((q) => q.is_correct),
      unanswered: qs.filter((q) => !q.answered),
      all: qs,
    }
  }, [report])

  if (isLoading) return <PageLoading />
  if (error) {
    return (
      <div className="page">
        <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />
      </div>
    )
  }
  if (!report) {
    if (data?.status === 'in_progress') {
      return (
        <div className="page">
          <Empty
            icon="clock"
            title="这份试卷还没有交卷"
            desc="继续作答并交卷后，这里会生成成绩报告与诊断。"
          >
            <Link href={`/run/${attemptId}`} className="btn btn-primary">
              <Icon name="play" size={15} /> 继续作答
            </Link>
          </Empty>
        </div>
      )
    }
    return (
      <div className="page">
        <ErrorBox message="没有找到这次作答记录" />
      </div>
    )
  }

  const { attempt, paper, exam, questions } = report
  const analysis = attempt.analysis
  const aiAnalysis = attempt.ai_analysis
  const accuracy = attempt.total_score > 0 ? (attempt.score / attempt.total_score) * 100 : 0
  const passed = attempt.score >= paper.pass_score

  const start = async (key: string, makePaper: () => Promise<{ paper: { id: number } }>) => {
    setActionBusy(key)
    try {
      const { paper: p } = await makePaper()
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${p.id}/start`, {
        method: 'POST',
      })
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setActionBusy(null)
    }
  }

  const trainTargeted = () =>
    start('targeted', () =>
      api(`/exams/${exam.id}/papers`, {
        method: 'POST',
        body: {
          kind: 'targeted',
          source: 'hybrid',
          counts: { single: 8, multiple: 1, judge: 1, short: 0 },
          duration_min: 15,
        },
      }),
    )

  const redoMistakes = () =>
    start('mistake', () =>
      api(`/exams/${exam.id}/papers`, {
        method: 'POST',
        body: { kind: 'mistake', source: 'bank' },
      }),
    )

  // ---- AI 诊断 ----
  const runAiDirect = async () => {
    setAiBusy('direct')
    try {
      await api(`/attempts/${attempt.id}/ai-analysis`, { method: 'POST', body: { mode: 'direct' } })
      notify('AI 诊断已生成')
      await refetch()
      qc.invalidateQueries({ queryKey: ['dashboard'] })
    } catch (e) {
      notify(errMsg(e), 'error')
    } finally {
      setAiBusy(null)
    }
  }

  // kp effects
  const changed = attempt.kp_effects.filter((k) => Math.abs(k.after - k.before) >= 1)
  const improved = [...changed]
    .filter((k) => k.after > k.before)
    .sort((a, b) => b.after - b.before - (a.after - a.before))
  const declined = [...changed]
    .filter((k) => k.after < k.before)
    .sort((a, b) => a.after - a.before - (b.after - b.before))
  const kpList = showAllKps ? attempt.kp_effects : [...improved, ...declined].slice(0, 10)

  const wrongTotal = grouped.wrong.length + grouped.unanswered.length
  // 没有错题但存在未作答时，默认展示「未答」而不是空的「错题」页
  const activeFilter: QFilter =
    !filterTouched &&
    filter === 'wrong' &&
    grouped.wrong.length === 0 &&
    grouped.unanswered.length > 0
      ? 'unanswered'
      : filter

  return (
    <div className="page report-page">
      <div className="breadcrumb">
        <Link href="/center" className="link">
          <Icon name="arrowLeft" size={14} /> 个人中心
        </Link>
      </div>

      {/* 成绩主卡 */}
      <section className={`report-hero card ${passed ? 'passed' : 'failed'}`}>
        <div className="report-hero-main">
          <div className="eyebrow">
            <KindTag kind={paper.kind} label={paper.kind_label} /> ·{' '}
            {fmtDate(attempt.submitted_at, true)}
          </div>
          <h1 className="report-title">{paper.title}</h1>
          <p className="report-headline">{analysis.headline}</p>

          <div className="report-score-row">
            <div className="report-score">
              <span className="num">{fmtScore(attempt.score)}</span>
              <small>/ {fmtScore(attempt.total_score)} 分</small>
            </div>
            <div className="report-pass">
              <span className={`pill ${passed ? 'pill-jade' : 'pill-rose'}`}>
                <Icon name={passed ? 'check' : 'x'} size={13} /> {passed ? '通过' : '未通过'}
              </span>
              <span className="muted small">
                及格线 {fmtScore(paper.pass_score)} 分（{Math.round(exam.pass_ratio * 100)}%）
              </span>
            </div>
          </div>

          <PassScale
            score={attempt.score}
            total={attempt.total_score}
            pass={paper.pass_score}
            height={10}
          />

          <div className="report-meta">
            <span>
              <i className="dot jade" /> 答对 <b className="num">{attempt.correct_count}</b> 题
            </span>
            <span>
              <i className="dot rose" /> 答错 <b className="num">{attempt.wrong_count}</b> 题
            </span>
            <span>
              <i className="dot muted" /> 未答 <b className="num">{analysis.unanswered}</b> 题
            </span>
            <span>
              <Icon name="clock" size={14} /> 用时{' '}
              <b className="num">{fmtDurationText(attempt.duration_sec)}</b>
            </span>
            <span>
              <Icon name="layers" size={14} /> {questions.length} 题 / 满分{' '}
              {fmtScore(attempt.total_score)}
            </span>
          </div>
        </div>
        <div className="report-hero-side">
          <Ring
            value={accuracy}
            size={148}
            stroke={11}
            color={passed ? 'var(--jade)' : 'var(--accent)'}
          >
            <div className="ring-num">
              {Math.round(accuracy)}
              <small>%</small>
            </div>
            <div className="ring-cap">得分率</div>
          </Ring>
          <div className="report-hero-actions">
            <button
              className="btn btn-primary"
              onClick={trainTargeted}
              disabled={actionBusy !== null}
            >
              {actionBusy === 'targeted' ? <Spinner size={15} /> : <Icon name="target" size={15} />}
              {actionBusy === 'targeted' ? '组卷中…' : '再次靶向训练'}
            </button>
            <button className="btn btn-ghost" onClick={redoMistakes} disabled={actionBusy !== null}>
              {actionBusy === 'mistake' ? <Spinner size={15} /> : <Icon name="refresh" size={15} />}
              重做错题
            </button>
          </div>
        </div>
      </section>

      {/* 章节得分 + 错误类型 */}
      <section className="report-grid">
        <div className="card card-pad">
          <div className="card-head">
            <div>
              <h3 className="card-title">章节得分</h3>
              <p className="card-sub">按知识点所属章节统计本次作答</p>
            </div>
          </div>
          {analysis.chapter_stats.length === 0 ? (
            <Empty icon="layers" title="暂无章节统计" />
          ) : (
            <div className="chapter-stats">
              {analysis.chapter_stats.map((cs) => {
                const rate = Math.round(cs.rate * 100)
                return (
                  <div className="chapter-stat" key={cs.chapter_id}>
                    <div className="chapter-stat-head">
                      <span className="chapter-stat-name">{cs.name}</span>
                      <span className="num chapter-stat-val">
                        {cs.correct}/{cs.total} · {rate}%
                      </span>
                    </div>
                    <div className="chapter-stat-bar">
                      <MasteryBar
                        value={rate}
                        level={
                          rate >= 80
                            ? 'mastered'
                            : rate >= 60
                              ? 'familiar'
                              : rate >= 40
                                ? 'learning'
                                : 'weak'
                        }
                        height={7}
                      />
                    </div>
                  </div>
                )
              })}
            </div>
          )}
        </div>

        <div className="card card-pad">
          <div className="card-head">
            <div>
              <h3 className="card-title">错误类型分布</h3>
              <p className="card-sub">错题原因自动归类，找出丢分的真正原因</p>
            </div>
          </div>
          {errorCounts.length === 0 ? (
            <Empty icon="award" title="全卷无错题" desc="这次答得很稳，继续保持。" />
          ) : (
            <div className="error-dist">
              <Donut
                data={errorCounts.map((e) => ({ label: e.label, value: e.count, color: e.color }))}
                size={132}
                thickness={16}
              >
                <div className="ring-num sm">{wrongTotal}</div>
                <div className="ring-cap xs">错题</div>
              </Donut>
              <div className="error-legend">
                {errorCounts.map((e) => (
                  <div className="error-legend-item" key={e.type}>
                    <i className="dot" style={{ background: e.color }} />
                    <span className="error-legend-label">{e.label}</span>
                    <b className="num">{e.count}</b>
                    <small className="muted">
                      {Math.round((e.count / Math.max(1, wrongTotal)) * 100)}%
                    </small>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      </section>

      {/* 掌握度变化 */}
      <section className="card card-pad">
        <div className="card-head">
          <div>
            <h3 className="card-title">知识点掌握度变化</h3>
            <p className="card-sub">本次作答后，系统按贝叶斯加权更新了每个相关知识点的掌握度</p>
          </div>
          {attempt.kp_effects.length > 10 && (
            <button className="link" onClick={() => setShowAllKps((v) => !v)}>
              {showAllKps ? '收起' : `展开全部 ${attempt.kp_effects.length} 个`}
            </button>
          )}
        </div>
        <div className="kp-change-wrap">
          {(showAllKps ? attempt.kp_effects : kpList).length === 0 ? (
            <Empty icon="map" title="本次没有涉及知识点" />
          ) : (
            <div className="kp-change-list">
              {(showAllKps ? attempt.kp_effects : kpList).map((k) => {
                const delta = Math.round((k.after - k.before) * 10) / 10
                return (
                  <div className="kp-change" key={k.kp_id}>
                    <div className="kp-change-top">
                      <span className="kp-change-name">{k.name}</span>
                      <LevelBadge level={k.level} />
                    </div>
                    <div className="kp-change-bar">
                      <MasteryBar value={k.before} level="untouched" height={5} />
                      <MasteryBar value={k.after} level={k.level} height={5} />
                    </div>
                    <div className="kp-change-num">
                      <span className="muted num">{Math.round(k.before)}%</span>
                      <Icon name="arrowRight" size={13} className="muted" />
                      <b className="num">{Math.round(k.after)}%</b>
                      <span className={`delta ${delta > 0 ? 'up' : delta < 0 ? 'down' : ''}`}>
                        {delta > 0 ? '+' : ''}
                        {delta}
                      </span>
                    </div>
                  </div>
                )
              })}
            </div>
          )}
        </div>
        {(analysis.newly_mastered.length > 0 || analysis.improved.length > 0) && (
          <div className="kp-highlights">
            {analysis.newly_mastered.length > 0 && (
              <div className="kp-highlight-row">
                <span className="pill pill-jade">
                  <Icon name="award" size={13} /> 新掌握 {analysis.newly_mastered.length} 个
                </span>
                <span className="muted">{analysis.newly_mastered.join('、')}</span>
              </div>
            )}
            {analysis.improved.length > 0 && (
              <div className="kp-highlight-row">
                <span className="pill pill-blue">
                  <Icon name="chart" size={13} /> 进步明显
                </span>
                <span className="muted">
                  {analysis.improved
                    .slice(0, 6)
                    .map((i) => `${i.name} +${Math.round(i.after - i.before)}%`)
                    .join('、')}
                </span>
              </div>
            )}
          </div>
        )}
      </section>

      {/* 薄弱点 + 建议 */}
      <section className="report-grid">
        <div className="card card-pad">
          <div className="card-head">
            <div>
              <h3 className="card-title">本次暴露的薄弱点</h3>
              <p className="card-sub">优先回炉这些知识点，再练下一套</p>
            </div>
          </div>
          {analysis.weak_points.length === 0 ? (
            <Empty icon="target" title="没有明显薄弱点" desc="相关知识点都答得不错。" />
          ) : (
            <div className="weak-list compact">
              {analysis.weak_points.map((w) => (
                <Link href={`/center/mastery?kp=${w.kp_id}`} key={w.kp_id} className="weak-item">
                  <span className="weak-main">
                    <span className="weak-name">{w.name}</span>
                    <MasteryBar value={w.mastery} level={w.level} />
                  </span>
                  <span className="weak-side">
                    <span className="weak-pct num">{Math.round(w.mastery)}%</span>
                    <LevelBadge level={w.level} />
                  </span>
                </Link>
              ))}
            </div>
          )}
        </div>

        <div className="card card-pad">
          <div className="card-head">
            <div>
              <h3 className="card-title">下一步学习建议</h3>
              <p className="card-sub">基于本地规则生成，可结合 AI 诊断一起看</p>
            </div>
          </div>
          <ul className="suggest-list">
            {analysis.suggestions.map((s, i) => (
              <li key={i}>
                <span className="suggest-idx num">{i + 1}</span>
                <span>{s}</span>
              </li>
            ))}
          </ul>
        </div>
      </section>

      {/* AI 诊断 */}
      <section className="card card-pad ai-report">
        <div className="card-head">
          <div>
            <h3 className="card-title">
              <Icon name="sparkles" size={17} /> AI 深度诊断
            </h3>
            <p className="card-sub">让模型逐题分析错因、给出一周提升方案与下一步行动</p>
          </div>
          {aiAnalysis && (
            <span className="chip chip-soft">
              {aiAnalysis.model} · {fmtDate(aiAnalysis.generated_at, true)}
            </span>
          )}
        </div>

        {aiAnalysis ? (
          <div className="ai-result">
            <div className="ai-overall">
              <span className="ai-quote">“</span>
              <p>{aiAnalysis.overall}</p>
            </div>
            {Object.keys(aiAnalysis.error_types ?? {}).length > 0 && (
              <div className="ai-error-types">
                {Object.entries(aiAnalysis.error_types).map(([type, v]) => (
                  <div className="ai-error-item" key={type}>
                    <span
                      className="ai-error-label"
                      style={{ borderColor: ERROR_TYPE_COLORS[type] ?? 'var(--border-strong)' }}
                    >
                      {v.label || ERROR_TYPE_LABELS[type] || type}
                    </span>
                    <span className="ai-error-comment">{v.comment}</span>
                  </div>
                ))}
              </div>
            )}
            {aiAnalysis.advice.length > 0 && (
              <div className="ai-block">
                <div className="ai-block-title">
                  <Icon name="lightbulb" size={15} /> 提升建议
                </div>
                <ol className="ai-advice">
                  {aiAnalysis.advice.map((a, i) => (
                    <li key={i}>{a}</li>
                  ))}
                </ol>
              </div>
            )}
            {aiAnalysis.focus_kp_ids.length > 0 && (
              <div className="ai-block">
                <div className="ai-block-title">
                  <Icon name="target" size={15} /> 重点关注知识点
                </div>
                <div className="ai-focus">
                  {aiAnalysis.focus_kp_ids.map((id) => {
                    const k = attempt.kp_effects.find((e) => e.kp_id === id)
                    return (
                      <Link href={`/center/mastery?kp=${id}`} className="chip chip-soft" key={id}>
                        {k?.name ?? `知识点 #${id}`}
                      </Link>
                    )
                  })}
                </div>
              </div>
            )}
            {aiAnalysis.next_step && (
              <div className="ai-next">
                <Icon name="zap" size={16} />
                <div>
                  <b>下一步行动</b>
                  <p>{aiAnalysis.next_step}</p>
                </div>
              </div>
            )}
            <div className="ai-result-foot">
              {aiConfigured && (
                <button
                  className="btn btn-ghost btn-sm"
                  onClick={runAiDirect}
                  disabled={aiBusy !== null}
                >
                  {aiBusy === 'direct' ? <Spinner size={14} /> : <Icon name="refresh" size={14} />}{' '}
                  重新生成
                </button>
              )}
            </div>
          </div>
        ) : aiConfigured ? (
          <div className="ai-empty">
            <div className="ai-empty-text">
              <b>还没有 AI 诊断</b>
              <span>让模型逐题分析错因，并给出一周提升方案与下一步行动，约需 20–60 秒。</span>
            </div>
            <div className="ai-empty-actions">
              <button className="btn btn-primary" onClick={runAiDirect} disabled={aiBusy !== null}>
                {aiBusy === 'direct' ? <Spinner size={15} /> : <Icon name="sparkles" size={15} />}
                {aiBusy === 'direct' ? 'AI 正在诊断…' : 'AI 一键诊断'}
              </button>
            </div>
          </div>
        ) : (
          <div className="ai-empty">
            <div className="ai-empty-text">
              <b>AI 深度诊断暂未开启</b>
              <span>
                管理员在后台开启 AI
                命题后，这里会自动提供更细致的错因分析与提升建议；当前可先参考上方的薄弱点与学习建议。
              </span>
            </div>
          </div>
        )}
      </section>

      {/* 逐题解析 */}
      <section className="card card-pad">
        <div className="card-head">
          <div>
            <h3 className="card-title">逐题解析</h3>
            <p className="card-sub">
              错题 {grouped.wrong.length} · 未答 {grouped.unanswered.length} · 答对{' '}
              {grouped.correct.length}
            </p>
          </div>
          <Tabs<QFilter>
            value={activeFilter}
            onChange={(v) => {
              setFilter(v)
              setFilterTouched(true)
            }}
            tabs={[
              { key: 'wrong', label: `错题 ${grouped.wrong.length}` },
              { key: 'unanswered', label: `未答 ${grouped.unanswered.length}` },
              { key: 'correct', label: `答对 ${grouped.correct.length}` },
              { key: 'all', label: `全部 ${questions.length}` },
            ]}
          />
        </div>

        {grouped[activeFilter].length === 0 ? (
          <Empty
            icon={activeFilter === 'wrong' ? 'award' : 'papers'}
            title={
              activeFilter === 'wrong'
                ? '没有错题'
                : activeFilter === 'unanswered'
                  ? '没有未作答的题'
                  : '这里还没有题目'
            }
          />
        ) : (
          <div className="review-list">
            {grouped[activeFilter].map((q) => (
              <QuestionReview key={q.id} q={q} />
            ))}
          </div>
        )}
      </section>

      {!user && (
        <section className="guest-save card">
          <div className="guest-save-text">
            <span className="guest-save-icon">
              <Icon name="award" size={18} />
            </span>
            <div>
              <b>这份成绩只保存在当前浏览器</b>
              <span>
                登录后保存做题历史、错题本与掌握度，之后按你的薄弱点动态组卷，换设备也能接着学；本浏览器里已有的记录会自动合并。
              </span>
            </div>
          </div>
          <div className="guest-save-actions">
            <Link
              href={`/login?next=${encodeURIComponent(`/center/report/${attemptId}`)}`}
              className="btn btn-primary btn-sm"
            >
              登录并保存
            </Link>
            <Link
              href={`/register?next=${encodeURIComponent(`/center/report/${attemptId}`)}`}
              className="btn btn-ghost btn-sm"
            >
              注册新账号
            </Link>
          </div>
        </section>
      )}

      <div className="report-foot-actions">
        <Link href="/center" className="btn btn-ghost">
          <Icon name="home" size={15} /> 返回个人中心
        </Link>
        <Link href="/center/mistakes" className="btn btn-ghost">
          <Icon name="mistakes" size={15} /> 打开错题本
        </Link>
        <button className="btn btn-primary" onClick={trainTargeted} disabled={actionBusy !== null}>
          {actionBusy === 'targeted' ? <Spinner size={15} /> : <Icon name="target" size={15} />}{' '}
          根据结果再练一组靶向卷
        </button>
      </div>
    </div>
  )
}

function PageLoading() {
  return (
    <div className="page">
      <Loading label="正在整理成绩单…" />
    </div>
  )
}

function QuestionReview({ q }: { q: ReportQuestion }) {
  const [open, setOpen] = useState(true)
  const status = !q.answered ? 'unanswered' : q.is_correct ? 'correct' : 'wrong'
  const statusLabel = status === 'unanswered' ? '未作答' : status === 'correct' ? '答对' : '答错'
  return (
    <article className={`review-item ${status}`}>
      <button
        type="button"
        className="review-head"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
      >
        <span className={`review-no num ${status}`}>{q.index}</span>
        <span className="review-head-main">
          <span className="review-stem-preview">{q.stem}</span>
          <span className="review-tags">
            <span className={`q-type type-${q.type}`}>{TYPE_LABELS[q.type]}</span>
            <span
              className={`pill ${status === 'correct' ? 'pill-jade' : status === 'wrong' ? 'pill-rose' : 'pill-muted'}`}
            >
              {statusLabel}
            </span>
            <span className="num muted">
              得分 {fmtScore(q.earned)}/{fmtScore(q.score)}
            </span>
            {q.error_type && (
              <span className="chip chip-warm xs">
                {ERROR_TYPE_LABELS[q.error_type] ?? q.error_type}
              </span>
            )}
            {q.kp_names.length > 0 && <span className="muted small">{q.kp_names.join(' · ')}</span>}
          </span>
        </span>
        <Icon name={open ? 'chevronDown' : 'chevronRight'} size={16} className="muted" />
      </button>

      {open && (
        <div className="review-body">
          <div className="review-stem">{q.stem}</div>

          {q.type === 'short' ? (
            <div className="review-short">
              <div className="review-answer-box">
                <span className="grade-label">你的答案</span>
                <p>{q.user_answer.join(' ') || '（未作答）'}</p>
              </div>
              <div className="review-answer-box ref">
                <span className="grade-label">参考答案</span>
                <p>{q.reference_answer || q.explanation || '（暂无参考答案）'}</p>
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
                const isCorrect = q.answer.includes(opt.key)
                const isMine = q.user_answer.includes(opt.key)
                return (
                  <div
                    className={`review-option ${isCorrect ? 'correct' : ''} ${isMine && !isCorrect ? 'wrong' : ''}`}
                    key={opt.key}
                  >
                    <span className="q-option-key">{opt.key}</span>
                    <span className="review-option-text">{opt.text}</span>
                    <span className="review-option-tags">
                      {isCorrect && <span className="opt-tag right">正确答案</span>}
                      {isMine && (
                        <span className={`opt-tag ${isCorrect ? 'mine-ok' : 'mine'}`}>
                          你的选择
                        </span>
                      )}
                    </span>
                  </div>
                )
              })}
            </div>
          )}

          {q.type !== 'short' && (
            <div className="review-answer-line">
              <span>
                你的答案：
                <b className={q.is_correct ? 'ok' : 'bad'}>{q.user_answer.join('') || '未作答'}</b>
              </span>
              <span>
                正确答案：<b className="ok">{q.answer.join('')}</b>
              </span>
              {q.time_sec != null && (
                <span className="muted">
                  <Icon name="clock" size={13} /> 用时 {fmtDuration(q.time_sec)}
                </span>
              )}
            </div>
          )}

          {q.explanation && (
            <div className="review-explain">
              <span className="review-explain-title">
                <Icon name="lightbulb" size={14} /> 解析
              </span>
              <p>{q.explanation}</p>
            </div>
          )}

          {q.kp_names.length > 0 && (
            <div className="review-kps">
              {q.kp_names.map((n) => (
                <span className="chip chip-soft xs" key={n}>
                  {n}
                </span>
              ))}
            </div>
          )}
        </div>
      )}
    </article>
  )
}
