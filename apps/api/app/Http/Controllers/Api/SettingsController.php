<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Exam;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Setting;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Support\Owner;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function aiShow()
    {
        $cfg = AiClient::config();
        $source = 'none';
        if ($cfg['from_settings']) {
            $source = 'settings';
        } elseif (trim((string) env('AI_API_KEY', '')) !== '') {
            $source = 'env';
        }

        return [
            'configured' => AiClient::isConfigured($cfg),
            'provider' => $cfg['provider'],
            'base_url' => $cfg['base_url'],
            'model' => $cfg['model'],
            'temperature' => $cfg['temperature'],
            'api_key_masked' => AiClient::maskedKey($cfg),
            'source' => $source,
            'presets' => AiClient::PRESETS,
        ];
    }

    public function aiUpdate(Request $request)
    {
        $data = $request->validate([
            'provider' => 'nullable|string|max:40',
            'base_url' => 'required|url|max:300',
            'model' => 'required|string|max:120',
            'temperature' => 'nullable|numeric|min:0|max:1.5',
            'api_key' => 'nullable|string|max:400',
        ]);

        $existing = Setting::getValue('ai', []);
        $key = trim((string) ($data['api_key'] ?? ''));
        if ($key === '') {
            $key = (string) ($existing['api_key'] ?? env('AI_API_KEY', ''));
        }
        if ($key === '') {
            return response()->json(['message' => '请填写 API Key。'], 422);
        }

        Setting::setValue('ai', [
            'provider' => $data['provider'] ?? 'custom',
            'base_url' => rtrim($data['base_url'], '/'),
            'api_key' => $key,
            'model' => $data['model'],
            'temperature' => (float) ($data['temperature'] ?? 0.6),
        ]);

        return $this->aiShow();
    }

    public function aiTest(Request $request)
    {
        $data = $request->validate([
            'provider' => 'nullable|string|max:40',
            'base_url' => 'nullable|url|max:300',
            'model' => 'nullable|string|max:120',
            'temperature' => 'nullable|numeric|min:0|max:1.5',
            'api_key' => 'nullable|string|max:400',
        ]);

        try {
            return AiClient::test($data);
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 422);
        }
    }

    /**
     * 导出全部数据（备份用，不含 API Key）。分块流式输出，避免整库题目一次性装入内存。
     */
    public function export()
    {
        $ai = Setting::getValue('ai', []);
        if (is_array($ai)) {
            unset($ai['api_key']);
        }

        $filename = 'zhikao-backup-'.now()->format('Ymd-His').'.json';
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        return response()->streamDownload(function () use ($ai, $flags) {
            $out = fopen('php://output', 'w');

            fwrite($out, '{"app":"zhikao","version":1,"exported_at":'.json_encode(now()->toIso8601String()).',');

            fwrite($out, '"exams":[');
            $first = true;
            Exam::with(['chapters.kps'])->chunkById(10, function ($exams) use ($out, &$first, $flags) {
                foreach ($exams as $exam) {
                    $arr = $exam->toArray();
                    $arr['chapters'] = $exam->chapters->map(function ($ch) {
                        $c = $ch->toArray();
                        $c['kps'] = $ch->kps->toArray();

                        return $c;
                    })->all();
                    unset($arr['knowledge_points']);

                    fwrite($out, ($first ? '' : ',').json_encode($arr, $flags));
                    $first = false;
                }
            });

            fwrite($out, '],"questions":[');
            $first = true;
            Question::with('knowledgePoints:id')->chunkById(200, function ($questions) use ($out, &$first, $flags) {
                foreach ($questions as $q) {
                    $a = $q->toArray();
                    $a['kp_ids'] = $q->knowledgePoints->pluck('id')->all();
                    unset($a['knowledge_points']);

                    fwrite($out, ($first ? '' : ',').json_encode($a, $flags));
                    $first = false;
                }
            });

            $sections = [
                'papers' => Owner::scope(Paper::query())->orderBy('id'),
                'attempts' => Owner::scope(Attempt::query())->orderBy('id'),
                'mistakes' => Owner::scope(Mistake::query())->orderBy('id'),
                'kp_states' => Owner::scope(KpState::query())->orderBy('id'),
            ];

            foreach ($sections as $name => $query) {
                fwrite($out, '],"'.$name.'":[');
                $first = true;
                foreach ($query->cursor() as $row) {
                    fwrite($out, ($first ? '' : ',').json_encode($row->toArray(), $flags));
                    $first = false;
                }
            }

            fwrite($out, '],"settings":'.json_encode(['ai' => $ai ?: null], $flags).'}');
            fclose($out);
        }, $filename, ['Content-Type' => 'application/json']);
    }
}
