<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>反馈处理结果</title>
</head>
<body style="margin:0;padding:24px;background:#f6f3ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','PingFang SC','Microsoft YaHei',sans-serif;color:#2b2620;">
  <div style="max-width:600px;margin:0 auto;background:#fffdf9;border:1px solid #e7dfd2;border-radius:12px;overflow:hidden;">
    <div style="padding:20px 24px;background:#a63a2b;color:#fffdf9;">
      <div style="font-size:18px;font-weight:600;letter-spacing:1px;">知考 · 反馈处理结果</div>
      <div style="margin-top:4px;font-size:13px;opacity:.9;">感谢你的反馈，问题已处理完成</div>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 14px;font-size:15px;line-height:1.8;">你好，你提交的{{ $type }}（#{{ $id }}）已处理完成：</p>

      <div style="margin:0 0 16px;padding:14px 16px;background:#f6f1e8;border-radius:8px;font-size:13px;line-height:1.9;">
        <div style="font-weight:600;margin-bottom:4px;">你的反馈</div>
        <div style="white-space:pre-wrap;color:#4a4238;">{{ $description }}</div>
      </div>

      @if ($adminNote !== '')
        <div style="margin:0 0 16px;padding:14px 16px;background:#eef4ee;border-radius:8px;font-size:14px;line-height:1.9;">
          <div style="font-weight:600;margin-bottom:4px;color:#2f5d3a;">处理说明</div>
          <div style="white-space:pre-wrap;">{{ $adminNote }}</div>
        </div>
      @endif

      <p style="margin:0 0 8px;font-size:14px;line-height:1.8;">
        欢迎继续使用 <a href="{{ $webUrl }}" style="color:#a63a2b;">知考</a> 备考，如还有问题可随时再次反馈。
      </p>

      <hr style="border:none;border-top:1px solid #eee5d8;margin:20px 0;">
      <p style="margin:0;font-size:12px;line-height:1.8;color:#8c8172;">本邮件由系统自动发送，请勿直接回复。</p>
    </div>
  </div>
</body>
</html>
