<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 管理类 API 鉴权：必须是携带有效 Bearer Token 的管理员账号（users.is_admin = true）。
 * 用于 AI 配置写入、AI 大纲生成、全量数据导出等不应暴露给前台的接口。
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => '请先登录管理员账号。'], 401);
        }

        if (! $user->is_admin) {
            return response()->json(['message' => '仅管理员可访问该接口。'], 403);
        }

        return $next($request);
    }
}
