<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Paper;
use App\Models\User;
use App\Services\Learning\GuestMergeService;
use App\Support\OwnerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * 前台账号：邮箱 + 密码注册 / 登录，Bearer Token（Sanctum）鉴权。
 * 未登录也可直接使用（匿名访客身份由前端 localStorage 的 guest_id 表示）。
 */
class AuthController extends Controller
{
    public function __construct(private GuestMergeService $merger) {}

    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => 'nullable|string|max:40',
            'email' => 'required|email|max:120|unique:users,email',
            'password' => 'required|string|min:6|max:72|confirmed',
            'guest_id' => 'nullable|string|max:64',
        ], [
            'email.unique' => '这个邮箱已经注册过了，直接登录即可。',
            'email.required' => '请填写邮箱。',
            'password.confirmed' => '两次输入的密码不一致。',
            'password.min' => '密码至少 6 位。',
        ]);

        $name = trim((string) ($data['name'] ?? '')) ?: Str::before($data['email'], '@');

        $user = User::create([
            'name' => $name,
            'email' => $data['email'],
            'password' => $data['password'],
            'is_admin' => false,
        ]);

        $merged = $this->merger->merge($user->id, $data['guest_id'] ?? null);

        return response()->json([
            'token' => $user->createToken('web')->plainTextToken,
            'user' => $this->present($user),
            'merged' => $merged,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'guest_id' => 'nullable|string|max:64',
        ], [
            'email.required' => '请填写邮箱。',
            'password.required' => '请填写密码。',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => '邮箱或密码不正确。']);
        }

        $merged = $this->merger->merge($user->id, $data['guest_id'] ?? null);

        return response()->json([
            'token' => $user->createToken('web')->plainTextToken,
            'user' => $this->present($user),
            'merged' => $merged,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $bearer = $request->attributes->get('owner_token');
        if ($user && $bearer) {
            $token = PersonalAccessToken::findToken($bearer);
            if ($token && (int) $token->tokenable_id === $user->id && $token->tokenable_type === User::class) {
                $token->delete();
            }
        }

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['user' => $user instanceof User ? $this->present($user) : null]);
    }

    /**
     * 当前浏览器匿名访客留下的学习记录概况（登录 / 注册页提示「将自动合并」用）。
     */
    public function guestSummary(Request $request): JsonResponse
    {
        $guestId = app(OwnerContext::class)->guestId;
        $empty = ['attempts' => 0, 'papers' => 0, 'mistakes' => 0, 'kps' => 0, 'last_attempt_at' => null];
        if ($guestId === null) {
            return response()->json($empty);
        }

        $attempts = Attempt::whereNull('user_id')->where('guest_id', $guestId)->where('status', 'submitted');

        return response()->json([
            'attempts' => (clone $attempts)->count(),
            'papers' => Paper::whereNull('user_id')->where('guest_id', $guestId)->count(),
            'mistakes' => Mistake::whereNull('user_id')->where('guest_id', $guestId)->where('status', 'open')->count(),
            'kps' => KpState::whereNull('user_id')->where('guest_id', $guestId)->count(),
            'last_attempt_at' => (clone $attempts)->max('submitted_at'),
        ]);
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => (bool) $user->is_admin,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
