import type { CSSProperties } from 'react'
import {
  Archive,
  ArrowLeft,
  ArrowRight,
  Award,
  Bell,
  BookOpen,
  Camera,
  ChartColumn,
  Check,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  CircleX,
  Clock,
  Copy,
  Download,
  Files,
  Flag,
  Flame,
  Home,
  Info,
  Layers,
  Lightbulb,
  List,
  Mail,
  Map,
  MessageSquare,
  MonitorSmartphone,
  Moon,
  NotebookPen,
  Pencil,
  Play,
  Plus,
  RefreshCw,
  RotateCcw,
  Search,
  Send,
  Settings,
  Sparkles,
  Sun,
  Target,
  Trash2,
  TriangleAlert,
  User,
  X,
  Zap,
  type LucideIcon,
} from 'lucide-react'

const P: Record<string, LucideIcon> = {
  home: Home,
  user: User,
  book: BookOpen,
  papers: Files,
  mistakes: CircleX,
  map: Map,
  review: RotateCcw,
  settings: Settings,
  plus: Plus,
  chevronRight: ChevronRight,
  chevronLeft: ChevronLeft,
  chevronDown: ChevronDown,
  check: Check,
  x: X,
  flag: Flag,
  clock: Clock,
  sparkles: Sparkles,
  trash: Trash2,
  download: Download,
  copy: Copy,
  play: Play,
  arrowLeft: ArrowLeft,
  arrowRight: ArrowRight,
  refresh: RefreshCw,
  sun: Sun,
  moon: Moon,
  target: Target,
  alert: TriangleAlert,
  search: Search,
  edit: Pencil,
  lightbulb: Lightbulb,
  chart: ChartColumn,
  list: List,
  flame: Flame,
  award: Award,
  layers: Layers,
  zap: Zap,
  send: Send,
  info: Info,
  mail: Mail,
  bell: Bell,
  message: MessageSquare,
  camera: Camera,
  archive: Archive,
  notebook: NotebookPen,
  devices: MonitorSmartphone,
}

export function Icon({
  name,
  size = 18,
  strokeWidth = 1.7,
  className = '',
  style,
}: {
  name: string
  size?: number
  strokeWidth?: number
  className?: string
  style?: CSSProperties
}) {
  const C = P[name] ?? Info
  return (
    <C
      className={`icon ${className}`}
      style={style}
      size={size}
      strokeWidth={strokeWidth}
      aria-hidden="true"
    />
  )
}
