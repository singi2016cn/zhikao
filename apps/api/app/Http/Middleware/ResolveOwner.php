<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\OwnerContext;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * 解析当前 API 请求的归属者：
 *  1. Authorization: Bearer <token> → 登录用户（Sanctum personal access token）
 *  2. 否则 X-Guest-Id: <uuid> → 匿名访客（浏览器本地生成并保存的身份标识）
 *  3. 都没有 → 匿名公共桶
 */
class ResolveOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $ctx = app(OwnerContext::class);
        $user = null;

        $bearer = $request->bearerToken();
        if ($bearer) {
            $token = PersonalAccessToken::findToken($bearer);
            if ($token && $token->tokenable instanceof User) {
                $user = $token->tokenable;
                // 轻量节流：每分钟最多写一次 last_used_at，避免每个请求都触发更新
                if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
                    $token->forceFill(['last_used_at' => now()])->saveQuietly();
                }
            }
        }

        $guestId = trim((string) $request->header('X-Guest-Id', ''));
        if (! preg_match('/^[A-Za-z0-9\-_]{8,64}$/', $guestId)) {
            $guestId = '';
        }

        $ctx->set($user?->id, $guestId !== '' ? $guestId : null);
        $request->attributes->set('owner_token', $bearer ?: null);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
