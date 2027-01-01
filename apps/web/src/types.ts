export type KpLevel = 'untouched' | 'weak' | 'learning' | 'familiar' | 'mastered'
export type QType = 'single' | 'multiple' | 'judge' | 'short'

export interface Counts {
  single: number
  multiple: number
  judge: number
  short: number
}

export interface KpState {
  mastery: number
  level: KpLevel
  attempts: number
  correct: number
  correct_streak: number
  due_at: number | null
  due: boolean
  interval_days: number
  ease: number
  reps: number
  lapses: number
  last_practiced_at: string | null
}

export interface ExamSummary {
  id: number
  name: string
  category: string
  directory_item_id?: number | null
  short_name: string | null
  description: string | null
  exam_date: string | null
  duration_min: number
  pass_ratio: number
  color: string
  source: string
  chapters_count: number
  kps_count: number
  questions_count: number
  papers_count: number
  attempts_count: number
  mastery_avg: number
  mastered_count: number
  last_attempt_at: string | null
  created_at: string | null
}

export interface Kp {
  id: number
  name: string
  summary: string | null
  base_summary?: string | null
  summary_year?: number | null
  has_year_summary?: boolean
  importance: number
  position?: number
  state: KpState | null
}

export interface Chapter {
  id: number
  name: string
  description: string | null
  year_note?: string | null
  position?: number
  mastery_avg?: number
  kps: Kp[]
}

export interface SyllabusEdition {
  year: number
  label: string
  note: string
  changes: string[]
  is_latest: boolean
}

export interface Template {
  id: string
  name: string
  desc: string
  counts: Counts
  minutes: number
}

export interface ExamDetail extends ExamSummary {
  chapters: Chapter[]
  due_count: number
  open_mistakes: number
  templates: Template[]
  /** 可用的大纲/教材年份列表（按年份倒序，最新在前） */
  syllabus_years?: number[]
  default_year?: number | null
  selected_year?: number | null
  syllabus_edition?: SyllabusEdition | null
}

export interface PaperSummary {
  id: number
  exam_id: number
  title: string
  kind: string
  kind_label: string
  /** 试卷所属年份（考纲/真题年度），null 表示未分年份 */
  year?: number | null
  question_count: number
  counts: Counts
  duration_min: number
  total_score: number
  pass_score: number
  status: string
  meta: Record<string, unknown> | null
  attempts_count: number
  /** 是否由当前用户 / 本浏览器创建（首页公开热门卷为 false，只能作答不能删除） */
  is_owner?: boolean
  created_at: string
  latest_submitted: {
    id: number
    score: number
    total_score: number
    accuracy: number
    correct_count: number
    wrong_count: number
    submitted_at: string | null
  } | null
  active_attempt: { id: number; answered: number; started_at: string | null } | null
}

export interface RunnerQuestion {
  id: number
  index: number
  type: QType
  difficulty: number
  stem: string
  options: { key: string; text: string }[]
  reference_answer: string | null
  score: number
  kp_names: string[]
}

export interface RunnerData {
  attempt: {
    id: number
    paper_id: number
    exam_id: number
    status: string
    started_at: string
    progress: {
      answers?: Record<string, string[]>
      flagged?: Record<string, boolean>
      time_by_q?: Record<string, number>
      current?: number
    } | null
  }
  paper: {
    id: number
    title: string
    kind: string
    kind_label: string
    duration_min: number
    total_score: number
    pass_score: number
    question_count: number
  }
  exam: { id: number; name: string }
  questions: RunnerQuestion[]
}

export interface AiErrorType {
  type: string
  label: string
  comment: string
}

export interface AiAnalysis {
  overall: string
  error_types: Record<string, AiErrorType>
  advice: string[]
  focus_kp_ids: number[]
  next_step: string
  model: string
  generated_at: string
}

export interface KpEffect {
  kp_id: number
  name: string
  chapter_id: number
  before: number
  after: number
  level: KpLevel
}

export interface LocalAnalysis {
  headline: string
  passed: boolean
  rate: number
  chapter_stats: {
    chapter_id: number
    name: string
    total: number
    correct: number
    rate: number
  }[]
  error_type_counts: Record<string, { label: string; count: number }>
  unanswered: number
  weak_points: { kp_id: number; name: string; mastery: number; level: KpLevel }[]
  newly_mastered: string[]
  improved: { kp_id: number; name: string; before: number; after: number }[]
  suggestions: string[]
  duration_sec: number
  question_errors?: Record<string, string>
}

export interface ReportQuestion extends Omit<RunnerQuestion, 'kp_names'> {
  answer: string[]
  explanation: string | null
  chapter_id: number | null
  chapter_name: string | null
  kp_ids: number[]
  kp_names: string[]
  user_answer: string[]
  is_correct: boolean
  answered: boolean
  earned: number
  time_sec: number | null
  error_type: string | null
}

export interface AttemptReport {
  attempt: {
    id: number
    paper_id: number
    exam_id: number
    status: string
    score: number
    total_score: number
    correct_count: number
    wrong_count: number
    duration_sec: number
    started_at: string
    submitted_at: string
    analysis: LocalAnalysis
    kp_effects: KpEffect[]
    ai_analysis: AiAnalysis | null
  }
  paper: {
    id: number
    title: string
    kind: string
    kind_label: string
    duration_min: number
    total_score: number
    pass_score: number
    question_count: number
  }
  exam: { id: number; name: string; category: string; pass_ratio: number }
  questions: ReportQuestion[]
}

export interface MistakeQuestion {
  id: number
  type: QType
  difficulty: number
  stem: string
  options: { key: string; text: string }[]
  answer: string[]
  explanation: string | null
  reference_answer: string | null
  chapter_id: number | null
  chapter_name: string | null
  kp_ids: number[]
  kp_names: string[]
}

export interface Mistake {
  id: number
  question_id: number
  wrong_count: number
  status: 'open' | 'mastered'
  resolve_streak: number
  error_type: string | null
  error_type_label: string | null
  note: string | null
  last_wrong_at: string | null
  resolved_at: string | null
  history: { at: string; answer: string[]; correct: boolean }[]
  question: MistakeQuestion | null
}

export interface MistakeListResponse {
  mistakes: Mistake[]
  stats: { total: number; open: number; mastered: number; wrong_total: number }
}

export interface PriorityKp {
  kp_id: number
  name: string
  chapter_id: number
  chapter_name: string
  importance: number
  mastery: number
  level: KpLevel
  attempts: number
  due: boolean
  due_at: number | null
  open_mistakes: number
  priority: number
  reason: string
  overdue_days?: number
}

export interface DashboardData {
  exam: ExamSummary | null
  mastery: { avg: number; total: number; levels: Record<KpLevel, number> }
  due_count: number
  mistakes: { open: number; total: number }
  today: { questions: number; papers: number; kinds: string[]; accuracy: number | null }
  total_questions: number
  attempts_count: number
  streak: number
  weak_kps: PriorityKp[]
  trend: {
    attempt_id: number
    label: string
    accuracy: number
    score: number
    total_score: number
  }[]
  recent_attempts: {
    attempt_id: number
    paper_id: number
    paper_title: string
    kind: string
    kind_label: string
    score: number
    total_score: number
    accuracy: number
    submitted_at: string | null
  }[]
  active: {
    attempt_id: number
    paper_id: number
    paper_title: string
    kind: string
    kind_label: string
    answered: number
    question_count: number
    started_at: string | null
  } | null
  ai_configured: boolean
}

export interface MasteryResponse {
  exam: { id: number; name: string }
  summary: {
    total: number
    untouched: number
    weak: number
    learning: number
    familiar: number
    mastered: number
    due: number
    avg: number
  }
  chapters: Chapter[]
}

export interface ReviewResponse {
  due: PriorityKp[]
  due_count: number
  upcoming: { date: string; label: string; count: number; kps: string[] }[]
}

export interface AiSettings {
  configured: boolean
  provider: string
  base_url: string
  model: string
  temperature: number
  api_key_masked: string
  source: 'settings' | 'env' | 'none'
  presets: { id: string; name: string; base_url: string; model: string }[]
}

export interface OutlineDraft {
  name: string
  category: string
  short_name?: string
  description?: string
  exam_date?: string
  duration_min: number
  pass_ratio: number
  chapters: {
    name: string
    description?: string
    kps: { name: string; summary?: string; importance?: number }[]
  }[]
}

export interface HotPaper extends PaperSummary {
  hot_score: number
  exam: {
    id: number | null
    name: string | null
    short_name: string | null
    category: string | null
  } | null
}

/** 考试分类介绍（后台可编辑，前台「考试分类」详情弹窗展示） */
export interface DirectoryIntro {
  tagline?: string
  summary?: string
  /** 要点：项目 => 内容（如 报考条件、考试科目、考试形式…） */
  facts?: Record<string, string>
  tips?: string[]
}

/** 最近一场考试信息（报名 / 考试时间等） */
export interface DirectorySchedule {
  year?: number
  title?: string
  registration?: string | null
  exam_date?: string | null
  /** 最近一场考试开始日期（YYYY-MM-DD，用于倒计时；未确认时为空） */
  exam_start?: string | null
  note?: string | null
  source?: string | null
  updated_at?: string | null
}

/** 《国家职业资格目录》条目（与已上线考试关联） */
export interface DirectoryItem {
  id: number
  seq: number
  name: string
  department: string | null
  type: 'admission' | 'evaluation'
  type_label: string
  track: 'tech' | 'skill'
  track_label: string
  subitems: string[]
  note: string | null
  /** 考试介绍 */
  intro?: DirectoryIntro | null
  /** 最近一场考试信息 */
  schedule?: DirectorySchedule | null
  /** 报考热度排名（1 = 最热门） */
  popularity: number | null
  /** 是否属于热度前 10 的「热门」职业资格 */
  is_hot: boolean
  exam: ExamSummary | null
  exams: ExamSummary[]
}

export interface DirectoryType {
  key: 'admission' | 'evaluation'
  name: string
  count: number
  items: DirectoryItem[]
}

export interface DirectoryTrack {
  key: 'tech' | 'skill'
  name: string
  count: number
  types: DirectoryType[]
}

export interface DirectoryData {
  edition: string
  note: string
  stats: {
    total: number
    tech: number
    skill: number
    admission: number
    evaluation: number
    online: number
  }
  tracks: DirectoryTrack[]
}

export interface HomeData {
  exams: ExamSummary[]
  hot_papers: HotPaper[]
  stats: { exams: number; kps: number; questions: number }
  directory: DirectoryData
}

/* ---------- 账号与游客合并 ---------- */

export interface AuthUser {
  id: number
  name: string
  email: string
  is_admin: boolean
  created_at: string | null
}

export interface MergeStats {
  attempts: number
  papers: number
  mistakes: number
  kp_states: number
}

export interface AuthResponse {
  token: string
  user: AuthUser
  merged: MergeStats
}

export interface GuestSummary {
  attempts: number
  papers: number
  mistakes: number
  kps: number
  last_attempt_at: string | null
}
