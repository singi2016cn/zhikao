<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>重置知考账号密码</title>
</head>
<body style="margin:0;padding:24px;background:#f6f3ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','PingFang SC','Microsoft YaHei',sans-serif;color:#2b2620;">
  <div style="max-width:600px;margin:0 auto;background:#fffdf9;border:1px solid #e7dfd2;border-radius:12px;overflow:hidden;">
    <div style="padding:20px 24px;background:#a63a2b;color:#fffdf9;">
      <div style="font-size:18px;font-weight:600;letter-spacing:1px;">知考 · 找回密码</div>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 12px;font-size:15px;line-height:1.8;">{{ $name }}，你好：</p>
      <p style="margin:0 0 16px;font-size:15px;line-height:1.8;">我们收到了重置知考账号（{{ $email }}）密码的请求。点击下方按钮设置新密码，链接 {{ $expireMinutes }} 分钟内有效：</p>
      <p style="margin:0 0 20px;">
        <a href="{{ $resetUrl }}" style="display:inline-block;padding:11px 22px;background:#a63a2b;color:#fffdf9;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600;">重置密码</a>
      </p>
      <p style="margin:0 0 12px;font-size:12px;line-height:1.8;color:#8c8172;">如果按钮无法点击，请复制以下链接到浏览器打开：<br><a href="{{ $resetUrl }}" style="color:#a63a2b;word-break:break-all;">{{ $resetUrl }}</a></p>
      <hr style="border:none;border-top:1px solid #eee5d8;margin:20px 0;">
      <p style="margin:0;font-size:12px;line-height:1.8;color:#8c8172;">如果这不是你本人的操作，请忽略这封邮件，你的密码不会被修改。</p>
    </div>
  </div>
</body>
</html>
