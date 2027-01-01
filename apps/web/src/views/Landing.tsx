'use client'

import { useEffect, useMemo, useState, type FormEvent } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useQueryClient } from '@tanstack/react-query'
import { api, errMsg } from '../api'
import { useHome } from '../hooks'
import { useUi } from '../store'
import { Icon } from '../components/Icon'
import { Empty, ErrorBox, KindTag, Loading, Modal, Ring } from '../components/ui'
import { fmtDate, fmtScore } from '../lib/format'
import type { DirectoryItem, ExamSummary, HomeData, HotPaper } from '../types'

type TrackFilter = 'all' | 'tech' | 'skill'
type TypeFilter = 'all' | 'admission' | 'evaluation'
type SortMode = 'catalog' | 'hot'

const norm = (s: string) => s.toLowerCase().replace(/\s+/g, '')

export default function Landing() {
  const { data, isLoading, error, refetch } = useHome()
  const router = useRouter()
  const qc = useQueryClient()
  const notify = useUi((s) => s.notify)
  const toggleTheme = useUi((s) => s.toggleTheme)
  const setExamId = useUi((s) => s.setExamId)
  const user = useUi((s) => s.user)
  const storedExamId = useUi((s) => s.examId)
  const [busyId, setBusyId] = useState<number | null>(null)
  const [track, setTrack] = useState<TrackFilter>('all')
  const [type, setType] = useState<TypeFilter>('all')
  const [sortBy, setSortBy] = useState<SortMode>('catalog')
  const [query, setQuery] = useState('')
  const [detail, setDetail] = useState<DirectoryItem | null>(null)

  /** 记录一次「开始学习」点击：把考试加入用户的学习清单，工作台只展示清单内的考试 */
  const recordStudy = async (examId: number) => {
    try {
      await api(`/exams/${examId}/study-click`, { method: 'POST' })
    } catch {
      /* 记录失败不阻断进入学习 */
    }
    qc.invalidateQueries({ queryKey: ['my-exams'] })
  }

  const enterExam = async (exam: ExamSummary) => {
    setExamId(exam.id)
    await recordStudy(exam.id)
    router.push('/center')
  }

  const startPaper = async (paper: HotPaper) => {
    const examId = paper.exam?.id ?? paper.exam_id
    if (paper.active_attempt) {
      if (examId) await recordStudy(examId)
      setExamId(examId)
      router.push(`/run/${paper.active_attempt.id}`)
      return
    }
    if (busyId !== null) return
    setBusyId(paper.id)
    try {
      const res = await api<{ runner: { attempt: { id: number } } }>(`/papers/${paper.id}/start`, {
        method: 'POST',
      })
      if (examId) await recordStudy(examId)
      setExamId(examId)
      qc.invalidateQueries()
      router.push(`/run/${res.runner.attempt.id}`)
    } catch (e) {
      notify(errMsg(e), 'error')
      setBusyId(null)
      refetch()
    }
  }

  const exams = data?.exams ?? []
  const hot = data?.hot_papers ?? []
  const directory = data?.directory
  const lastExam = exams.find((e) => e.id === storedExamId) ?? null

  // 当前大类下各资格类别的数量（用于类别筛选胶囊）
  const scoped = useMemo(() => {
    const list = (directory?.tracks ?? []).filter((t) => track === 'all' || t.key === track)
    let admission = 0
    let evaluation = 0
    for (const t of list) {
      for (const ty of t.types) {
        if (ty.key === 'admission') admission += ty.count
        if (ty.key === 'evaluation') evaluation += ty.count
      }
    }
    return { total: admission + evaluation, admission, evaluation }
  }, [directory, track])

  // 按大类 → 资格类别 → 关键词 过滤目录，再按「目录顺序 / 热门程度」排序
  const visible = useMemo(() => {
    if (!directory) return []
    const q = norm(query)
    return directory.tracks
      .filter((t) => track === 'all' || t.key === track)
      .map((t) => {
        const types = t.types
          .filter((ty) => type === 'all' || ty.key === type)
          .map((ty) => ({
            ...ty,
            items: ty.items
              .filter((it) => {
                if (!q) return true
                const examWords = it.exams.flatMap((e) => [e.name, e.short_name ?? ''])
                return norm(
                  [
                    it.name,
                    it.department ?? '',
                    it.type_label,
                    it.track_label,
                    ...it.subitems,
                    ...examWords,
                    it.note ?? '',
                  ].join(''),
                ).includes(q)
              })
              .slice()
              .sort((a, b) =>
                sortBy === 'hot' ? (a.popularity ?? 999) - (b.popularity ?? 999) : a.seq - b.seq,
              ),
          }))
          .filter((ty) => ty.items.length > 0)
        return { ...t, types, shown: types.reduce((n, ty) => n + ty.items.length, 0) }
      })
      .filter((t) => t.shown > 0)
  }, [directory, track, type, query, sortBy])

  const filtered = track !== 'all' || type !== 'all' || query.trim() !== ''
  const matched = visible.reduce((n, t) => n + t.shown, 0)
  const clearFilters = () => {
    setTrack('all')
    setType('all')
    setQuery('')
  }

  return (
    <div className="landing">
      <header className="landing-top">
        <Link href="/" className="brand">
          <span className="brand-seal">知</span>
          <span className="brand-text">
            <b>知考</b>
            <small>智能备考</small>
          </span>
        </Link>
        <nav className="landing-nav" aria-label="主导航">
          <a href="#exams" className="landing-nav-link landing-nav-hide-sm">
            开放学习
          </a>
          <a href="#directory" className="landing-nav-link">
            考试分类
          </a>
          <a href="#papers" className="landing-nav-link landing-nav-hide-sm">
            热门试卷
          </a>
          {user ? (
            <Link
              href="/center"
              className="btn btn-ghost btn-sm"
              title={`${user.name} · ${user.email}`}
            >
              <span className="landing-avatar">{user.name.slice(0, 1).toUpperCase()}</span> 个人中心
            </Link>
          ) : (
            <Link href="/login" className="btn btn-ghost btn-sm">
              <Icon name="user" size={15} /> 登录 / 注册
            </Link>
          )}
          <button
            className="icon-btn"
            onClick={toggleTheme}
            aria-label="切换主题"
            title="切换浅色 / 深色"
          >
            <Icon name="sun" size={17} className="theme-sun" />
            <Icon name="moon" size={17} className="theme-moon" />
          </button>
        </nav>
      </header>

      <main className="landing-main">
        <section className="landing-hero">
          <div className="landing-hero-copy">
            <div className="eyebrow">智能备考 · 动态组卷</div>
            <h1 className="landing-title">
              把薄弱处，<em>一处一处</em>点亮。
            </h1>
            <p className="landing-lead">
              覆盖国家职业资格目录全部 73
              项考试方向，围绕考试大纲动态组卷，按你的掌握程度推送练习与复习，把时间花在真正没掌握的地方。
            </p>
            <div className="landing-cta">
              <Link href="/center" className="btn btn-primary btn-lg">
                {lastExam ? (
                  <>
                    继续学习 · {lastExam.short_name || lastExam.name}{' '}
                    <Icon name="arrowRight" size={16} />
                  </>
                ) : (
                  <>
                    进入个人中心 <Icon name="arrowRight" size={16} />
                  </>
                )}
              </Link>
              <a href="#directory" className="btn btn-ghost btn-lg">
                <Icon name="layers" size={16} /> 按国家目录选考试
              </a>
            </div>
            {!user && (
              <p className="landing-guest-note">
                <Icon name="info" size={14} />
                <span>
                  无需登录即可体验，记录保存在本浏览器；
                  <Link href="/login" className="link">
                    登录 / 注册
                  </Link>
                  后可长期保存、换设备接着学。
                </span>
              </p>
            )}
            {data && (
              <div className="landing-hero-stats">
                <span>
                  <b className="num">{data.directory.stats.total}</b> 项职业资格
                </span>
                <span>
                  <b className="num">{data.stats.kps}</b> 个知识点
                </span>
                <span>
                  <b className="num">{data.stats.questions}</b> 道题库题目
                </span>
              </div>
            )}
          </div>
          <aside className="landing-hero-panel card">
            <div className="landing-panel-title">怎么学</div>
            <ol className="landing-steps">
              <li>
                <span className="step-dot num">1</span>
                <div>
                  <b>按目录选考试</b>
                  <small>国家职业资格目录 73 项全收录，按大类与资格类别筛选</small>
                </div>
              </li>
              <li>
                <span className="step-dot num">2</span>
                <div>
                  <b>模拟考试与靶向练题</b>
                  <small>按掌握度动态出题，专攻薄弱点</small>
                </div>
              </li>
              <li>
                <span className="step-dot num">3</span>
                <div>
                  <b>错题与复习</b>
                  <small>错题重做，间隔重复，直到真正掌握</small>
                </div>
              </li>
            </ol>
            <div className="landing-panel-note">
              <Icon name="lightbulb" size={15} /> 学习教材、掌握地图与复习计划都在「个人中心」。
            </div>
          </aside>
        </section>

        {isLoading && <Loading label="正在加载首页…" />}
        {error && !data && <ErrorBox message={errMsg(error)} onRetry={() => refetch()} />}

        {data && directory && (
          <>
            {exams.length > 0 && (
              <section id="exams" className="landing-section">
                <div className="landing-section-head">
                  <h2 className="section-title">开放学习</h2>
                  <span className="section-hint">
                    全部 73 项目录项均已上线；会计类区分初级 / 中级 /
                    高级会计与注册会计师，默认推荐最新年份考纲、教材与试卷
                  </span>
                </div>
                {exams.length === 1 ? (
                  <ExamFeatureCard exam={exams[0]} onEnter={() => enterExam(exams[0])} />
                ) : (
                  <div className="exam-grid">
                    {exams.map((exam) => (
                      <article className="exam-card card" key={exam.id}>
                        <div className="exam-card-top">
                          <div className="exam-card-title">
                            <h3>{exam.name}</h3>
                            <div className="exam-card-tags">
                              <span className="chip">{exam.category}</span>
                              {exam.short_name && (
                                <span className="chip chip-soft">{exam.short_name}</span>
                              )}
                            </div>
                          </div>
                          <Ring value={exam.mastery_avg} size={78} stroke={7}>
                            <span className="num landing-ring-num">
                              {Math.round(exam.mastery_avg)}%
                            </span>
                          </Ring>
                        </div>
                        {exam.description && <p className="exam-card-desc">{exam.description}</p>}
                        <div className="exam-card-stats">
                          <div>
                            <b className="num">{exam.chapters_count}</b>
                            <span>章节</span>
                          </div>
                          <div>
                            <b className="num">{exam.kps_count}</b>
                            <span>知识点</span>
                          </div>
                          <div>
                            <b className="num">{exam.questions_count}</b>
                            <span>题库题目</span>
                          </div>
                          <div>
                            <b className="num">{exam.papers_count}</b>
                            <span>试卷</span>
                          </div>
                        </div>
                        <div className="exam-card-foot">
                          <span className="exam-card-date">
                            <Icon name="clock" size={14} /> {exam.duration_min} 分钟 · 及格线{' '}
                            {Math.round(exam.pass_ratio * 100)}%
                          </span>
                          <div className="exam-card-actions">
                            <button
                              className="btn btn-primary btn-sm"
                              onClick={() => enterExam(exam)}
                            >
                              开始学习 <Icon name="arrowRight" size={14} />
                            </button>
                          </div>
                        </div>
                      </article>
                    ))}
                  </div>
                )}
              </section>
            )}

            <section id="directory" className="landing-section">
              <div className="landing-section-head">
                <h2 className="section-title">考试分类</h2>
                <span className="section-hint">
                  依据{directory.edition}，共 {directory.stats.total}{' '}
                  项职业资格，按大类与资格类别浏览
                </span>
              </div>

              <div className="dir-panel card">
                <div className="dir-overview">
                  <div className="dir-overview-text">
                    <b>
                      <Icon name="book" size={15} /> {directory.edition}
                    </b>
                    <span>{directory.note}</span>
                  </div>
                  <div className="dir-overview-stats">
                    <div>
                      <b className="num">{directory.stats.total}</b>
                      <span>职业资格</span>
                    </div>
                    <div>
                      <b className="num">{directory.stats.tech}</b>
                      <span>专业技术人员</span>
                    </div>
                    <div>
                      <b className="num">{directory.stats.skill}</b>
                      <span>技能人员</span>
                    </div>
                    <div className="is-online">
                      <b className="num">{directory.stats.online}</b>
                      <span>已上线题库</span>
                    </div>
                  </div>
                </div>

                <div className="dir-toolbar">
                  <div className="dir-seg" role="tablist" aria-label="资格大类">
                    {[
                      { key: 'all' as TrackFilter, label: '全部', count: directory.stats.total },
                      {
                        key: 'tech' as TrackFilter,
                        label: '专业技术人员',
                        count: directory.stats.tech,
                      },
                      {
                        key: 'skill' as TrackFilter,
                        label: '技能人员',
                        count: directory.stats.skill,
                      },
                    ].map((o) => (
                      <button
                        key={o.key}
                        type="button"
                        role="tab"
                        aria-selected={track === o.key}
                        className={`dir-seg-item${track === o.key ? ' on' : ''}`}
                        onClick={() => setTrack(o.key)}
                      >
                        {o.label}
                        <b className="num">{o.count}</b>
                      </button>
                    ))}
                  </div>

                  <label className="dir-search">
                    <Icon name="search" size={15} />
                    <input
                      value={query}
                      onChange={(e) => setQuery(e.target.value)}
                      placeholder="搜索职业资格，如 建造师、注册会计师"
                      aria-label="搜索职业资格"
                    />
                    {query && (
                      <button
                        type="button"
                        className="dir-search-clear"
                        onClick={() => setQuery('')}
                        aria-label="清空搜索"
                      >
                        <Icon name="x" size={13} />
                      </button>
                    )}
                  </label>

                  <div className="dir-types" role="group" aria-label="资格类别">
                    {[
                      { key: 'all' as TypeFilter, label: '全部类别', count: scoped.total },
                      { key: 'admission' as TypeFilter, label: '准入类', count: scoped.admission },
                      {
                        key: 'evaluation' as TypeFilter,
                        label: '水平评价类',
                        count: scoped.evaluation,
                      },
                    ].map((o) => (
                      <button
                        key={o.key}
                        type="button"
                        aria-pressed={type === o.key}
                        className={`filter-chip${type === o.key ? ' on' : ''}`}
                        onClick={() => setType(o.key)}
                        disabled={o.count === 0}
                      >
                        {o.label}
                        <b className="num">{o.count}</b>
                      </button>
                    ))}
                  </div>
                </div>

                <div className="dir-result">
                  <span>
                    {filtered ? (
                      <>
                        {track !== 'all' && (
                          <em>{directory.tracks.find((t) => t.key === track)?.name}</em>
                        )}
                        {type !== 'all' && (
                          <em>{type === 'admission' ? '准入类' : '水平评价类'}</em>
                        )}
                        {query.trim() && <em>“{query.trim()}”</em>}
                        共找到 <b className="num">{matched}</b> 项
                      </>
                    ) : sortBy === 'hot' ? (
                      <>
                        各类别内按报考热度从高到低排列，前 10 项为<em>热门</em>职业资格
                      </>
                    ) : (
                      <>按《国家职业资格目录》顺序排列，可切换为按报考热度查看</>
                    )}
                  </span>
                  <div className="dir-result-actions">
                    {filtered && (
                      <button type="button" className="link" onClick={clearFilters}>
                        清除筛选
                      </button>
                    )}
                    <div className="dir-sort" role="group" aria-label="排序方式">
                      <button
                        type="button"
                        className={`dir-sort-btn${sortBy === 'catalog' ? ' on' : ''}`}
                        aria-pressed={sortBy === 'catalog'}
                        onClick={() => setSortBy('catalog')}
                      >
                        目录顺序
                      </button>
                      <button
                        type="button"
                        className={`dir-sort-btn${sortBy === 'hot' ? ' on' : ''}`}
                        aria-pressed={sortBy === 'hot'}
                        onClick={() => setSortBy('hot')}
                      >
                        <Icon name="flame" size={12} /> 热门程度
                      </button>
                    </div>
                  </div>
                </div>

                {visible.length === 0 ? (
                  <Empty
                    icon="search"
                    title="没有找到匹配的职业资格"
                    desc="换个关键词试试，或清除筛选查看全部 73 项。"
                  >
                    <button type="button" className="btn btn-ghost btn-sm" onClick={clearFilters}>
                      清除筛选
                    </button>
                  </Empty>
                ) : (
                  <div className="dir-body">
                    {visible.map((t, ti) => (
                      <div className="dir-track" key={t.key}>
                        <div className="dir-track-head">
                          <div className="dir-track-title">
                            <span className="dir-track-no num">
                              {t.key === 'tech' ? '一' : '二'}
                            </span>
                            <h3>{t.name}</h3>
                            <span className="dir-track-count">
                              {filtered ? `命中 ${t.shown} / ${t.count} 项` : `${t.count} 项`}
                            </span>
                          </div>
                          {!filtered && (
                            <span className="dir-track-meta">
                              {t.types.map((ty) => `${ty.name} ${ty.count} 项`).join(' · ')}
                            </span>
                          )}
                        </div>
                        {t.types.map((ty) => (
                          <div className="dir-type" key={`${t.key}-${ty.key}`}>
                            <div className="dir-type-head">
                              <span className={`dir-type-tag is-${ty.key}`}>{ty.name}</span>
                              <span className="dir-type-count">
                                {filtered
                                  ? `命中 ${ty.items.length} / ${ty.count} 项`
                                  : `${ty.count} 项`}
                              </span>
                            </div>
                            <div className="dir-grid">
                              {ty.items.map((item) => (
                                <DirectoryCard
                                  key={item.id}
                                  item={item}
                                  onOpen={() => setDetail(item)}
                                />
                              ))}
                            </div>
                          </div>
                        ))}
                        {ti < visible.length - 1 && <div className="dir-divider" />}
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </section>

            <section id="papers" className="landing-section">
              <div className="landing-section-head">
                <h2 className="section-title">热门试卷</h2>
                <span className="section-hint">可直接开考的模拟卷与标准卷，交卷即出成绩与诊断</span>
              </div>
              {hot.length === 0 ? (
                <Empty
                  icon="papers"
                  title="暂无试卷"
                  desc="进入个人中心，系统会根据你的掌握程度动态组卷。"
                />
              ) : (
                <div className="hot-grid">
                  {hot.map((paper) => (
                    <article className="hot-paper card" key={paper.id}>
                      <div className="hot-paper-top">
                        <KindTag kind={paper.kind} label={paper.kind_label} />
                        {paper.hot_score > 0 ? (
                          <span className="hot-badge">
                            <Icon name="flame" size={13} /> {paper.hot_score} 次作答
                          </span>
                        ) : (
                          <span className="hot-badge hot-badge-new">新卷</span>
                        )}
                      </div>
                      <h3 className="hot-paper-title">{paper.title}</h3>
                      <div className="hot-paper-exam">
                        {paper.exam?.name ?? '—'}
                        {paper.exam?.short_name ? ` · ${paper.exam.short_name}` : ''}
                      </div>
                      <div className="hot-paper-meta">
                        <span>
                          <b className="num">{paper.question_count}</b> 题
                        </span>
                        <span>
                          <b className="num">{fmtScore(paper.total_score)}</b> 分
                        </span>
                        <span>
                          <b className="num">{paper.duration_min}</b> 分钟
                        </span>
                        <span>
                          及格 <b className="num">{fmtScore(paper.pass_score)}</b>
                        </span>
                      </div>
                      {paper.latest_submitted && (
                        <div className="hot-paper-last">
                          最近成绩{' '}
                          <b className="num">
                            {fmtScore(paper.latest_submitted.score)}/
                            {fmtScore(paper.latest_submitted.total_score)}
                          </b>{' '}
                          · {fmtDate(paper.latest_submitted.submitted_at)}
                        </div>
                      )}
                      <div className="hot-paper-actions">
                        {paper.active_attempt ? (
                          <button
                            className="btn btn-primary btn-sm"
                            onClick={() => startPaper(paper)}
                          >
                            <Icon name="play" size={14} /> 继续作答（{paper.active_attempt.answered}
                            /{paper.question_count}）
                          </button>
                        ) : (
                          <button
                            className="btn btn-primary btn-sm"
                            onClick={() => startPaper(paper)}
                            disabled={busyId !== null}
                          >
                            {busyId === paper.id ? (
                              <span className="spinner" />
                            ) : (
                              <Icon name="play" size={14} />
                            )}
                            {paper.latest_submitted ? '再考一次' : '开始考试'}
                          </button>
                        )}
                        {paper.latest_submitted && (
                          <Link
                            href={`/center/report/${paper.latest_submitted.id}`}
                            className="btn btn-ghost btn-sm"
                          >
                            查看报告
                          </Link>
                        )}
                      </div>
                    </article>
                  ))}
                </div>
              )}
            </section>
          </>
        )}
      </main>

      <footer className="landing-foot">
        <div className="landing-foot-brand">
          <span className="brand-seal sm">知</span>
          <b>知考</b>
          <span>智能备考</span>
        </div>
        <span>
          考试分类依据《国家职业资格目录（2021年版）》及 2026 年新纳入的养老服务师整理；考试、题库与
          AI 模型由管理后台统一维护。
        </span>
      </footer>

      <DirectoryDetailModal
        item={detail}
        onClose={() => setDetail(null)}
        related={detail ? relatedExamsFor(detail, directory) : []}
        onEnter={enterExam}
      />
    </div>
  )
}

/** 会计专业技术资格（初级/中级/高级）、注册会计师、税务师之间的财会证书互通入口 */
const ACCOUNTING_DIR_KEYS = ['tech:38', 'tech:4', 'tech:50'] as const

function relatedExamsFor(
  item: DirectoryItem,
  directory: HomeData['directory'] | undefined,
): { exam: ExamSummary; item: DirectoryItem }[] {
  if (!directory) return []
  const key = `${item.track}:${item.seq}`
  if (!(ACCOUNTING_DIR_KEYS as readonly string[]).includes(key)) return []

  const allItems = directory.tracks.flatMap((t) => t.types.flatMap((ty) => ty.items))
  const ownIds = new Set(item.exams.map((e) => e.id))
  const out: { exam: ExamSummary; item: DirectoryItem }[] = []
  const seen = new Set<number>()

  for (const dk of ACCOUNTING_DIR_KEYS) {
    if (dk === key) continue
    const it = allItems.find((x) => `${x.track}:${x.seq}` === dk)
    if (!it) continue
    for (const ex of it.exams) {
      if (ownIds.has(ex.id) || seen.has(ex.id)) continue
      seen.add(ex.id)
      out.push({ exam: ex, item: it })
    }
  }
  return out
}

/** 目录条目卡片：已上线的突出显示并可直接进入学习，其余点击查看说明 */
function DirectoryCard({ item, onOpen }: { item: DirectoryItem; onOpen: () => void }) {
  const exam = item.exam
  const multi = item.exams.length > 1
  return (
    <button
      type="button"
      className={`dir-item${exam ? ' is-online' : ''}${multi ? ' is-multi' : ''}`}
      onClick={onOpen}
      title={
        multi
          ? `已上线 ${item.exams.length} 个方向（${item.exams.map((e) => e.short_name || e.name).join('、')}），点击查看介绍与订阅提醒`
          : '点击查看考试介绍、最近一场考试与报名提醒订阅'
      }
    >
      <span className="dir-item-top">
        <span className="dir-item-top-left">
          <span className="dir-seq num">{String(item.seq).padStart(2, '0')}</span>
          {item.is_hot && (
            <span
              className="dir-hot"
              title={item.popularity ? `报考热度第 ${item.popularity} 位` : '热门职业资格'}
            >
              <Icon name="flame" size={11} /> 热门
            </span>
          )}
        </span>
        {exam ? (
          <span className="dir-online">
            <i /> 已上线
          </span>
        ) : (
          <span className="dir-soon">筹备中</span>
        )}
      </span>
      <span className="dir-name">{item.name}</span>
      <span className="dir-dept">{item.department || '—'}</span>
      {multi ? (
        <span className="dir-item-foot dir-multi-foot">
          <span className="dir-multi-chips">
            {item.exams.map((e) => (
              <span className="chip chip-jade xs" key={e.id}>
                {e.short_name || e.name}
              </span>
            ))}
          </span>
          <span className="dir-multi-tip">
            共 {item.exams.length} 个等级方向 · 点击选择 <Icon name="arrowRight" size={14} />
          </span>
        </span>
      ) : (
        exam && (
          <span className="dir-item-foot">
            <Ring value={exam.mastery_avg} size={36} stroke={4}>
              <span className="dir-ring-num num">{Math.round(exam.mastery_avg)}%</span>
            </Ring>
            <span className="dir-item-foot-text">
              <b>{exam.name}</b>
              <small>
                {exam.kps_count} 个知识点 · {exam.questions_count} 道题
              </small>
            </span>
            <Icon name="arrowRight" size={15} />
          </span>
        )
      )}
    </button>
  )
}

const SUB_STORAGE_KEY = 'zk-exam-subs'

interface SavedSub {
  email: string
  examId: number | null
}

function subKey(itemId: number, examId: number | null): string {
  return `${itemId}:${examId ?? 0}`
}

function readSubs(): Record<string, SavedSub> {
  if (typeof window === 'undefined') return {}
  try {
    const raw = window.localStorage.getItem(SUB_STORAGE_KEY)
    const parsed = raw ? JSON.parse(raw) : {}
    return parsed && typeof parsed === 'object' ? parsed : {}
  } catch {
    return {}
  }
}

function saveSub(itemId: number, examId: number | null, email: string): void {
  if (typeof window === 'undefined') return
  try {
    const all = readSubs()
    all[subKey(itemId, examId)] = { email, examId }
    window.localStorage.setItem(SUB_STORAGE_KEY, JSON.stringify(all))
  } catch {
    /* 本地存储不可用时忽略，不影响订阅结果 */
  }
}

function daysUntil(dateStr?: string | null): number | null {
  if (!dateStr) return null
  const target = new Date(`${dateStr}T00:00:00`)
  if (Number.isNaN(target.getTime())) return null
  const now = new Date()
  const start = new Date(now.getFullYear(), now.getMonth(), now.getDate())
  return Math.round((target.getTime() - start.getTime()) / 86400000)
}

/** 目录条目详情弹窗：考试介绍 + 最近一场考试 + 报名提醒订阅 + 已上线方向 + 相关财会资格入口 */
function DirectoryDetailModal({
  item,
  onClose,
  related,
  onEnter,
}: {
  item: DirectoryItem | null
  onClose: () => void
  related: { exam: ExamSummary; item: DirectoryItem }[]
  onEnter: (exam: ExamSummary) => void
}) {
  const notify = useUi((s) => s.notify)
  const user = useUi((s) => s.user)
  const linked = item?.exams ?? []
  const isAccountingGroup = item ? item.track === 'tech' && item.seq === 38 : false

  const [examChoice, setExamChoice] = useState<number | null>(null)
  const [email, setEmail] = useState('')
  const [subBusy, setSubBusy] = useState(false)
  const [subError, setSubError] = useState<string | null>(null)
  const [subscribed, setSubscribed] = useState<SavedSub | null>(null)

  // 打开新分类时重置订阅表单，并读取本浏览器已订阅状态（登录后只认账号邮箱的订阅）
  useEffect(() => {
    if (!item) return
    const firstExam = item.exams?.[0]?.id ?? null
    setExamChoice(firstExam)
    setEmail(user?.email ?? '')
    setSubError(null)
    setSubBusy(false)
    const saved = readSubs()[subKey(item.id, firstExam)] ?? null
    setSubscribed(
      saved && (!user || saved.email.toLowerCase() === user.email.toLowerCase()) ? saved : null,
    )
  }, [item?.id, user?.email])

  // 切换订阅方向时同步已订阅状态
  useEffect(() => {
    if (!item) return
    const saved = readSubs()[subKey(item.id, examChoice)] ?? null
    setSubscribed(
      saved && (!user || saved.email.toLowerCase() === user.email.toLowerCase()) ? saved : null,
    )
    setSubError(null)
  }, [examChoice, user?.email])

  async function handleSubscribe(e: FormEvent) {
    e.preventDefault()
    if (!item || subBusy) return
    const value = (user?.email ?? email).trim()
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
      setSubError('请输入正确的邮箱地址')
      return
    }
    setSubBusy(true)
    setSubError(null)
    try {
      const res = await api<{
        ok: boolean
        already: boolean
        message: string
        subscription: { email: string }
      }>('/subscriptions', {
        method: 'POST',
        body: { email: value, directory_item_id: item.id, exam_id: examChoice, source: 'landing' },
      })
      const saved: SavedSub = { email: res.subscription.email, examId: examChoice }
      saveSub(item.id, examChoice, saved.email)
      setSubscribed(saved)
      notify(res.message, 'success')
    } catch (err) {
      setSubError(errMsg(err))
    } finally {
      setSubBusy(false)
    }
  }

  const schedule = item?.schedule ?? null
  const intro = item?.intro ?? null
  const days = daysUntil(schedule?.exam_start)
  const factEntries = intro?.facts ? Object.entries(intro.facts).filter(([, v]) => !!v) : []
  return (
    <Modal
      open={!!item}
      onClose={onClose}
      title={item?.name ?? ''}
      width={640}
      footer={
        item && (
          <button type="button" className="btn btn-ghost" onClick={onClose}>
            关闭
          </button>
        )
      }
    >
      {item && (
        <div className="dir-detail">
          <div className="dir-detail-tags">
            <span className={`chip ${item.type === 'admission' ? 'chip-warm' : 'chip-jade'}`}>
              {item.type_label}
            </span>
            <span className="chip chip-soft">{item.track_label}</span>
            <span className="chip chip-soft">
              {item.track === 'tech' ? '专业技术' : '技能人员'} · 第 {item.seq} 项
            </span>
            {item.popularity && (
              <span className={`chip ${item.is_hot ? 'chip-warm' : 'chip-soft'}`}>
                <Icon name="flame" size={12} /> 热度榜第 {item.popularity} 位
              </span>
            )}
          </div>
          <dl className="dir-detail-list">
            <div>
              <dt>实施部门</dt>
              <dd>{item.department || '—'}</dd>
            </div>
            {item.subitems.length > 0 && (
              <div>
                <dt>子项 / 方向</dt>
                <dd>
                  <span className="dir-subitems">
                    {item.subitems.map((s) => (
                      <span className="chip chip-soft xs" key={s}>
                        {s}
                      </span>
                    ))}
                  </span>
                </dd>
              </div>
            )}
            {item.note && (
              <div>
                <dt>备注</dt>
                <dd>{item.note}</dd>
              </div>
            )}
          </dl>

          {intro && (
            <div className="dir-intro">
              <div className="dir-intro-head">
                <span className="dir-intro-icon">
                  <Icon name="book" size={16} />
                </span>
                <div>
                  <b>考试介绍</b>
                  {intro.tagline && <span className="dir-intro-tagline">{intro.tagline}</span>}
                </div>
              </div>
              {intro.summary && <p className="dir-intro-summary">{intro.summary}</p>}
              {factEntries.length > 0 && (
                <dl className="dir-intro-facts">
                  {factEntries.map(([label, value]) => (
                    <div key={label}>
                      <dt>{label}</dt>
                      <dd>{value}</dd>
                    </div>
                  ))}
                </dl>
              )}
              {intro.tips && intro.tips.length > 0 && (
                <ul className="dir-intro-tips">
                  {intro.tips.map((tip) => (
                    <li key={tip}>
                      <Icon name="lightbulb" size={13} />
                      <span>{tip}</span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}

          <div className="dir-exam-next">
            <div className="dir-exam-next-head">
              <div className="dir-exam-next-title">
                <b>
                  <Icon name="clock" size={14} /> 最近一场考试
                </b>
                <span className="muted small">
                  {schedule?.title || `${new Date().getFullYear()} 年度${item.name}考试安排`}
                </span>
              </div>
              {days !== null && days >= 0 && (
                <span className="chip chip-warm">
                  {days === 0 ? '今天开考' : `还有 ${days} 天`}
                </span>
              )}
            </div>
            <div className="dir-exam-grid">
              <div>
                <span>报名时间</span>
                <b>{schedule?.registration || '待官方公布'}</b>
              </div>
              <div>
                <span>考试时间</span>
                <b>{schedule?.exam_date || '待官方公布'}</b>
              </div>
            </div>
            {schedule?.note && <p className="dir-exam-note">{schedule.note}</p>}
            {(schedule?.source || schedule?.updated_at) && (
              <div className="dir-exam-source muted small">
                {schedule?.source && <span>信息来源：{schedule.source}</span>}
                {schedule?.updated_at && <span>信息更新于 {schedule.updated_at}</span>}
              </div>
            )}

            {subscribed ? (
              <div className="dir-sub-done">
                <span className="dir-sub-done-icon">
                  <Icon name="check" size={15} />
                </span>
                <div className="dir-sub-done-text">
                  <b>已订阅报名提醒与最新考试信息</b>
                  <span className="muted small">
                    {subscribed.email} · 报名开始前与最新大纲、考试信息发布时，我们会通过邮件通知你
                  </span>
                </div>
                {!user && (
                  <button
                    type="button"
                    className="btn btn-ghost btn-sm"
                    onClick={() => {
                      setSubscribed(null)
                      setEmail(subscribed.email)
                    }}
                  >
                    更换邮箱
                  </button>
                )}
              </div>
            ) : (
              <form className="dir-sub-form" onSubmit={handleSubscribe}>
                <div className="dir-sub-copy">
                  <b>
                    <Icon name="bell" size={14} /> 订阅报名提醒
                  </b>
                  <span className="muted small">
                    {user
                      ? '使用你的账号邮箱一键订阅，最近一场考试报名开始前提醒你，并第一时间获取对应考试的最新信息。'
                      : '留下邮箱，最近一场考试报名开始前提醒你，并第一时间获取对应考试的大纲、报名与成绩查询等最新信息。'}
                  </span>
                </div>
                {linked.length > 1 && (
                  <label className="dir-sub-exam">
                    <span>订阅方向</span>
                    <select
                      value={examChoice ?? ''}
                      onChange={(e) =>
                        setExamChoice(e.target.value ? Number(e.target.value) : null)
                      }
                      disabled={subBusy}
                    >
                      {linked.map((ex) => (
                        <option key={ex.id} value={ex.id}>
                          {ex.short_name || ex.name}
                        </option>
                      ))}
                    </select>
                  </label>
                )}
                {user ? (
                  <div className="dir-sub-user">
                    <span className="dir-sub-user-mail">
                      <Icon name="mail" size={15} />
                      <span>{user.email}</span>
                    </span>
                    <button type="submit" className="btn btn-primary" disabled={subBusy}>
                      {subBusy ? '订阅中…' : '一键订阅'}
                    </button>
                  </div>
                ) : (
                  <div className="dir-sub-row">
                    <input
                      type="email"
                      placeholder="输入常用邮箱，如 name@example.com"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      disabled={subBusy}
                      aria-label="邮箱地址"
                      required
                    />
                    <button type="submit" className="btn btn-primary" disabled={subBusy}>
                      {subBusy ? '订阅中…' : '订阅提醒'}
                    </button>
                  </div>
                )}
                {subError && (
                  <div className="dir-sub-error">
                    <Icon name="alert" size={13} /> {subError}
                  </div>
                )}
                <span className="dir-sub-privacy muted small">
                  仅用于发送该考试的报名提醒与最新信息，不发送营销邮件，可随时联系退订。
                </span>
              </form>
            )}
          </div>

          {linked.length > 0 ? (
            <div className="dir-levels">
              <div className="dir-levels-head">
                <b>
                  {isAccountingGroup
                    ? '选择会计资格等级（初级 / 中级 / 高级）'
                    : `已上线考试（${linked.length}）`}
                </b>
                <span className="muted small">
                  已上线 {linked.length} 个方向，进度按考试独立记录
                </span>
              </div>
              <div className="dir-level-list">
                {linked.map((ex, i) => (
                  <div className="dir-level-card" key={ex.id}>
                    <div className="dir-level-main">
                      <div className="dir-level-title">
                        <b>{ex.short_name || ex.name}</b>
                        {i === 0 && isAccountingGroup && (
                          <span className="chip chip-jade xs">入门首选</span>
                        )}
                        <span className="muted small">{ex.name}</span>
                      </div>
                      <div className="dir-level-meta">
                        <span>{ex.chapters_count} 章大纲</span>
                        <span>{ex.kps_count} 个知识点</span>
                        <span>{ex.questions_count} 道题</span>
                        <span>默认最新年份考纲/试卷，可切往年</span>
                      </div>
                    </div>
                    <div className="dir-level-side">
                      <Ring value={ex.mastery_avg} size={38} stroke={4}>
                        <span className="dir-ring-num num">{Math.round(ex.mastery_avg)}%</span>
                      </Ring>
                      <button
                        type="button"
                        className="btn btn-primary btn-sm"
                        onClick={() => {
                          onClose()
                          onEnter(ex)
                        }}
                      >
                        开始学习 <Icon name="arrowRight" size={13} />
                      </button>
                    </div>
                  </div>
                ))}
              </div>
              <p className="dir-level-year-tip muted small">
                大纲、教材、试卷与习题默认推荐最新年份（当前 {new Date().getFullYear()}{' '}
                年）；往年大纲/教材与往年试卷、习题可在学习教材页或模拟考试页切换年份或搜索查看。
              </p>
            </div>
          ) : (
            <div className="dir-detail-soon">
              <span className="dir-detail-soon-icon">
                <Icon name="clock" size={18} />
              </span>
              <div>
                <b>题库与课程筹备中</b>
                <span>该项职业资格的考纲、知识点与题库尚未上线。上线后可直接在这里开始学习。</span>
              </div>
            </div>
          )}

          {related.length > 0 && (
            <div className="dir-related">
              <div className="dir-related-head">
                <b>{isAccountingGroup ? '财会相关证书（注册会计师 / 税务师）' : '相关会计方向'}</b>
                <span className="muted small">点击直接进入对应考试</span>
              </div>
              <div className="dir-related-grid">
                {related.map(({ exam: ex, item: srcItem }) => (
                  <button
                    key={ex.id}
                    type="button"
                    className="dir-related-item"
                    onClick={() => {
                      onClose()
                      onEnter(ex)
                    }}
                  >
                    <div className="dir-related-top">
                      <b>{ex.short_name || ex.name}</b>
                      <span className="chip chip-warm xs">{srcItem.type_label}</span>
                    </div>
                    <span className="dir-related-name">{ex.name}</span>
                    <small className="muted">
                      目录{srcItem.track === 'tech' ? '专业技术' : '技能'}第 {srcItem.seq} 项 ·{' '}
                      {ex.kps_count} 知识点 · {ex.questions_count} 题
                    </small>
                  </button>
                ))}
              </div>
            </div>
          )}
        </div>
      )}
    </Modal>
  )
}

/** 只有一场考试时，用横跨整行的宽幅卡片呈现，信息更舒展 */
function ExamFeatureCard({ exam, onEnter }: { exam: ExamSummary; onEnter: () => void }) {
  return (
    <article className="exam-feature card">
      <div className="exam-feature-main">
        <div className="exam-card-tags">
          <span className="chip">{exam.category}</span>
          {exam.short_name && <span className="chip chip-soft">{exam.short_name}</span>}
          <span className="chip chip-jade">
            <Icon name="check" size={12} /> 开放学习
          </span>
        </div>
        <h3 className="exam-feature-title">{exam.name}</h3>
        {exam.description && <p className="exam-feature-desc">{exam.description}</p>}
        <div className="exam-feature-stats">
          <div>
            <b className="num">{exam.chapters_count}</b>
            <span>章节</span>
          </div>
          <div>
            <b className="num">{exam.kps_count}</b>
            <span>知识点</span>
          </div>
          <div>
            <b className="num">{exam.questions_count}</b>
            <span>题库题目</span>
          </div>
          <div>
            <b className="num">{exam.papers_count}</b>
            <span>试卷</span>
          </div>
          <div>
            <b className="num">{exam.duration_min}</b>
            <span>分钟</span>
          </div>
        </div>
        <div className="exam-feature-foot">
          <span className="exam-card-date">
            <Icon name="clock" size={14} /> 考试时长 {exam.duration_min} 分钟 · 及格线{' '}
            {Math.round(exam.pass_ratio * 100)}%
          </span>
          <button className="btn btn-primary" onClick={onEnter}>
            开始学习 <Icon name="arrowRight" size={15} />
          </button>
        </div>
      </div>
      <aside className="exam-feature-side">
        <Ring value={exam.mastery_avg} size={124} stroke={10}>
          <div className="exam-feature-ring">
            <b className="num">{Math.round(exam.mastery_avg)}%</b>
            <small>大纲掌握度</small>
          </div>
        </Ring>
        <p className="exam-feature-note">进入后按你的掌握程度动态组卷，先练最薄弱的知识点。</p>
      </aside>
    </article>
  )
}
