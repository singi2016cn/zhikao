import type { KpLevel, QType } from '../types'

export const LEVEL_LABELS: Record<KpLevel, string> = {
  untouched: '未学习',
  weak: '薄弱',
  learning: '巩固中',
  familiar: '熟悉',
  mastered: '已掌握',
}

export const LEVEL_ORDER: KpLevel[] = ['mastered', 'familiar', 'learning', 'weak', 'untouched']

export const LEVEL_COLORS: Record<KpLevel, string> = {
  untouched: 'var(--lv-untouched)',
  weak: 'var(--lv-weak)',
  learning: 'var(--lv-learning)',
  familiar: 'var(--lv-familiar)',
  mastered: 'var(--lv-mastered)',
}

export const TYPE_LABELS: Record<QType, string> = {
  single: '单选题',
  multiple: '多选题',
  judge: '判断题',
  short: '简答题',
}

export const ERROR_TYPE_LABELS: Record<string, string> = {
  concept: '概念不清',
  memory: '记忆混淆',
  careless: '审题失误',
  calc: '计算失误',
  blindspot: '知识盲区',
  method: '方法不当',
}

export const ERROR_TYPE_COLORS: Record<string, string> = {
  concept: '#BC4127',
  memory: '#B37A16',
  careless: '#356885',
  calc: '#7A5EA8',
  blindspot: '#8A8375',
  method: '#2E7D5B',
}

export const PAPER_KIND_COLORS: Record<string, string> = {
  diagnostic: 'var(--blue)',
  standard: 'var(--accent)',
  targeted: 'var(--amber)',
  mock: 'var(--ink)',
  chapter: 'var(--jade)',
  mistake: 'var(--rose)',
  review: 'var(--amber)',
}

export const CATEGORIES = ['职业资格考试', '学历考试', '语言考试', '技能认证', '学科课程', '其他']

export const AI_PRESETS = [
  {
    id: 'deepseek',
    name: 'DeepSeek',
    base_url: 'https://api.deepseek.com/v1',
    model: 'deepseek-chat',
  },
  {
    id: 'qwen',
    name: '通义千问',
    base_url: 'https://dashscope.aliyuncs.com/compatible-mode/v1',
    model: 'qwen-plus',
  },
  { id: 'openai', name: 'OpenAI', base_url: 'https://api.openai.com/v1', model: 'gpt-4o-mini' },
  {
    id: 'siliconflow',
    name: '硅基流动',
    base_url: 'https://api.siliconflow.cn/v1',
    model: 'deepseek-ai/DeepSeek-V3',
  },
  {
    id: 'zhipu',
    name: '智谱 AI',
    base_url: 'https://open.bigmodel.cn/api/paas/v4',
    model: 'glm-4-plus',
  },
  { id: 'custom', name: '自定义', base_url: '', model: '' },
]
