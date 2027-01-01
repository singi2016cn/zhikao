<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Paper;
use App\Services\Ai\AiAnalysisService;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\Ai\PromptBuilder;
use App\Services\Learning\AttemptService;
use App\Services\Learning\GradingService;
use App\Support\Owner;
use App\Support\Presenter;
use Illuminate\Http\Request;

class AttemptController extends Controller
{
    public function __construct(
        private AttemptService $attempts,
        private GradingService $grading,
        private AiAnalysisService $aiAnalysis,
    ) {}

    public function start(Paper $paper)
    {
        $attempt = $this->attempts->start($paper);

        return ['status' => 'in_progress', 'runner' => Presenter::attemptRunner($attempt)];
    }

    public function show(Attempt $attempt)
    {
        Owner::ensure($attempt);

        if ($attempt->status === 'submitted') {
            return ['status' => 'submitted', 'report' => Presenter::attemptReport($attempt)];
        }

        return ['status' => 'in_progress', 'runner' => Presenter::attemptRunner($attempt)];
    }

    public function progress(Request $request, Attempt $attempt)
    {
        Owner::ensure($attempt);
        $this->attempts->saveProgress($attempt, $request->input('progress', []));

        return ['ok' => true];
    }

    public function submit(Request $request, Attempt $attempt)
    {
        Owner::ensure($attempt);
        $data = $request->validate([
            'answers' => 'nullable|array',
            'selfGrades' => 'nullable|array',
        ]);

        $attempt = $this->grading->submit($attempt, [
            'answers' => $data['answers'] ?? [],
            'selfGrades' => $data['selfGrades'] ?? [],
        ]);

        return ['status' => 'submitted', 'report' => Presenter::attemptReport($attempt)];
    }

    public function aiAnalysis(Request $request, Attempt $attempt)
    {
        Owner::ensure($attempt);
        $data = $request->validate([
            'mode' => 'required|in:direct,prompt,import',
            'text' => 'nullable|string',
        ]);

        if ($data['mode'] === 'prompt') {
            return ['prompt' => $this->aiAnalysis->prompt($attempt), 'system' => PromptBuilder::SYSTEM];
        }
        if ($data['mode'] === 'import') {
            return ['ai_analysis' => $this->aiAnalysis->import($attempt, (string) ($data['text'] ?? ''))];
        }
        if (! AiClient::isConfigured()) {
            throw new AiException('ai_not_configured', '尚未配置 AI 模型服务，请先到「设置 → AI 模型」填写，或使用「复制提示词」模式。');
        }

        return ['ai_analysis' => $this->aiAnalysis->generate($attempt)];
    }
}
