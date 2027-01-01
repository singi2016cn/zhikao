<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ExamSubscriptionMail;
use App\Models\Exam;
use App\Models\ExamSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 考试报名提醒 / 最新信息邮箱订阅（前台公开，无需登录）。
 */
class SubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email|max:191',
            'directory_item_id' => 'required|integer|exists:directory_items,id',
            'exam_id' => 'nullable|integer|exists:exams,id',
            'source' => 'nullable|string|max:40',
        ], [
            'email.required' => '请填写邮箱地址。',
            'email.email' => '邮箱格式不正确，请检查后重试。',
            'email.max' => '邮箱地址过长。',
            'directory_item_id.required' => '缺少考试分类。',
            'directory_item_id.exists' => '考试分类不存在。',
            'exam_id.exists' => '所选考试不存在。',
        ]);

        $email = strtolower(trim($data['email']));
        $directoryItemId = (int) $data['directory_item_id'];
        $examId = isset($data['exam_id']) ? (int) $data['exam_id'] : null;

        if ($examId !== null) {
            $exam = Exam::find($examId);
            if (! $exam || (int) $exam->directory_item_id !== $directoryItemId) {
                throw ValidationException::withMessages(['exam_id' => '所选考试不属于该考试分类。']);
            }
        }

        $query = ExamSubscription::query()
            ->where('directory_item_id', $directoryItemId)
            ->where('email', $email);
        $examId === null ? $query->whereNull('exam_id') : $query->where('exam_id', $examId);
        $subscription = $query->first();

        $already = $subscription !== null;
        $reactivated = false;
        if ($subscription) {
            if ($subscription->status !== 'active') {
                $subscription->update(['status' => 'active']);
                $reactivated = true;
            }
        } else {
            $subscription = ExamSubscription::create([
                'directory_item_id' => $directoryItemId,
                'exam_id' => $examId,
                'email' => $email,
                'status' => 'active',
                'source' => $data['source'] ?? 'landing',
            ]);
        }

        $mailSent = false;
        if (! $already || $reactivated) {
            $mailSent = $this->sendMail($subscription, 'welcome');
        }

        return response()->json([
            'ok' => true,
            'already' => $already,
            'mail_sent' => $mailSent,
            'message' => $already
                ? '该邮箱已订阅，我们会继续为你推送报名提醒与考试最新信息。'
                : '订阅成功！报名开始前与考试最新信息发布时，我们会通过邮箱通知你。',
            'subscription' => [
                'id' => $subscription->id,
                'email' => $subscription->email,
                'directory_item_id' => $subscription->directory_item_id,
                'exam_id' => $subscription->exam_id,
                'status' => $subscription->status,
                'created_at' => $subscription->created_at?->toIso8601String(),
            ],
        ], $already ? 200 : 201);
    }

    /**
     * 退订页查询订阅信息（不修改状态）。
     */
    public function unsubscribeInfo(Request $request): JsonResponse
    {
        $subscription = $this->findByToken($request);
        if (! $subscription) {
            return response()->json(['ok' => false, 'message' => '退订链接无效或已失效。'], 404);
        }

        return response()->json([
            'ok' => true,
            'subscription' => $this->subscriptionSummary($subscription),
        ]);
    }

    /**
     * 确认退订：状态改为 unsubscribed，后续不再发送提醒。
     */
    public function unsubscribe(Request $request): JsonResponse
    {
        $subscription = $this->findByToken($request);
        if (! $subscription) {
            return response()->json(['ok' => false, 'message' => '退订链接无效或已失效。'], 404);
        }

        if ($subscription->status !== 'unsubscribed') {
            $subscription->update(['status' => 'unsubscribed']);
        }

        return response()->json([
            'ok' => true,
            'message' => '已退订，之后不再接收该考试的报名与考试提醒。',
            'subscription' => $this->subscriptionSummary($subscription->fresh()),
        ]);
    }

    private function findByToken(Request $request): ?ExamSubscription
    {
        $token = trim((string) $request->input('token', ''));
        if ($token === '' || strlen($token) > 64) {
            return null;
        }

        return ExamSubscription::query()
            ->with(['directoryItem', 'exam'])
            ->where('unsubscribe_token', $token)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionSummary(ExamSubscription $subscription): array
    {
        return [
            'email' => $subscription->email,
            'status' => $subscription->status,
            'exam_name' => $subscription->exam?->name ?? $subscription->directoryItem?->name ?? '考试',
            'directory_name' => $subscription->directoryItem?->name ?? '',
        ];
    }

    private function sendMail(ExamSubscription $subscription, string $kind, ?string $examStart = null): bool
    {
        try {
            Mail::to($subscription->email)->send(new ExamSubscriptionMail($subscription->loadMissing(['directoryItem', 'exam']), $kind, $examStart));

            return true;
        } catch (Throwable $e) {
            Log::warning('订阅邮件发送失败', [
                'subscription_id' => $subscription->id,
                'kind' => $kind,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
