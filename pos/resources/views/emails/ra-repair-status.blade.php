<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Repair Status Update</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;color:#16324f;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#f1f5f9;padding:28px 12px;"><tr><td align="center">
<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:580px;background:white;border:1px solid #dce6f1;border-radius:12px;overflow:hidden;">
<tr><td style="background:#0b2d4f;padding:22px 30px;color:#ffffff;"><div style="font-size:15px;font-weight:700;letter-spacing:.2px;">{{ $shopName }}</div><div style="font-size:12px;color:#bbd2e7;margin-top:5px;">Repair status notification</div></td></tr>
<tr><td style="padding:30px;">
<h1 style="font-size:24px;line-height:1.25;margin:0 0 12px;color:#102e4d;">Your repair has been updated</h1>
<p style="font-size:14px;line-height:1.7;margin:0 0 22px;color:#51657d;">Here is the latest status of your device repair. Please keep your repair reference for any enquiries.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f9fd;border:1px solid #e1eaf4;border-radius:8px;">
<tr><td style="padding:14px 18px;font-size:12px;color:#62758e;">Repair reference</td><td align="right" style="padding:14px 18px;font-size:15px;font-weight:bold;color:#102e4d;">{{ $reference }}</td></tr>
<tr><td style="padding:9px 18px;font-size:12px;color:#62758e;">Device</td><td align="right" style="padding:9px 18px;font-size:14px;color:#102e4d;">{{ $device }}</td></tr>
<tr><td style="padding:9px 18px;font-size:12px;color:#62758e;">Previous status</td><td align="right" style="padding:9px 18px;font-size:14px;color:#102e4d;">{{ $oldStatus }}</td></tr>
<tr><td style="padding:9px 18px;font-size:12px;color:#62758e;">New status</td><td align="right" style="padding:9px 18px;font-size:14px;font-weight:bold;color:#116ec7;">{{ $newStatus }}</td></tr>
<tr><td style="padding:9px 18px;font-size:12px;color:#62758e;">Updated at (server time)</td><td align="right" style="padding:9px 18px;font-size:13px;color:#102e4d;">{{ $updatedAt }}</td></tr>
<tr><td style="padding:9px 18px 14px;font-size:12px;color:#62758e;">Branch</td><td align="right" style="padding:9px 18px 14px;font-size:14px;color:#102e4d;">{{ $branchName }}</td></tr>
</table>
@if(($shopMessage ?? '') !== '')
<p style="white-space:pre-line;font-size:14px;line-height:1.7;">{{ $shopMessage }}</p>
@endif
<p style="font-size:14px;line-height:1.7;margin:22px 0 0;">If you have any questions, please contact <strong>{{ $shopName }}</strong> directly and quote <strong>{{ $reference }}</strong>.</p>
<p style="font-size:12px;line-height:1.6;margin:18px 0 0;color:#71829a;">This is an automated repair update. Never email your device passcode or payment details.</p>
</td></tr>
<tr><td style="background:#f7f9fc;border-top:1px solid #e5edf6;padding:17px 30px;color:#667991;font-size:12px;">{{ $shopName }} · {{ $branchName }}<br>Sent because email status updates were enabled for this repair.</td></tr>
</table></td></tr></table></body></html>
