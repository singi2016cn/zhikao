import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from './api'
import { useUi } from './store'
import type {
  AiSettings,
  AuthUser,
  DashboardData,
  ExamDetail,
  ExamSummary,
  GuestSummary,
  HomeData,
} from './types'

export function useHome() {
  return useQuery({ queryKey: ['home'], queryFn: () => api<HomeData>('/home') })
}

export function useExams() {
  return useQuery({ queryKey: ['exams'], queryFn: () => api<{ exams: ExamSummary[] }>('/exams') })
}

export function useExamDetail(id?: number | null, year?: number | null) {
  return useQuery({
    queryKey: ['exam', id, year ?? null],
    queryFn: () => api<{ exam: ExamDetail }>(`/exams/${id}${year ? `?year=${year}` : ''}`),
    enabled: !!id,
  })
}

export function useDashboard(id: number | null) {
  return useQuery({
    queryKey: ['dashboard', id],
    queryFn: () => api<DashboardData>(`/dashboard?exam_id=${id}`),
    enabled: !!id,
  })
}

export function useAiSettings() {
  return useQuery({ queryKey: ['ai-settings'], queryFn: () => api<AiSettings>('/settings/ai') })
}

/** 我的学习清单：用户点击「开始学习」后加入的考试，工作台只展示清单内的考试 */
export function useMyExams() {
  return useQuery({
    queryKey: ['my-exams'],
    queryFn: () => api<{ exams: ExamSummary[] }>('/my-exams'),
  })
}

/** 当前选中的考试（只在学习清单内自动回退到第一场；清单为空时返回 null） */
export function useCurrentExam() {
  const { data, isLoading } = useMyExams()
  const examId = useUi((s) => s.examId)
  const setExamId = useUi((s) => s.setExamId)
  const exams = data?.exams ?? []

  useEffect(() => {
    if (isLoading) return
    if (exams.length === 0) {
      if (examId !== null) setExamId(null)
      return
    }
    if (!examId || !exams.some((e) => e.id === examId)) {
      setExamId(exams[0].id)
    }
  }, [exams, examId, setExamId, isLoading])

  const exam = exams.find((e) => e.id === examId) ?? null
  return { exams, exam, examId: exam?.id ?? null, isLoading }
}

/**
 * 登录态：hydrate 后若本地有 token 而内存里还没有用户信息，拉一次 /auth/me。
 * 在 Providers 顶层调用一次即可；各视图直接用 useUi((s) => s.user) 判断是否已登录。
 */
export function useAuth() {
  const token = useUi((s) => s.token)
  const user = useUi((s) => s.user)
  const hydrated = useUi((s) => s.hydrated)
  const setUser = useUi((s) => s.setUser)
  const clearAuth = useUi((s) => s.clearAuth)

  useEffect(() => {
    if (!hydrated || !token || user) return
    let cancelled = false
    api<{ user: AuthUser | null }>('/auth/me')
      .then((d) => {
        if (cancelled) return
        if (d.user) setUser(d.user)
        else clearAuth()
      })
      .catch(() => {
        /* 网络异常时保留 token，下次再试 */
      })
    return () => {
      cancelled = true
    }
  }, [hydrated, token, user, setUser, clearAuth])

  return { user, token, hydrated }
}

/** 本浏览器匿名访客留下的学习记录概况（登录 / 注册页展示「将自动合并」） */
export function useGuestSummary(enabled = true) {
  const hydrated = useUi((s) => s.hydrated)
  return useQuery({
    queryKey: ['guest-summary'],
    queryFn: () => api<GuestSummary>('/auth/guest-summary'),
    enabled: enabled && hydrated,
  })
}
