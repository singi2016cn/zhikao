#!/usr/bin/env node
/**
 * 一键启动本地开发环境：Laravel API (127.0.0.1:8000) + Next.js 前端 (127.0.0.1:3000)。
 * 零第三方依赖，仅用 Node 内置模块。
 *   node scripts/dev.mjs
 */
import { spawn } from 'node:child_process'
import { existsSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import net from 'node:net'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const apiDir = resolve(root, 'apps/api')
const webDir = resolve(root, 'apps/web')

const COLORS = { api: '\x1b[36m', web: '\x1b[35m', sys: '\x1b[33m', reset: '\x1b[0m' }
const log = (who, msg) => {
  const prefix = `${COLORS[who] ?? ''}[${who}]${COLORS.reset}`
  for (const line of String(msg).split('\n')) {
    if (line.trim() !== '') process.stdout.write(`${prefix} ${line}\n`)
  }
}

function checkPort(port, host = '127.0.0.1') {
  return new Promise((resolvePort) => {
    const sock = net.connect({ port, host })
    sock.setTimeout(800)
    sock.once('connect', () => {
      sock.destroy()
      resolvePort(true)
    })
    sock.once('error', () => resolvePort(false))
    sock.once('timeout', () => {
      sock.destroy()
      resolvePort(false)
    })
  })
}

const children = []
let shuttingDown = false

function start(name, cmd, args, cwd, extraEnv = {}) {
  const child = spawn(cmd, args, { cwd, env: { ...process.env, ...extraEnv }, stdio: ['ignore', 'pipe', 'pipe'] })
  child.stdout.on('data', (d) => log(name, d.toString()))
  child.stderr.on('data', (d) => log(name, d.toString()))
  child.on('exit', (code, signal) => {
    if (shuttingDown) return
    log('sys', `${name} 进程已退出（code=${code ?? 'null'} signal=${signal ?? 'null'}）`)
    shutdown(code ?? 1)
  })
  children.push(child)
  return child
}

function shutdown(code = 0) {
  if (shuttingDown) return
  shuttingDown = true
  for (const child of children) {
    if (!child.killed) child.kill('SIGTERM')
  }
  setTimeout(() => process.exit(code), 300)
}

process.on('SIGINT', () => shutdown(0))
process.on('SIGTERM', () => shutdown(0))

const main = async () => {
  if (!existsSync(resolve(webDir, 'node_modules'))) {
    log('sys', '未找到 apps/web/node_modules，请先执行：npm run install:web')
    process.exit(1)
  }
  if (!existsSync(resolve(apiDir, 'vendor'))) {
    log('sys', '未找到 apps/api/vendor，请先执行：cd apps/api && composer install')
    process.exit(1)
  }

  const pgUp = await checkPort(5432)
  if (!pgUp) {
    log('sys', '提示：本机 5432 端口没有在监听，PostgreSQL 可能未启动（FlyEnv 中启动 PostgreSQL 后再运行）。')
  }

  const apiUp = await checkPort(8000)
  const webUp = await checkPort(3000)
  if (apiUp) log('sys', '检测到 8000 端口已有服务在运行，跳过启动 Laravel API。')
  else start('api', 'php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8000'], apiDir)
  if (webUp) log('sys', '检测到 3000 端口已有服务在运行，跳过启动 Next.js 前端。')
  else start('web', 'npm', ['run', 'dev'], webDir)

  setTimeout(() => {
    log('sys', '—'.repeat(46))
    log('sys', '知考已启动：前端 http://127.0.0.1:3000 · API http://127.0.0.1:8000/api/health')
    log('sys', '按 Ctrl+C 同时停止前后端。')
    log('sys', '—'.repeat(46))
  }, 1500)
}

main()
