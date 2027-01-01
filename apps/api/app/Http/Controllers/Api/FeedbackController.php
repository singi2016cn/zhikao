<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use App\Support\OwnerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 前台「建议 / Bug 反馈」：保存到本地数据库（含现场上下文与截图），由管理后台统一处理。
 */
class FeedbackController extends Controller
{
    public function store(Request $request, OwnerContext $owner): JsonResponse
    {
        // context 以 JSON 字符串通过 multipart 传递，这里先解码再校验
        if (is_string($request->input('context'))) {
            $decoded = json_decode($request->input('context'), true);
            $request->merge(['context' => is_array($decoded) ? $decoded : null]);
        }

        $data = $request->validate([
            'type' => 'required|string|in:suggestion,bug',
            'description' => 'required|string|min:4|max:3000',
            'contact' => 'nullable|string|max:120',
            'context' => 'nullable|array',
            'images' => 'nullable|array|max:5',
            'images.*' => 'file|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'type.required' => '请选择反馈类型。',
            'type.in' => '反馈类型只能是建议或 Bug。',
            'description.required' => '请填写反馈描述。',
            'description.min' => '描述至少写 4 个字，方便我们定位问题。',
            'description.max' => '描述不能超过 3000 字。',
            'contact.max' => '联系方式不能超过 120 个字符。',
            'images.max' => '最多上传 5 张截图。',
            'images.*.image' => '上传的文件必须是图片。',
            'images.*.mimes' => '截图仅支持 JPG / PNG / WebP 格式。',
            'images.*.max' => '单张截图不能超过 2MB，请压缩后再试。',
        ]);

        $context = $this->sanitizeContext($data['context'] ?? []);
        $context['server_time'] = now()->toIso8601String();

        $paths = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                if ($file && $file->isValid()) {
                    $paths[] = $file->store('feedbacks/' . now()->format('Ym'), 'public');
                }
            }
        }

        $feedback = Feedback::create([
            'type' => $data['type'],
            'status' => 'open',
            'description' => trim($data['description']),
            'contact' => isset($data['contact']) && trim((string) $data['contact']) !== '' ? trim((string) $data['contact']) : null,
            'context' => $context,
            'images' => $paths,
            'user_id' => $owner->userId,
            'guest_id' => $owner->userId !== null ? null : $owner->guestId,
        ]);

        return response()->json([
            'ok' => true,
            'id' => $feedback->id,
            'message' => '反馈已提交，感谢你的反馈！我们会尽快查看处理。',
        ], 201);
    }

    private function sanitizeContext(array $context): array
    {
        $allowedStrings = [
            'url' => 500,
            'path' => 500,
            'title' => 200,
            'referrer' => 500,
            'exam_name' => 200,
            'theme' => 20,
            'user_agent' => 500,
            'language' => 50,
            'platform' => 120,
            'screen' => 40,
            'viewport' => 40,
            'timezone' => 80,
            'client_time' => 60,
        ];

        $clean = [];
        foreach ($allowedStrings as $key => $max) {
            if (isset($context[$key]) && is_scalar($context[$key])) {
                $clean[$key] = mb_substr(trim((string) $context[$key]), 0, $max);
            }
        }

        if (isset($context['exam_id']) && is_numeric($context['exam_id'])) {
            $clean['exam_id'] = (int) $context['exam_id'];
        }
        if (isset($context['online']) && is_bool($context['online'])) {
            $clean['online'] = $context['online'];
        }
        if (isset($context['recent_errors']) && is_array($context['recent_errors'])) {
            $clean['recent_errors'] = array_values(array_map(
                fn ($item) => mb_substr(is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE), 0, 600),
                array_slice($context['recent_errors'], 0, 8),
            ));
        }

        return $clean;
    }
}
