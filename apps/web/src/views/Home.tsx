'use client'

import { useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useCurrentExam, useDashboard, useHome } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import {
  Empty,
  ErrorBox,
  KindTag,
  LevelBadge,
  Loading,
  MasteryBar,
  Ring,
  Sparkline,
  Spinner,
} from '../components/ui'
import { dateLine, daysUntil, greeting, relTime } from '../lib/format'
import { LEVEL_LABELS } from '../lib/constants'
import type { KpLevel, PaperSummary } from '../types'

type PlanKind = 'targeted' | 'review' | 'mistake'

export default function Home() {
  const { exam, examId, exams, isLoading: examsLoading } = useCurrentExam()
  const { data, isLoading, error, refetch } = useDashboard(examId)
  const { data: homeData } = useHome()
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)
  const user = useUi((s) => s.user)
  const setExamId = useUi((s) => s.setExamId)
  const [busy, setBusy] = useState<string | null>(null)
  const [addBusy, setAddBusy] = useState<number | null>(null)
  const [removeBusy, setRemoveBusy] = useState(false)

  /** 把考试加入我的学习清单（工作台只展示清单内的考试） */
  const addExam = async (id: number) => {
    if (addBusy !== null) return
    setAddBusy(id)
    try {
      await api(`/exams/${id}/study-click`, { method: 'POST' })
      setExamId(id)
      await qc.invalidateQueries({ queryKey: ['my-exams'] })
      qc.invalidateQueries({ queryKey: ['dashboard', id] })
      qc.invalidateQueries({ queryKey: ['exam', id] })
    } catch (e) {
      notify(errMsg(e), 'error')
    } finally {
      setAddBusy(null)
    }
  }

  /** 把当前考试移出学习清单 */
  const removeExam = async () => {
    if (!examId || removeBusy) return
    setRemoveBusy(true)
    try {
      await api(`/my-exams/${examId}`, { method: 'DELETE' })
      await qc.invalidateQueries({ queryKey: ['my-exams'] })
      notify('已移出学习清单，可在首页考试分类重新添加', 'info')
    } catch (e) {
      notify(errMsg(e), 'error')
    } finally {
      setRemoveBusy(false)
    }
  }

  /** 按需动态组卷并直接进入作答 */
  const makePaper = async (key: string, body: Record<string, unknown>) => {
    if (!examId || busy) return
    setBusy(key)
    try {
      const { paper } = await api<{ paper: PaperSummary }>(`/exams/${examId}/papers`, {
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
      refetch()
    } finally {
      setBusy(null)
    }
  }

  const launchPlan = (kind: PlanKind) =>
    makePaper(
      kind,
      kind === 'mistake'
        ? { kind: 'mistake', source: 'bank' }
        : kind === 'review'
          ? {
              kind: 'review',
              source: 'hybrid',
              counts: { single: 6, multiple: 1, judge: 1, short: 0 },
              duration_min: 12,
            }
          : {
              kind: 'targeted',
              source: 'hybrid',
              counts: { single: 8, multiple: 1, judge: 1, short: 0 },
              duration_min: 15,
            },
    )

  const launchKp = (kpId: number) =>
    makePaper(`kp-${kpId}`, { kind: 'chapter', source: 'hybrid', kp_ids: [kpId] })

  if (examsLoading) return <Loading />
  if (!exam || !examId) {
    const picks = (homeData?.exams ?? []).slice(0, 8)
    return (
      <div className="page">
        <section className="myexam-guide card">
          <div className="myexam-guide-head">
            <span className="myexam-guide-icon">
              <Icon name="book" size={24} />
            </span>
            <div>
              <h1>还没有添加想学习的考试</h1>
              <p>
                工作台只展示你正在备考的考试。去首页「考试分类」或「开放学习」里挑选想学的考试，点击「开始学习」后就会自动加入这里；
                也可以在下面直接添加。
              </p>
            </div>
          </div>
          <div className="myexam-guide-actions">
            <Link href="/#directory" className="btn btn-primary">
              <Icon name="search" size={15} /> 去考试分类挑选
            </Link>
            <Link href="/#exams" className="btn btn-ghost">
              <Icon name="book" size={15} /> 浏览已上线考试
            </Link>
          </div>
          {picks.length > 0 && (
            <div className="myexam-picks">
              <div className="myexam-picks-title">热门考试 · 一键添加</div>
              <div className="myexam-picks-grid">
                {picks.map((e) => (
                  <div className="myexam-pick" key={e.id}>
                    <div className="myexam-pick-main">
                      <b>{e.short_name || e.name}</b>
                      <small>
                        {e.chapters_count} 章 · {e.kps_count} 知识点 · {e.questions_count} 题
                      </small>
                    </div>
                    <button
                      type="button"
                      className="btn btn-primary btn-sm"
                      onClick={() => addExam(e.id)}
                      disabled={addBusy !== null}
                    >
                      {addBusy === e.id ? <Spinner size={14} /> : <Icon name="plus" size={14} />}
                      {addBusy === e.id ? '添加中…' : '添加学习'}
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}
          {exams.length === 0 && user && (
            <p className="myexam-guide-note muted small">
              提示：登录后学习清单会随账号保存，换设备也能继续。
            </p>
          )}
        </section>
      </div>
    )
  }
  if (isLoading || !data)
    return error ? (
      <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />
    ) : (
      <Loading label="正在整理学习台…" />
    )
  if (!data.exam) return null

  const left = daysUntil(exam.exam_date)
  const weak = data.weak_kps
  const levels = data.mastery.levels
  const trendValues = data.trend.map((t) => t.accuracy)
  const countdown =
    left === null
      ? '未设置考试日期'
      : left >= 0
        ? `距考试还有 ${left} 天`
        : `已过考试日期 ${-left} 天`

  // 今日计划完成态：按「今天提交过的试卷类型」判断，而不是做过任意一份卷
  const todayKinds = data.today.kinds ?? []
  const targetedDone = todayKinds.includes('targeted')
  const reviewDone = data.due_count === 0 || todayKinds.includes('review')
  const mistakeDone = data.mistakes.open === 0 || todayKinds.includes('mistake')
  const planDone = [targetedDone, reviewDone, mistakeDone].filter(Boolean).length

  return (
    <div className="page home-page">
      {/* Hero */}
      <section className="hero card">
        <div className="hero-left">
          <div className="eyebrow">
            {dateLine()} · {greeting()}
          </div>
          <h1 className="hero-title">
            今天，先点亮<em>哪一处</em>？
          </h1>
          <div className="hero-meta">
            <span className="hero-exam">{exam.name}</span>
            {exam.short_name && <span className="chip chip-soft">{exam.short_name}</span>}
            <span className="chip">
              <Icon name="clock" size={14} /> {countdown}
            </span>
            {data.streak > 0 && (
              <span className="chip chip-warm">
                <Icon name="flame" size={14} /> 连续学习 {data.streak} 天
              </span>
            )}
            <Link href="/#directory" className="hero-exam-link">
              <Icon name="plus" size={13} /> 添加考试
            </Link>
            <button
              type="button"
              className="hero-exam-link"
              onClick={removeExam}
              disabled={removeBusy}
            >
              {removeBusy ? '移出中…' : '移出学习清单'}
            </button>
          </div>
          {data.active && (
            <div className="hero-active">
              <span className="hero-active-text">
                <Icon name="papers" size={15} />
                <span>
                  有一份试卷尚未交卷：<b>{data.active.paper_title}</b>（已答 {data.active.answered}/
                  {data.active.question_count}）
                </span>
              </span>
              <button
                className="btn btn-primary btn-sm"
                onClick={() => router.push(`/run/${data.active?.attempt_id}`)}
              >
                <Icon name="play" size={14} /> 继续作答
              </button>
            </div>
          )}
        </div>
        <div className="hero-right">
          <Ring value={data.mastery.avg} size={152} stroke={11}>
            <div className="ring-num">
              {Math.round(data.mastery.avg)}
              <small>%</small>
            </div>
            <div className="ring-cap">大纲掌握度</div>
          </Ring>
          <div className="hero-levels">
            {(['mastered', 'familiar', 'learning', 'weak', 'untouched'] as KpLevel[]).map((lv) => (
              <div className="hlevel" key={lv}>
                <span className={`dot lv-bg-${lv}`} />
                <span className="hlevel-label">{LEVEL_LABELS[lv]}</span>
                <b className="num">{levels[lv] ?? 0}</b>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* 游客模式提示：不打断学习，只在关键位置推荐登录 */}
      {!user && (
        <section className="guest-bar card">
          <div className="guest-bar-text">
            <span className="guest-bar-icon">
              <Icon name="info" size={16} />
            </span>
            <div>
              <b>游客模式 · 当前进度只保存在本浏览器</b>
              <span>
                {data.attempts_count > 0 ? `这里已有 ${data.attempts_count} 份作答记录。` : ''}
                登录后长期保存做题历史、错题本与掌握度，系统会持续按你的薄弱点动态组卷，换设备也能接着学。
              </span>
            </div>
          </div>
          <div className="guest-bar-actions">
            <Link href="/login?next=/center" className="btn btn-primary btn-sm">
              登录
            </Link>
            <Link href="/register?next=/center" className="btn btn-ghost btn-sm">
              注册
            </Link>
          </div>
        </section>
      )}

      {/* Today plan */}
      <section className="section">
        <div className="section-head">
          <div className="section-head-main">
            <h2 className="section-title">今日计划</h2>
            <span className="section-hint">
              已完成 {planDone}/3 项 · 今日 {data.today.questions} 题 · {data.today.papers} 份试卷
              {data.today.accuracy !== null && ` · 正确率 ${data.today.accuracy}%`}
            </span>
          </div>
          <div className="plan-steps" aria-hidden="true" title={`今日计划完成 ${planDone}/3`}>
            {[targetedDone, reviewDone, mistakeDone].map((done, i) => (
              <i key={i} className={done ? 'on' : ''} />
            ))}
          </div>
        </div>
        <div className="plan-grid">
          <div className={`plan-card card ${targetedDone ? 'done' : ''}`}>
            <div className="plan-top">
              <span className="plan-icon jade">
                <Icon name="target" size={20} />
              </span>
              <span className="plan-status">{targetedDone ? '今日已完成' : '建议先做'}</span>
            </div>
            <div className="plan-title">靶向训练</div>
            <div className="plan-desc">
              {weak.length > 0 ? (
                <>
                  聚焦「
                  {weak
                    .slice(0, 2)
                    .map((w) => w.name)
                    .join('」「')}
                  」等薄弱知识点
                </>
              ) : (
                <>根据掌握度动态组卷，专攻当前薄弱处</>
              )}
            </div>
            <button
              className={`btn btn-block ${targetedDone ? 'btn-ghost' : 'btn-primary'}`}
              onClick={() => launchPlan('targeted')}
              disabled={busy !== null}
            >
              {busy === 'targeted' ? (
                <Spinner size={15} />
              ) : (
                <Icon name={targetedDone ? 'refresh' : 'sparkles'} size={15} />
              )}
              {busy === 'targeted' ? '正在组卷…' : targetedDone ? '再练一组' : '开始靶向训练'}
            </button>
          </div>

          <div className={`plan-card card ${reviewDone ? 'done' : ''}`}>
            <div className="plan-top">
              <span className="plan-icon amber">
                <Icon name="review" size={20} />
              </span>
              <span className="plan-status">
                {data.due_count === 0
                  ? '已清空'
                  : reviewDone
                    ? '今日已完成'
                    : `${data.due_count} 个到期`}
              </span>
            </div>
            <div className="plan-title">间隔复习</div>
            <div className="plan-desc">
              {data.due_count === 0
                ? '今日没有到期的知识点，保持节奏。'
                : reviewDone
                  ? `今天已复习过一轮，还有 ${data.due_count} 个到期知识点可以继续巩固。`
                  : `有 ${data.due_count} 个知识点到了该复习的时间，趁记忆还热。`}
            </div>
            {data.due_count === 0 ? (
              <Link href="/center/review" className="btn btn-ghost btn-block">
                查看复习排期 <Icon name="arrowRight" size={15} />
              </Link>
            ) : (
              <button
                className={`btn btn-block ${reviewDone ? 'btn-ghost' : 'btn-primary'}`}
                onClick={() => launchPlan('review')}
                disabled={busy !== null}
              >
                {busy === 'review' ? <Spinner size={15} /> : <Icon name="review" size={15} />}
                {busy === 'review' ? '正在组卷…' : reviewDone ? '再复习一组' : '开始今日复习'}
              </button>
            )}
          </div>

          <div className={`plan-card card ${mistakeDone ? 'done' : ''}`}>
            <div className="plan-top">
              <span className="plan-icon rose">
                <Icon name="mistakes" size={20} />
              </span>
              <span className="plan-status">
                {data.mistakes.open === 0
                  ? '已攻克'
                  : mistakeDone
                    ? '今日已完成'
                    : `${data.mistakes.open} 道待攻克`}
              </span>
            </div>
            <div className="plan-title">错题重做</div>
            <div className="plan-desc">
              {data.mistakes.open === 0
                ? '错题本很干净，继续保持。'
                : mistakeDone
                  ? `今天已重做过错题，还有 ${data.mistakes.open} 道待攻克。`
                  : `把 ${data.mistakes.open} 道错题重新做对，连续两次答对自动移出。`}
            </div>
            {data.mistakes.open === 0 ? (
              <Link href="/center/mistakes" className="btn btn-ghost btn-block">
                打开错题本 <Icon name="arrowRight" size={15} />
              </Link>
            ) : (
              <button
                className={`btn btn-block ${mistakeDone ? 'btn-ghost' : 'btn-primary'}`}
                onClick={() => launchPlan('mistake')}
                disabled={busy !== null}
              >
                {busy === 'mistake' ? <Spinner size={15} /> : <Icon name="refresh" size={15} />}
                {busy === 'mistake' ? '正在组卷…' : mistakeDone ? '继续重做错题' : '重做全部错题'}
              </button>
            )}
          </div>
        </div>
      </section>

      {/* Stats */}
      <section className="stat-row">
        <div className="stat-card card">
          <span className="stat-label">已掌握知识点</span>
          <div className="stat-value num">
            {data.mastery.levels.mastered ?? 0}
            <small>/ {data.mastery.total}</small>
          </div>
          <span className="stat-note">
            熟悉 {data.mastery.levels.familiar ?? 0} · 巩固中 {data.mastery.levels.learning ?? 0}
          </span>
        </div>
        <div className="stat-card card">
          <span className="stat-label">待攻克错题</span>
          <div className="stat-value num rose">{data.mistakes.open}</div>
          <span className="stat-note">累计错题 {data.mistakes.total} 道</span>
        </div>
        <div className="stat-card card">
          <span className="stat-label">累计作答</span>
          <div className="stat-value num">
            {data.total_questions}
            <small>题</small>
          </div>
          <span className="stat-note">完成 {data.attempts_count} 套试卷</span>
        </div>
        <div className="stat-card card">
          <span className="stat-label">连续学习</span>
          <div className="stat-value num">
            {data.streak}
            <small>天</small>
          </div>
          <span className="stat-note">今天 {data.today.questions > 0 ? '已打卡' : '还没开始'}</span>
        </div>
      </section>

      {/* Weak KPs & trend */}
      <section className="home-grid">
        <div className="card card-pad">
          <div className="card-head">
            <div>
              <h3 className="card-title">当前薄弱知识点</h3>
              <p className="card-sub">
                按「未掌握程度 × 重要度 + 错题 + 到期」综合排序，点「练」立即针对出题
              </p>
            </div>
            <Link href="/center/mastery" className="link">
              掌握地图 <Icon name="arrowRight" size={14} />
            </Link>
          </div>
          {weak.length === 0 ? (
            <Empty
              icon="target"
              title="暂无知识点数据"
              desc="先做一套诊断卷，系统会帮你找出薄弱处。"
            />
          ) : (
            <div className="weak-list">
              {weak.map((w, i) => (
                <div key={w.kp_id} className="weak-item weak-row">
                  <span className="weak-rank num">{String(i + 1).padStart(2, '0')}</span>
                  <Link href={`/center/mastery?kp=${w.kp_id}`} className="weak-main">
                    <span className="weak-name">
                      {w.name}
                      <small>{w.chapter_name.replace(/^第\d+章\s*/, '')}</small>
                    </span>
                    <MasteryBar value={w.mastery} level={w.level} />
                  </Link>
                  <span className="weak-side">
                    <span className="weak-pct num">{Math.round(w.mastery)}%</span>
                    <LevelBadge level={w.level} />
                  </span>
                  <button
                    type="button"
                    className="btn btn-ghost btn-xs weak-practice"
                    onClick={() => launchKp(w.kp_id)}
                    disabled={busy !== null}
                    title={`练「${w.name}」`}
                  >
                    {busy === `kp-${w.kp_id}` ? (
                      <Spinner size={12} />
                    ) : (
                      <Icon name="target" size={13} />
                    )}{' '}
                    练
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="card card-pad">
          <div className="card-head">
            <div>
              <h3 className="card-title">成绩走势</h3>
              <p className="card-sub">最近 {data.trend.length} 次作答正确率</p>
            </div>
            {data.trend.length >= 2 && (
              <span
                className={`trend-delta ${trendValues[trendValues.length - 1] >= trendValues[0] ? 'up' : 'down'}`}
              >
                {trendValues[trendValues.length - 1] >= trendValues[0] ? '+' : ''}
                {trendValues[trendValues.length - 1] - trendValues[0]} pts
              </span>
            )}
          </div>
          {data.trend.length === 0 ? (
            <Empty
              icon="chart"
              title="还没有作答记录"
              desc="完成第一套试卷后，这里会出现成绩趋势。"
            />
          ) : (
            <>
              <div className="trend-chart">
                <Sparkline values={trendValues} width={320} height={78} />
                <div className="trend-labels">
                  {data.trend.map((t, i) => (
                    <span key={t.attempt_id} className={i === data.trend.length - 1 ? 'on' : ''}>
                      {t.accuracy}%
                    </span>
                  ))}
                </div>
              </div>
              <div className="recent-list">
                {data.recent_attempts.map((a) => (
                  <Link
                    href={`/center/report/${a.attempt_id}`}
                    key={a.attempt_id}
                    className="recent-item"
                  >
                    <KindTag kind={a.kind} label={a.kind_label} />
                    <span className="recent-title">
                      {a.paper_title.replace(/ · 示例作答$/, '')}
                    </span>
                    <span className="recent-date">{relTime(a.submitted_at)}</span>
                    <span className="recent-score num">
                      {a.score}/{a.total_score}
                    </span>
                  </Link>
                ))}
              </div>
            </>
          )}
        </div>
      </section>
    </div>
  )
}
