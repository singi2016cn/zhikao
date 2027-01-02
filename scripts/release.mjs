#!/usr/bin/env node
/**
 * 一键发布脚本：测试通过 → 升版本 → 提交 → 打 tag → 推送 GitHub。
 *
 * 用法：
 *   npm run release                                  # 默认 patch 升版（首次发布使用 package.json 当前版本）
 *   npm run release -- --message "feat: 本次改动说明"
 *   npm run release -- --bump minor --message "feat: ..."
 *   npm run release -- --version 2.0.0 --message "..."
 *   npm run release -- --skip-tests                  # 仅紧急情况跳过全部门禁检查
 *
 * 流程（本地门禁与 GitHub Actions「backend-check / frontend-check」保持一致）：
 *   1. 后端 PHP 语法检查（php -l）
 *   2. 后端 Composer 配置校验（composer validate --strict）
 *   3. 后端 Laravel Pint 代码风格检查（pint --test）
 *   4. 后端全量测试（apps/api，自动读取 apps/api/.env 的 PostgreSQL 连接）
 *   5. 前端 ESLint 与 Prettier 格式检查
 *   6. 前端 TypeScript 类型检查（tsc --noEmit）
 *   7. 前端生产构建（next build）
 *   8. 按最新 tag 计算版本并写回根 package.json
 *   9. 从 main 新建功能分支 feature-vX.Y.Z（禁止直接向 main 提交）
 *   10. 在功能分支上 git add -A → git commit → 推送 feature-vX.Y.Z 到 origin
 *   11. gh pr create 创建合并到 main 的 PR → 等待 GitHub Actions 检查全部通过
 *   12. gh pr merge 合并 PR（main 已开启分支保护，必须走 PR）→ 拉取 main → 打 tag vX.Y.Z → 推送 tag
 *
 * 任一步失败立即中止，不会产生半成品提交或标签。
 */
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');

function log(step, msg) {
  console.log(`\n[release] ${step} ${msg}`);
}

function fail(msg) {
  console.error(`\n[release] 失败：${msg}`);
  process.exit(1);
}

function parseArgs(argv) {
  const opts = { bump: 'patch', version: null, message: null, skipTests: false };
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '--skip-tests') opts.skipTests = true;
    else if (arg.startsWith('--bump=')) opts.bump = arg.slice('--bump='.length);
    else if (arg === '--bump') opts.bump = argv[++i];
    else if (arg.startsWith('--version=')) opts.version = arg.slice('--version='.length);
    else if (arg === '--version') opts.version = argv[++i];
    else if (arg.startsWith('--message=')) opts.message = arg.slice('--message='.length);
    else if (arg === '--message' || arg === '-m') opts.message = argv[++i];
    else if (!arg.startsWith('-')) opts.message = arg;
    else fail(`未知参数：${arg}`);
  }
  if (!['patch', 'minor', 'major'].includes(opts.bump)) {
    fail(`--bump 只能是 patch / minor / major，当前：${opts.bump}`);
  }
  return opts;
}

function run(cmd, args, { cwd = ROOT, env = process.env } = {}) {
  const res = spawnSync(cmd, args, { cwd, env, stdio: 'inherit' });
  if (res.error) throw new Error(`${cmd} 无法执行：${res.error.message}`);
  if (res.status !== 0) throw new Error(`命令失败（退出码 ${res.status}）：${cmd} ${args.join(' ')}`);
}

function capture(cmd, args, { cwd = ROOT } = {}) {
  const res = spawnSync(cmd, args, { cwd, encoding: 'utf8' });
  if (res.error) throw new Error(`${cmd} 无法执行：${res.error.message}`);
  if (res.status !== 0) throw new Error(`命令失败（退出码 ${res.status}）：${cmd} ${args.join(' ')}\n${res.stderr ?? ''}`);
  return (res.stdout ?? '').trim();
}

function readEnvFile(file) {
  const out = {};
  if (!existsSync(file)) return out;
  for (const line of readFileSync(file, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/);
    if (m) out[m[1]] = m[2].replace(/^["']|["']$/g, '');
  }
  return out;
}

/** 后端测试环境：优先进程环境变量，其次 apps/api/.env，最后本地默认 zhikao 库（与 AGENTS.md 一致）。 */
function backendTestEnv() {
  const fileEnv = readEnvFile(join(ROOT, 'apps/api/.env'));
  const defaults = {
    DB_CONNECTION: 'pgsql',
    DB_HOST: '127.0.0.1',
    DB_PORT: '5432',
    DB_DATABASE: 'zhikao',
    DB_USERNAME: 'zhikao',
    DB_PASSWORD: 'zhikao',
  };
  const env = { ...process.env };
  for (const [key, fallback] of Object.entries(defaults)) {
    env[key] = process.env[key] || fileEnv[key] || fallback;
  }
  return env;
}

function parseSemver(raw) {
  const m = /^v?(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.-]+))?$/.exec(String(raw).trim());
  if (!m) return null;
  return { major: Number(m[1]), minor: Number(m[2]), patch: Number(m[3]), pre: m[4] ?? '' };
}

function compareSemver(a, b) {
  for (const key of ['major', 'minor', 'patch']) {
    if (a[key] !== b[key]) return a[key] - b[key];
  }
  if (a.pre === b.pre) return 0;
  if (!a.pre) return 1;
  if (!b.pre) return -1;
  return a.pre < b.pre ? -1 : 1;
}

function bumpVersion(base, type) {
  if (type === 'major') return { major: base.major + 1, minor: 0, patch: 0, pre: '' };
  if (type === 'minor') return { major: base.major, minor: base.minor + 1, patch: 0, pre: '' };
  return { major: base.major, minor: base.minor, patch: base.patch + 1, pre: '' };
}

function formatSemver(v) {
  return `${v.major}.${v.minor}.${v.patch}${v.pre ? `-${v.pre}` : ''}`;
}

function runChecks(opts) {
  if (opts.skipTests) {
    log('检查', '已跳过全部门禁检查（--skip-tests）');
    return;
  }
  const apiDir = join(ROOT, 'apps/api');

  log('检查 1/7', '后端 PHP 语法检查（php -l）');
  try {
    run('sh', ['-c', "find app database routes tests config -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null"], { cwd: apiDir });
  } catch (e) {
    fail(`后端 PHP 语法检查未通过，已中止发布：${e.message}`);
  }

  log('检查 2/7', '后端 Composer 配置校验（composer validate --strict）');
  try {
    run('composer', ['validate', '--no-check-publish', '--strict'], { cwd: apiDir });
  } catch (e) {
    fail(`Composer 配置校验未通过，已中止发布：${e.message}`);
  }

  log('检查 3/7', '后端 Laravel Pint 代码风格检查（pint --test）');
  try {
    run('php', ['vendor/bin/pint', '--test'], { cwd: apiDir });
  } catch (e) {
    fail(`Laravel Pint 代码风格检查未通过，已中止发布（可先执行 npm run format:api 自动修复）：${e.message}`);
  }

  log('检查 4/7', '后端全量测试（php artisan test，PostgreSQL 事务回滚）');
  try {
    run('php', ['-d', 'memory_limit=1024M', 'artisan', 'test'], { cwd: apiDir, env: backendTestEnv() });
  } catch (e) {
    fail(`后端测试未通过，已中止发布：${e.message}`);
  }

  log('检查 5/7', '前端 ESLint 与 Prettier 格式检查');
  try {
    run('npm', ['run', 'lint:web']);
    run('npm', ['run', 'format:check:web']);
  } catch (e) {
    fail(`前端 lint / 格式检查未通过，已中止发布（可先执行 npm run format:web 自动修复格式）：${e.message}`);
  }

  log('检查 6/7', '前端类型检查（tsc --noEmit）');
  try {
    run('npm', ['run', 'typecheck:web']);
  } catch (e) {
    fail(`前端类型检查未通过，已中止发布：${e.message}`);
  }

  log('检查 7/7', '前端生产构建（next build）');
  try {
    run('npm', ['run', 'build:web']);
  } catch (e) {
    fail(`前端构建未通过，已中止发布：${e.message}`);
  }
}

function resolveNextVersion(opts) {
  const pkgPath = join(ROOT, 'package.json');
  const pkg = JSON.parse(readFileSync(pkgPath, 'utf8'));
  const pkgVersion = parseSemver(pkg.version ?? '0.0.0');
  if (!pkgVersion) fail(`package.json 版本号不合法：${pkg.version}`);

  const tags = capture('git', ['tag', '--list', 'v*'])
    .split(/\r?\n/)
    .map((t) => t.trim())
    .filter(Boolean);
  const tagVersions = tags.map((t) => ({ tag: t, ver: parseSemver(t) })).filter((x) => x.ver);
  tagVersions.sort((a, b) => compareSemver(a.ver, b.ver));
  const latestTag = tagVersions.at(-1) ?? null;

  if (opts.version) {
    const ver = parseSemver(opts.version);
    if (!ver) fail(`--version 不合法：${opts.version}`);
    if (latestTag && compareSemver(ver, latestTag.ver) <= 0) {
      fail(`--version ${opts.version} 必须大于最新 tag ${latestTag.tag}`);
    }
    return { version: formatSemver(ver), pkgPath, pkg };
  }

  // 首次发布：使用 package.json 当前版本（如 v1.0.0）；之后按最新 tag 递增
  if (!latestTag) return { version: formatSemver(pkgVersion), pkgPath, pkg };

  const base = compareSemver(latestTag.ver, pkgVersion) > 0 ? latestTag.ver : pkgVersion;
  return { version: formatSemver(bumpVersion(base, opts.bump)), pkgPath, pkg };
}

function sleepSeconds(sec) {
  spawnSync('sleep', [String(sec)], { cwd: ROOT });
}

function findOrCreatePr(featureBranch, tag, message) {
  const existing = spawnSync('gh', ['pr', 'view', featureBranch, '--json', 'number,url,state'], { cwd: ROOT, encoding: 'utf8' });
  if (existing.status === 0 && (existing.stdout || '').trim().startsWith('{')) {
    const pr = JSON.parse(existing.stdout);
    if (pr.state === 'OPEN') return { number: pr.number, url: pr.url };
    fail(`分支 ${featureBranch} 已存在状态为 ${pr.state} 的 PR（${pr.url}），请先处理后再发布`);
  }

  const body = [
    `自动发布 ${tag}：${message}`,
    '',
    '- 本地门禁已通过：语法检查 / Composer 校验 / Pint / 后端全量测试 / ESLint / Prettier / 类型检查 / 生产构建',
    '- 等待 GitHub Actions 检查全部通过后由脚本自动合并到 main，并打 tag 推送',
  ].join('\n');

  const created = spawnSync('gh', ['pr', 'create', '--base', 'main', '--head', featureBranch, '--title', message, '--body', body], {
    cwd: ROOT,
    encoding: 'utf8',
  });
  if (created.status !== 0) {
    throw new Error(`创建 PR 失败：${(created.stderr || created.stdout || '').trim()}`);
  }
  const url = (created.stdout || '').trim().split(/\s+/).find((s) => s.startsWith('http')) || '';
  const num = Number((url.match(/\/pull\/(\d+)/) || [])[1]);
  if (!num) throw new Error(`无法解析 PR 编号：${url}`);
  return { number: num, url };
}

function waitForPrChecks(pr) {
  const failed = new Set(['fail']);
  const passed = new Set(['pass', 'skipping']);
  let announced = false;

  for (let i = 0; i < 80; i++) {
    const res = spawnSync('gh', ['pr', 'checks', String(pr.number), '--json', 'name,bucket'], { cwd: ROOT, encoding: 'utf8' });
    const out = (res.stdout || '').trim();
    if (out.startsWith('[')) {
      let checks = [];
      try {
        checks = JSON.parse(out);
      } catch {
        checks = [];
      }
      const bad = checks.filter((c) => failed.has(c.bucket));
      if (bad.length > 0) {
        throw new Error(`PR #${pr.number} 检查未通过：${bad.map((c) => c.name).join('、')}（${pr.url}）`);
      }
      if (checks.length > 0 && checks.every((c) => passed.has(c.bucket))) {
        log('发布 4/6', `PR #${pr.number} 检查全部通过（${checks.map((c) => c.name).join('、')}）`);
        return;
      }
    }
    if (!announced) {
      announced = true;
      log('发布 4/6', `等待 PR #${pr.number} 的 GitHub Actions 检查通过（${pr.url}）`);
    }
    sleepSeconds(15);
  }

  throw new Error(`等待 PR #${pr.number} 检查超时（${pr.url}）`);
}

function main() {
  const opts = parseArgs(process.argv.slice(2));

  try {
    runChecks(opts);

    if (spawnSync('gh', ['--version'], { cwd: ROOT }).status !== 0) {
      fail('未找到 gh CLI，请先安装并执行 gh auth login（发布需要 gh pr create / gh pr merge）');
    }

    log('发布 1/6', '计算版本号并更新 package.json');
    const { version, pkgPath, pkg } = resolveNextVersion(opts);
    const tag = `v${version}`;
    const featureBranch = `feature-${tag}`;
    if (capture('git', ['tag', '--list', tag])) fail(`tag ${tag} 已存在`);
    pkg.version = version;
    writeFileSync(pkgPath, `${JSON.stringify(pkg, null, 2)}\n`);

    const currentBranch = capture('git', ['rev-parse', '--abbrev-ref', 'HEAD']);
    if (!currentBranch || currentBranch === 'HEAD') fail('当前处于 detached HEAD，无法发布');

    // 禁止直接提交 main：改动先提交到 feature-vX.Y.Z 分支，再通过 PR 合并回 main
    if (currentBranch === 'main') {
      const existsLocal = spawnSync('git', ['show-ref', '--verify', '--quiet', `refs/heads/${featureBranch}`], { cwd: ROOT }).status === 0;
      if (existsLocal) fail(`本地已存在分支 ${featureBranch}，请先删除或切换到该分支后再发布`);
      log('发布 2/6', `从 main 新建功能分支 ${featureBranch}`);
      run('git', ['checkout', '-b', featureBranch]);
    } else if (currentBranch !== featureBranch) {
      fail(`当前分支为 ${currentBranch}，请先切回 main 再发布（脚本会自动新建 ${featureBranch}）`);
    }

    const hasStaged = (() => {
      run('git', ['add', '-A']);
      const res = spawnSync('git', ['diff', '--cached', '--quiet'], { cwd: ROOT });
      return res.status !== 0;
    })();
    if (!hasStaged) fail('没有可提交的改动');

    const message = opts.message || `chore(release): ${tag}`;
    log('发布 3/6', `在 ${featureBranch} 提交并推送到 origin（${message}）`);
    run('git', ['commit', '-m', message]);
    run('git', ['push', '-u', 'origin', featureBranch]);

    log('发布 4/6', `创建合并到 main 的 PR（${featureBranch}）`);
    const pr = findOrCreatePr(featureBranch, tag, message);
    waitForPrChecks(pr);

    log('发布 5/6', `合并 PR #${pr.number} 到 main（gh pr merge）`);
    run('git', ['checkout', 'main']);
    const merged = spawnSync('gh', ['pr', 'merge', String(pr.number), '--merge', '--delete-branch'], { cwd: ROOT, stdio: 'inherit' });
    if (merged.status !== 0) throw new Error(`合并 PR #${pr.number} 失败`);

    log('发布 6/6', `拉取 main，打 tag ${tag} 并推送`);
    run('git', ['pull', '--ff-only', 'origin', 'main']);
    run('git', ['tag', '-a', tag, '-m', `Release ${tag}`]);
    run('git', ['push', 'origin', `refs/tags/${tag}`]);

    const hash = capture('git', ['rev-parse', '--short', 'HEAD']);
    const remote = capture('git', ['remote', 'get-url', 'origin']);
    console.log(`\n[release] 发布完成：${tag} @ ${hash} → ${remote}（PR #${pr.number} 已合并，功能分支 ${featureBranch}）`);
  } catch (e) {
    fail(e.message);
  }
}

main();
