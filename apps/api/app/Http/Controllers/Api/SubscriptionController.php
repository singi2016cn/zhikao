<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        if ($subscription) {
            if ($subscription->status !== 'active') {
                $subscription->update(['status' => 'active']);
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

        return response()->json([
            'ok' => true,
            'already' => $already,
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
}
