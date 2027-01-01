import type { NextConfig } from 'next'

const API_ORIGIN = process.env.API_ORIGIN || 'http://127.0.0.1:8000'

const nextConfig: NextConfig = {
  // 前端统一请求同源 /api/*，由 Next 反向代理到 Laravel，避免浏览器跨域
  async rewrites() {
    return [{ source: '/api/:path*', destination: `${API_ORIGIN}/api/:path*` }]
  },
}

export default nextConfig
