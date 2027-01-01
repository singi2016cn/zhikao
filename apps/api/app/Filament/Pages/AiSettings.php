<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Support\AiUsage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class AiSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = '系统';

    protected static ?string $navigationLabel = 'AI 模型配置';

    protected static ?string $title = 'AI 模型配置';

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $cfg = AiClient::config();

        $this->form->fill([
            'provider' => $cfg['provider'],
            'base_url' => $cfg['base_url'],
            'model' => $cfg['model'],
            'api_key' => '',
            'temperature' => $cfg['temperature'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('AI 模型服务')
                    ->description('用于考纲生成、智能组卷、作答诊断与 AI 辅助出题。配置保存在数据库 settings 表，优先级高于 .env；API Key 留空表示沿用已保存的值。')
                    ->schema([
                        Select::make('provider')
                            ->label('服务商预设')
                            ->options(collect(AiClient::PRESETS)->pluck('name', 'id')->all())
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                $preset = collect(AiClient::PRESETS)->firstWhere('id', $state);
                                if ($preset && filled($preset['base_url'])) {
                                    $set('base_url', $preset['base_url']);
                                    $set('model', $preset['model']);
                                }
                            }),
                        TextInput::make('model')
                            ->label('模型名称')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('如 deepseek-chat'),
                        TextInput::make('base_url')
                            ->label('Base URL')
                            ->required()
                            ->url()
                            ->maxLength(300)
                            ->placeholder('https://api.deepseek.com/v1')
                            ->helperText('OpenAI Chat Completions 兼容地址，系统会自动拼接 /chat/completions。'),
                        TextInput::make('api_key')
                            ->label('API Key')
                            ->password()
                            ->revealable()
                            ->maxLength(400)
                            ->placeholder(fn (): string => $this->maskedKey() !== ''
                                ? '已保存：'.$this->maskedKey().'（留空保持不变）'
                                : '尚未配置 API Key')
                            ->helperText('仅保存在本地数据库，不会回传到浏览器；页面只显示掩码。'),
                        TextInput::make('temperature')
                            ->label('温度（0 更严谨，1.5 更发散）')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1.5)
                            ->step(0.1)
                            ->required()
                            ->default(0.6)
                            ->helperText('组卷与解析建议 0.4 ~ 0.7，出题可略高。'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
                Section::make('当前状态与说明')
                    ->schema([
                        Text::make(fn (): string => $this->statusLine()),
                        Text::make(fn (): string => $this->usageLine())
                            ->color('gray'),
                        Text::make('「测试连接」会携带当前表单（或已保存）的配置向模型发送一次 ping，不会保存配置；确认无误后再点「保存配置」。')
                            ->color('gray'),
                        Text::make('AI 未配置时，前台仍可使用题库组卷；考纲生成、试卷 AI 生成与诊断可改用「提示词模式」（复制提示词到任意大模型，再粘贴返回的 JSON）。')
                            ->color('gray'),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public function getFormContentComponent(): Form
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())
                    ->key('form-actions'),
            ]);
    }

    /**
     * @return array<int, Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('保存配置')
                ->submit('save'),
            Action::make('testConnection')
                ->label('测试连接')
                ->color('gray')
                ->action('testConnection'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $existing = Setting::getValue('ai', []);
        $key = trim((string) ($data['api_key'] ?? ''));
        if ($key === '') {
            $key = (string) ($existing['api_key'] ?? env('AI_API_KEY', ''));
        }
        if ($key === '') {
            $this->addError('data.api_key', '首次配置请填写 API Key。');

            return;
        }

        Setting::setValue('ai', [
            'provider' => $data['provider'] ?? 'custom',
            'base_url' => rtrim((string) $data['base_url'], '/'),
            'api_key' => $key,
            'model' => $data['model'],
            'temperature' => (float) ($data['temperature'] ?? 0.6),
        ]);

        $this->data['api_key'] = '';
        $this->data['base_url'] = rtrim((string) $data['base_url'], '/');

        Notification::make()
            ->title('AI 配置已保存')
            ->body('前台与后台的 AI 功能将立即使用新配置。')
            ->success()
            ->send();
    }

    public function testConnection(): void
    {
        $data = $this->form->getState();

        try {
            $result = AiClient::test([
                'provider' => $data['provider'] ?? null,
                'base_url' => $data['base_url'] ?? null,
                'model' => $data['model'] ?? null,
                'api_key' => filled(trim((string) ($data['api_key'] ?? ''))) ? trim((string) $data['api_key']) : null,
                'temperature' => $data['temperature'] ?? null,
            ]);

            Notification::make()
                ->title('连接成功')
                ->body("模型 {$result['model']} 响应正常，延迟 {$result['latency_ms']} ms：{$result['reply']}")
                ->success()
                ->send();
        } catch (AiException $e) {
            Notification::make()
                ->title('连接失败')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    private function maskedKey(): string
    {
        return AiClient::maskedKey();
    }

    private function statusLine(): string
    {
        $cfg = AiClient::config();
        $configured = AiClient::isConfigured($cfg);
        $source = $cfg['from_settings'] ? '数据库设置' : (trim((string) env('AI_API_KEY', '')) !== '' ? '.env 文件' : '未配置');

        return $configured
            ? "当前状态：已配置（来源：{$source}） · 模型 {$cfg['model']} · {$cfg['base_url']} · 温度 {$cfg['temperature']}"
            : "当前状态：未配置（来源：{$source}）";
    }

    private function usageLine(): string
    {
        $usage = AiUsage::summary();

        return "调用统计：今日 {$usage['today_calls']} 次（失败 {$usage['today_failures']} 次） · 近 {$usage['days']} 天累计 {$usage['calls']} 次（失败 {$usage['failures']} 次）";
    }
}
