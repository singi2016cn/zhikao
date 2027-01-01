import { useEffect, useId, type CSSProperties, type ReactNode } from 'react'
import { Icon } from './Icon'
import { LEVEL_LABELS, LEVEL_COLORS, PAPER_KIND_COLORS } from '../lib/constants'
import type { KpLevel } from '../types'

export function Ring({
  value,
  size = 132,
  stroke = 10,
  color = 'var(--accent)',
  track = 'var(--surface-3)',
  children,
}: {
  value: number
  size?: number
  stroke?: number
  color?: string
  track?: string
  children?: ReactNode
}) {
  const r = (size - stroke) / 2
  const c = 2 * Math.PI * r
  const v = Math.max(0, Math.min(100, value))
  return (
    <div className="ring" style={{ width: size, height: size }}>
      <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
        <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke={track} strokeWidth={stroke} />
        <circle
          cx={size / 2}
          cy={size / 2}
          r={r}
          fill="none"
          stroke={color}
          strokeWidth={stroke}
          strokeLinecap="round"
          strokeDasharray={`${(c * v) / 100} ${c}`}
          transform={`rotate(-90 ${size / 2} ${size / 2})`}
          className="ring-val"
        />
      </svg>
      <div className="ring-center">{children}</div>
    </div>
  )
}

export function MasteryBar({
  value,
  level = 'weak',
  height = 6,
}: {
  value: number
  level?: KpLevel | string
  height?: number
}) {
  const color = LEVEL_COLORS[level as KpLevel] ?? 'var(--accent)'
  const w = value <= 0 ? 0 : Math.max(4, Math.min(100, value))
  return (
    <div className="mbar" style={{ height }}>
      <span style={{ width: `${w}%`, background: color }} />
    </div>
  )
}

export function LevelBadge({ level }: { level: KpLevel | string }) {
  const lv = (level as KpLevel) in LEVEL_LABELS ? (level as KpLevel) : 'untouched'
  return (
    <span className={`level-badge lv-${lv}`}>
      <i />
      {LEVEL_LABELS[lv]}
    </span>
  )
}

export function KindTag({
  kind,
  label,
  children,
}: {
  kind: string
  label?: string
  children?: ReactNode
}) {
  const color = PAPER_KIND_COLORS[kind] ?? 'var(--accent)'
  return (
    <span className="kind-tag" style={{ '--kind-color': color } as CSSProperties}>
      {children ?? label ?? kind}
    </span>
  )
}

export function Dots({ n, max = 3 }: { n: number; max?: number }) {
  return (
    <span className="dots" title={`重要度 ${n}/${max}`}>
      {Array.from({ length: max }).map((_, i) => (
        <i key={i} className={i < n ? 'on' : ''} />
      ))}
    </span>
  )
}

export function Spinner({ size = 18 }: { size?: number }) {
  return <span className="spinner" style={{ width: size, height: size }} />
}

export function Loading({ label = '加载中…' }: { label?: string }) {
  return (
    <div className="center-box">
      <Spinner />
      <span>{label}</span>
    </div>
  )
}

export function ErrorBox({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="center-box error-box">
      <Icon name="alert" size={22} />
      <span>{message}</span>
      {onRetry && (
        <button className="btn btn-ghost btn-sm" onClick={onRetry}>
          重试
        </button>
      )}
    </div>
  )
}

export function Empty({
  icon = 'layers',
  title,
  desc,
  children,
}: {
  icon?: string
  title: string
  desc?: string
  children?: ReactNode
}) {
  return (
    <div className="empty">
      <div className="empty-icon">
        <Icon name={icon} size={26} />
      </div>
      <div className="empty-title">{title}</div>
      {desc && <div className="empty-desc">{desc}</div>}
      {children && <div className="empty-actions">{children}</div>}
    </div>
  )
}

export function Modal({
  open,
  onClose,
  title,
  children,
  width = 560,
  footer,
}: {
  open: boolean
  onClose: () => void
  title: ReactNode
  children: ReactNode
  width?: number
  footer?: ReactNode
}) {
  useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
    }
    window.addEventListener('keydown', onKey)
    const prev = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      window.removeEventListener('keydown', onKey)
      document.body.style.overflow = prev
    }
  }, [open, onClose])
  if (!open) return null
  return (
    <div className="modal-mask" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className="modal" style={{ maxWidth: width }} role="dialog" aria-modal="true">
        <div className="modal-head">
          <h3>{title}</h3>
          <button className="icon-btn" onClick={onClose} aria-label="关闭">
            <Icon name="x" size={18} />
          </button>
        </div>
        <div className="modal-body">{children}</div>
        {footer && <div className="modal-foot">{footer}</div>}
      </div>
    </div>
  )
}

export function Donut({
  data,
  size = 132,
  thickness = 16,
  children,
}: {
  data: { label: string; value: number; color: string }[]
  size?: number
  thickness?: number
  children?: ReactNode
}) {
  const total = data.reduce((s, d) => s + d.value, 0)
  const r = (size - thickness) / 2
  const c = 2 * Math.PI * r
  let acc = 0
  return (
    <div className="ring" style={{ width: size, height: size }}>
      <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
        <circle
          cx={size / 2}
          cy={size / 2}
          r={r}
          fill="none"
          stroke="var(--surface-3)"
          strokeWidth={thickness}
        />
        {total > 0 &&
          data.map((d, i) => {
            const len = (d.value / total) * c
            const el = (
              <circle
                key={i}
                cx={size / 2}
                cy={size / 2}
                r={r}
                fill="none"
                stroke={d.color}
                strokeWidth={thickness}
                strokeDasharray={`${Math.max(0, len - 1.5)} ${c}`}
                strokeDashoffset={-acc}
                transform={`rotate(-90 ${size / 2} ${size / 2})`}
              />
            )
            acc += len
            return el
          })}
      </svg>
      <div className="ring-center">{children}</div>
    </div>
  )
}

export function Sparkline({
  values,
  width = 260,
  height = 72,
  color = 'var(--accent)',
}: {
  values: number[]
  width?: number
  height?: number
  color?: string
}) {
  const id = useId().replace(/:/g, '')
  if (values.length === 0) return null
  const pad = 8
  const min = Math.min(...values) - 6
  const max = Math.max(...values) + 6
  const span = Math.max(1, max - min)
  const pts = values.map((v, i) => {
    const x = values.length === 1 ? width / 2 : pad + (i * (width - pad * 2)) / (values.length - 1)
    const y = height - pad - ((v - min) / span) * (height - pad * 2)
    return [x, y]
  })
  const line = pts.map((p) => `${p[0].toFixed(1)},${p[1].toFixed(1)}`).join(' ')
  const area = `${pad},${height - pad} ${line} ${(width - pad).toFixed(1)},${height - pad}`
  return (
    <svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} className="sparkline">
      <defs>
        <linearGradient id={`sg-${id}`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor={color} stopOpacity="0.22" />
          <stop offset="100%" stopColor={color} stopOpacity="0" />
        </linearGradient>
      </defs>
      <polygon points={area} fill={`url(#sg-${id})`} />
      <polyline
        points={line}
        fill="none"
        stroke={color}
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
      {pts.map((p, i) => (
        <circle
          key={i}
          cx={p[0]}
          cy={p[1]}
          r={i === pts.length - 1 ? 3.6 : 2.4}
          fill="var(--surface)"
          stroke={color}
          strokeWidth="1.8"
        />
      ))}
    </svg>
  )
}

export function Stepper({
  value,
  onChange,
  min = 0,
  max = 99,
  step = 1,
}: {
  value: number
  onChange: (v: number) => void
  min?: number
  max?: number
  step?: number
}) {
  return (
    <div className="stepper">
      <button
        type="button"
        onClick={() => onChange(Math.max(min, value - step))}
        disabled={value <= min}
        aria-label="减少"
      >
        −
      </button>
      <span>{value}</span>
      <button
        type="button"
        onClick={() => onChange(Math.min(max, value + step))}
        disabled={value >= max}
        aria-label="增加"
      >
        +
      </button>
    </div>
  )
}

export function Tabs<T extends string>({
  tabs,
  value,
  onChange,
}: {
  tabs: { key: T; label: ReactNode }[]
  value: T
  onChange: (v: T) => void
}) {
  return (
    <div className="tabs" role="tablist">
      {tabs.map((t) => (
        <button
          key={t.key}
          type="button"
          role="tab"
          aria-selected={value === t.key}
          className={`tab ${value === t.key ? 'active' : ''}`}
          onClick={() => onChange(t.key)}
        >
          {t.label}
        </button>
      ))}
    </div>
  )
}

export function Field({
  label,
  hint,
  children,
}: {
  label: string
  hint?: ReactNode
  children: ReactNode
}) {
  return (
    <label className="field">
      <span className="field-label">{label}</span>
      {children}
      {hint && <span className="field-hint">{hint}</span>}
    </label>
  )
}

/** 分数条：带及格线刻度 */
export function PassScale({
  score,
  total,
  pass,
  height = 10,
}: {
  score: number
  total: number
  pass: number
  height?: number
}) {
  const pctOf = (v: number) => Math.max(0, Math.min(100, (v / Math.max(1, total)) * 100))
  const passed = score >= pass
  return (
    <div className="pass-scale">
      <div className="pass-track" style={{ height }}>
        <div
          className="pass-fill"
          style={{
            width: `${pctOf(score)}%`,
            background: passed ? 'var(--jade)' : 'var(--accent)',
          }}
        />
        <div className="pass-mark" style={{ left: `${pctOf(pass)}%` }} />
      </div>
      <div className="pass-labels">
        <span>0</span>
        <span className="pass-label" style={{ left: `${pctOf(pass)}%` }}>
          及格线 {pass}
        </span>
        <span>{total}</span>
      </div>
    </div>
  )
}
