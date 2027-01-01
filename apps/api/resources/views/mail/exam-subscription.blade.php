<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>{{ $kind === 'reminder' ? '考试提醒' : '订阅成功' }}</title>
</head>
<body style="margin:0;padding:24px;background:#f6f3ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','PingFang SC','Microsoft YaHei',sans-serif;color:#2b2620;">
  <div style="max-width:600px;margin:0 auto;background:#fffdf9;border:1px solid #e7dfd2;border-radius:12px;overflow:hidden;">
    <div style="padding:20px 24px;background:#a63a2b;color:#fffdf9;">
      <div style="font-size:18px;font-weight:600;letter-spacing:1px;">知考 · 考试提醒</div>
      <div style="margin-top:4px;font-size:13px;opacity:.9;">{{ $kind === 'reminder' ? '你订阅的考试即将开始' : '你已成功订阅考试通知' }}</div>
    </div>

    <div style="padding:24px;">
      @if ($kind === 'reminder')
        <p style="margin:0 0 12px;font-size:15px;line-height:1.8;">你订阅的 <strong>{{ $examName }}</strong> 即将于 <strong>{{ $examStart }}</strong> 开考，请提前做好准备：</p>
      @else
        <p style="margin:0 0 12px;font-size:15px;line-height:1.8;">你已成功订阅 <strong>{{ $examName }}</strong> 的报名提醒与考试最新信息，后续有重要节点我们会通过邮箱通知你。</p>
      @endif

      @if (! empty($schedule['title']))
        <div style="margin:16px 0;padding:14px 16px;background:#f6f1e8;border-radius:8px;font-size:14px;line-height:1.9;">
          <div style="font-weight:600;margin-bottom:4px;">{{ $schedule['title'] }}</div>
          @if (! empty($schedule['registration']))
            <div><span style="color:#7a6f61;">报名时间：</span>{{ $schedule['registration'] }}</div>
          @endif
          @if (! empty($schedule['exam_date']))
            <div><span style="color:#7a6f61;">考试时间：</span>{{ $schedule['exam_date'] }}</div>
          @endif
          @if (! empty($schedule['note']))
            <div><span style="color:#7a6f61;">备注：</span>{{ $schedule['note'] }}</div>
          @endif
          @if (! empty($schedule['source']))
            <div style="color:#9a8f80;font-size:12px;margin-top:6px;">信息来源：{{ $schedule['source'] }}</div>
          @endif
        </div>
      @endif

      <p style="margin:0 0 8px;font-size:14px;line-height:1.8;">
        你可以回到 <a href="{{ config('app.web_url') }}/?directory=1" style="color:#a63a2b;">知考首页</a> 查看考试介绍、大纲与免费题库，提前开始备考。
      </p>

      <hr style="border:none;border-top:1px solid #eee5d8;margin:20px 0;">

      <p style="margin:0;font-size:12px;line-height:1.8;color:#8c8172;">
        这封邮件发送给 {{ $email }}，因为你订阅了「{{ $directoryName }}」相关通知。
        <br>不想再收到？<a href="{{ $unsubscribeUrl }}" style="color:#a63a2b;">点此退订</a>
      </p>
    </div>
  </div>
</body>
</html>
