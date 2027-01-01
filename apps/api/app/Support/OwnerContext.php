<?php

namespace App\Support;

use App\Models\User;

/**
 * 当前请求的学习数据归属者：
 *  - 携带有效 Bearer Token 的登录用户 → userId
 *  - 否则携带 X-Guest-Id 的匿名访客 → guestId
 *  - 两者都没有 → 公共/遗留数据桶（user_id IS NULL AND guest_id IS NULL）
 *
 * 由 ResolveOwner 中间件在每个 API 请求开始时写入，同一次请求内全局可读。
 */
class OwnerContext
{
    public ?int $userId = null;

    public ?string $guestId = null;

    public function set(?int $userId, ?string $guestId): void
    {
        $this->userId = $userId;
        $this->guestId = $userId !== null ? null : $guestId;
    }

    public function actingAs(User $user): void
    {
        $this->set($user->id, null);
    }

    public function actingAsGuest(?string $guestId): void
    {
        $this->set(null, $guestId);
    }

    public function reset(): void
    {
        $this->set(null, null);
    }

    public function isUser(): bool
    {
        return $this->userId !== null;
    }

    /**
     * 新数据行应写入的归属字段。
     *
     * @return array{user_id: ?int, guest_id: ?string}
     */
    public function attributes(): array
    {
        return ['user_id' => $this->userId, 'guest_id' => $this->userId !== null ? null : $this->guestId];
    }
}
