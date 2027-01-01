'use client'

import { useCallback, useEffect, useRef, useState } from 'react'
import { toJpeg } from 'html-to-image'
import { api, errMsg } from '../api'
import { useUi } from '../store'
import { Icon } from './Icon'
import { Modal, Spinner } from './ui'

type FeedbackType = 'suggestion' | 'bug'
interface ShotItem {
  key: string
  name: string
  dataUrl: string
}

const MAX_IMAGES = 5
const recentErrors: string[] = []
let errorHookBound = false

function bindErrorHooks() {
  if (errorHookBound || typeof window === 'undefined') return
  errorHookBound = true
  const push = (msg: string) => {
    recentErrors.push(`${new Date().toISOString()} ${msg.slice(0, 500)}`)
    if (recentErrors.length > 20) recentErrors.shift()
  }
  window.addEventListener('error', (e) => {
    if (e.message) push(`${e.message}${e.filename ? ` @ ${e.filename}:${e.lineno}` : ''}`)
  })
  window.addEventListener('unhandledrejection', (e) => {
    const reason =
      e.reason instanceof Error
        ? `${e.reason.message}\n${e.reason.stack ?? ''}`
        : String(e.reason ?? '')
    if (reason) push(`Unhandled rejection: ${reason}`)
  })
}

function dataUrlToBlob(dataUrl: string): Blob {
  const [header, base64] = dataUrl.split(',')
  const mime = header.match(/:(.*?);/)?.[1] || 'image/jpeg'
  const binary = atob(base64)
  const bytes = new Uint8Array(binary.length)
  for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i)
  return new Blob([bytes], { type: mime })
}

/** 压缩图片到适合上传的大小（最长边限制 + JPEG 质量压缩） */
async function compressImage(dataUrl: string, maxEdge = 1400, quality = 0.82): Promise<string> {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => {
      const scale = Math.min(1, maxEdge / Math.max(img.width, img.height, 1))
      const w = Math.max(1, Math.round(img.width * scale))
      const h = Math.max(1, Math.round(img.height * scale))
      const canvas = document.createElement('canvas')
      canvas.width = w
      canvas.height = h
      const ctx = canvas.getContext('2d')
      if (!ctx) return reject(new Error('canvas unavailable'))
      ctx.fillStyle = '#ffffff'
      ctx.fillRect(0, 0, w, h)
      ctx.drawImage(img, 0, 0, w, h)
      resolve(canvas.toDataURL('image/jpeg', quality))
    }
    img.onerror = () => reject(new Error('image decode failed'))
    img.src = dataUrl
  })
}

function readFileAsDataUrl(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result))
    reader.onerror = () => reject(new Error('read failed'))
    reader.readAsDataURL(file)
  })
}

/** 在弹窗打开前/打开中截取当前页面快照（自动过滤反馈组件自身的 DOM） */
async function capturePageSnapshot(): Promise<string | null> {
  try {
    const raw = await Promise.race([
      toJpeg(document.body, {
        quality: 0.85,
        pixelRatio: 1,
        cacheBust: true,
        filter: (node) => {
          const el = node as HTMLElement
          if (el && el.classList && el.classList.contains('feedback-widget-root')) return false
          return true
        },
      }),
      new Promise<null>((resolve) => setTimeout(() => resolve(null), 6000)),
    ])
    if (!raw) return null
    return await compressImage(raw, 1280, 0.8)
  } catch {
    return null
  }
}

export default function FeedbackWidget() {
  const theme = useUi((s) => s.theme)
  const examId = useUi((s) => s.examId)
  const notify = useUi((s) => s.notify)

  const [open, setOpen] = useState(false)
  const [type, setType] = useState<FeedbackType>('suggestion')
  const [description, setDescription] = useState('')
  const [contact, setContact] = useState('')
  const [autoShot, setAutoShot] = useState<string | null>(null)
  const [shotLoading, setShotLoading] = useState(false)
  const [shots, setShots] = useState<ShotItem[]>([])
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [doneId, setDoneId] = useState<number | null>(null)
  const fileRef = useRef<HTMLInputElement | null>(null)
  const shotTimer = useRef<ReturnType<typeof setTimeout> | null>(null)

  useEffect(() => {
    bindErrorHooks()
    return () => {
      if (shotTimer.current) clearTimeout(shotTimer.current)
    }
  }, [])

  const runAutoCapture = useCallback(async () => {
    setShotLoading(true)
    // 等一帧，确保弹窗已经渲染，随后 html-to-image 通过 filter 跳过 feedback-widget-root
    const dataUrl = await capturePageSnapshot()
    setAutoShot(dataUrl)
    setShotLoading(false)
  }, [])

  const openModal = () => {
    setError(null)
    setDoneId(null)
    setOpen(true)
    void runAutoCapture()
  }

  const closeModal = () => {
    if (submitting) return
    setOpen(false)
    setTimeout(() => {
      setDescription('')
      setContact('')
      setShots([])
      setAutoShot(null)
      setError(null)
      setDoneId(null)
    }, 200)
  }

  const totalCount = (autoShot ? 1 : 0) + shots.length

  const onPickFiles = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(e.target.files ?? [])
    e.target.value = ''
    if (!files.length) return
    const room = MAX_IMAGES - totalCount
    if (files.length > room) {
      notify(`最多附带 ${MAX_IMAGES} 张截图（含自动截图）`, 'info')
    }
    const next: ShotItem[] = []
    for (const file of files.slice(0, Math.max(0, room))) {
      if (!file.type.startsWith('image/')) continue
      try {
        const raw = await readFileAsDataUrl(file)
        const compressed =
          file.size < 400 * 1024 && file.type === 'image/jpeg' ? raw : await compressImage(raw)
        next.push({
          key: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
          name: file.name,
          dataUrl: compressed,
        })
      } catch {
        notify(`图片「${file.name}」读取失败，已跳过`, 'error')
      }
    }
    setShots((prev) => [...prev, ...next])
  }

  const collectContext = () => {
    if (typeof window === 'undefined') return {}
    const nav = window.navigator
    return {
      url: window.location.href,
      path: `${window.location.pathname}${window.location.search}${window.location.hash}`,
      title: document.title,
      referrer: document.referrer || '',
      exam_id: examId,
      theme,
      user_agent: nav.userAgent,
      language: nav.language,
      platform:
        (nav as Navigator & { userAgentData?: { platform?: string } }).userAgentData?.platform ||
        nav.platform ||
        '',
      screen: `${window.screen?.width ?? 0}x${window.screen?.height ?? 0}`,
      viewport: `${window.innerWidth}x${window.innerHeight}`,
      timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || '',
      client_time: new Date().toISOString(),
      online: nav.onLine,
      recent_errors: recentErrors.slice(-8),
    }
  }

  const submit = async () => {
    const text = description.trim()
    if (text.length < 4) {
      setError('请至少写 4 个字描述一下你的建议或遇到的问题。')
      return
    }
    setSubmitting(true)
    setError(null)
    try {
      const form = new FormData()
      form.append('type', type)
      form.append('description', text)
      if (contact.trim()) form.append('contact', contact.trim())
      form.append('context', JSON.stringify(collectContext()))

      if (autoShot) {
        form.append('images[]', dataUrlToBlob(autoShot), `auto-screenshot-${Date.now()}.jpg`)
      }
      shots.forEach((s, i) => {
        form.append('images[]', dataUrlToBlob(s.dataUrl), `upload-${i + 1}.jpg`)
      })

      const res = await api<{ id: number; message: string }>('/feedback', {
        method: 'POST',
        body: form,
      })
      setDoneId(res.id)
      notify('反馈已提交，感谢你的反馈！', 'success')
    } catch (err) {
      setError(errMsg(err))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="feedback-widget-root">
      {!open && (
        <button
          type="button"
          className="feedback-fab"
          onClick={openModal}
          title="提交功能建议或 Bug 反馈"
        >
          <Icon name="message" size={17} />
          <span>建议 / Bug 反馈</span>
        </button>
      )}

      <Modal
        open={open}
        onClose={closeModal}
        title={doneId ? '反馈已提交' : '意见与 Bug 反馈'}
        width={560}
        footer={
          doneId ? (
            <>
              <button
                type="button"
                className="btn btn-ghost"
                onClick={() => {
                  setDoneId(null)
                  setDescription('')
                  setShots([])
                  setAutoShot(null)
                }}
              >
                再提一条
              </button>
              <button type="button" className="btn btn-primary" onClick={closeModal}>
                完成
              </button>
            </>
          ) : (
            <>
              <span className="feedback-foot-hint">将自动附带当前页面信息与截图</span>
              <button
                type="button"
                className="btn btn-primary"
                onClick={submit}
                disabled={submitting}
              >
                {submitting ? (
                  '提交中…'
                ) : (
                  <>
                    <Icon name="send" size={15} /> 提交反馈
                  </>
                )}
              </button>
            </>
          )
        }
      >
        {doneId ? (
          <div className="feedback-done">
            <div className="feedback-done-icon">
              <Icon name="check" size={26} />
            </div>
            <h4>感谢你的反馈！</h4>
            <p>
              反馈单号 <b className="num">#{doneId}</b> 已记录到后台，我们会尽快查看与处理。
            </p>
          </div>
        ) : (
          <>
            <div className="field">
              <div className="field-label">反馈类型</div>
              <div className="seg">
                <button
                  type="button"
                  className={`seg-item ${type === 'suggestion' ? 'active jade' : ''}`}
                  onClick={() => setType('suggestion')}
                >
                  <Icon name="lightbulb" size={14} /> 功能建议
                </button>
                <button
                  type="button"
                  className={`seg-item ${type === 'bug' ? 'active rose' : ''}`}
                  onClick={() => setType('bug')}
                >
                  <Icon name="alert" size={14} /> Bug 反馈
                </button>
              </div>
            </div>

            <div className="field">
              <label htmlFor="feedback-desc" className="field-label">
                {type === 'bug' ? 'Bug 描述（建议写明操作步骤和期望表现）' : '建议描述'}
                <span className="feedback-required">*</span>
              </label>
              <textarea
                id="feedback-desc"
                className="input feedback-textarea"
                rows={4}
                maxLength={3000}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                placeholder={
                  type === 'bug'
                    ? '例如：在模拟考试交卷后点击「查看报告」，页面显示 404。期望能正常打开报告。'
                    : '例如：希望在错题本支持按章节筛选，方便集中攻克薄弱章节。'
                }
              />
            </div>

            <div className="field">
              <div className="field-label">
                现场截图（自动截图 1 张 + 手动上传，最多 {MAX_IMAGES} 张）
              </div>
              <div className="feedback-shots">
                {shotLoading && (
                  <div className="feedback-shot-card is-loading">
                    <Spinner size={20} />
                    <small>自动截图中…</small>
                  </div>
                )}
                {!shotLoading && autoShot && (
                  <div className="feedback-shot-card">
                    <a href={autoShot} target="_blank" rel="noreferrer" title="查看自动截图大图">
                      <img src={autoShot} alt="自动截图" />
                    </a>
                    <div className="feedback-shot-meta">
                      <span>自动截图</span>
                      <div className="feedback-shot-ops">
                        <button
                          type="button"
                          onClick={() => void runAutoCapture()}
                          title="重新截取当前页面"
                        >
                          重拍
                        </button>
                        <button type="button" onClick={() => setAutoShot(null)} title="移除">
                          删除
                        </button>
                      </div>
                    </div>
                  </div>
                )}
                {!shotLoading && !autoShot && (
                  <button
                    type="button"
                    className="feedback-shot-add is-auto"
                    onClick={() => void runAutoCapture()}
                  >
                    <Icon name="camera" size={18} />
                    <span>补拍当前页</span>
                  </button>
                )}
                {shots.map((s, idx) => (
                  <div key={s.key} className="feedback-shot-card">
                    <a
                      href={s.dataUrl}
                      target="_blank"
                      rel="noreferrer"
                      title={`查看大图：${s.name}`}
                    >
                      <img src={s.dataUrl} alt={s.name} />
                    </a>
                    <div className="feedback-shot-meta">
                      <span>截图 {autoShot ? idx + 2 : idx + 1}</span>
                      <div className="feedback-shot-ops">
                        <button
                          type="button"
                          onClick={() => setShots((prev) => prev.filter((it) => it.key !== s.key))}
                        >
                          删除
                        </button>
                      </div>
                    </div>
                  </div>
                ))}
                <button
                  type="button"
                  className="feedback-shot-add"
                  onClick={() => fileRef.current?.click()}
                  disabled={totalCount >= MAX_IMAGES}
                  title={totalCount >= MAX_IMAGES ? `最多 ${MAX_IMAGES} 张截图` : '上传错误截图'}
                >
                  <Icon name="plus" size={18} />
                  <span>上传截图</span>
                </button>
                <input
                  ref={fileRef}
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  multiple
                  hidden
                  onChange={onPickFiles}
                />
              </div>
            </div>

            <div className="field">
              <label htmlFor="feedback-contact" className="field-label">
                联系方式（选填，方便进一步确认问题）
              </label>
              <input
                id="feedback-contact"
                className="input"
                maxLength={120}
                value={contact}
                onChange={(e) => setContact(e.target.value)}
                placeholder="邮箱或微信（不填也可以直接提交）"
              />
            </div>

            <div className="feedback-context-preview">
              <Icon name="info" size={14} />
              <span>
                已自动收集：当前页面 {typeof window !== 'undefined' ? window.location.pathname : ''}
                、浏览器与视口信息、当前考试、最近报错记录（不含密码等敏感信息）。
              </span>
            </div>

            {error && (
              <div className="feedback-error">
                <Icon name="alert" size={14} /> {error}
              </div>
            )}
          </>
        )}
      </Modal>
    </div>
  )
}
