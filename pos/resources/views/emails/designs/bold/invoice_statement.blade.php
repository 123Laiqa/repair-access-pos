{{-- Repair Access POS email template
     Template: Invoice or statement (invoice_statement)   Design: Bold
     Subject: Your statement for {{ $statement_period }}
     Colours: $brand_color (shop pick for this email), $brand_on_color (text on it), $brand_ink (brand text on white), $brand_soft (light tint).
     Logo: $shop_logo_url pre-sized by POS into a 200x56 box, given as $logo_width / $logo_height.
--}}
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>Your statement for {{ $statement_period }}</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><style>td,th,p,a,span{font-family:Arial,Helvetica,sans-serif !important;}</style><![endif]-->
<style>
  body{margin:0;padding:0;width:100% !important;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;}
  table{border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt;}
  img{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;}
  a{word-break:break-word;}
  @media only screen and (max-width:620px){
    .ra-container{width:100% !important;}
    .ra-pad{padding-left:20px !important;padding-right:20px !important;}
    .ra-h1{font-size:26px !important;line-height:32px !important;}
    .ra-img{width:100% !important;height:auto !important;}
  }
</style>
</head>
<body style="margin:0;padding:0;background:#EDEDED;">
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:transparent;">Your account statement is ready. &#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" bgcolor="#EDEDED" style="background:#EDEDED;"><tr><td align="center" style="padding:36px 12px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" class="ra-container" align="center" bgcolor="#ffffff" style="width:600px;max-width:600px;margin:0 auto;text-align:left;background:#ffffff;">
<tr><td class="ra-pad" align="left" bgcolor="{{ $brand_color }}" style="background:{{ $brand_color }};padding:30px 36px 40px 36px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
@if(!empty($shop_logo_url))
<td valign="middle" style="padding-right:14px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="#ffffff" style="background:#ffffff;border-radius:10px;padding:7px;"><img src="{{ $shop_logo_url }}" width="{{ $logo_width }}" height="{{ $logo_height }}" alt="{{ $shop_name }}" style="display:block;border:0;outline:none;text-decoration:none;width:{{ $logo_width }}px;height:{{ $logo_height }}px;"></td></tr></table></td>
@endif
@if(empty($shop_logo_url) || !empty($show_shop_name_with_logo))
<td valign="middle" style="font-family:Arial,Helvetica,sans-serif;font-size:20px;line-height:26px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:{{ $brand_on_color }};word-break:break-word;">{{ $shop_name }}@if(!empty($shop_tagline))<br><span style="font-size:13px;line-height:18px;font-weight:normal;letter-spacing:0;text-transform:none;color:{{ $brand_on_color }};">{{ $shop_tagline }}</span>@endif</td>
@endif
</tr></table>
<div style="height:34px;line-height:34px;font-size:34px;">&nbsp;</div>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px 0;"><tr><td bgcolor="#000000" style="background:#000000;padding:7px 14px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:16px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:#ffffff;"><span style="color:#F3F4F6;">&#8226;</span>&nbsp; Statement</td></tr></table>
<h1 class="ra-h1" style="margin:0 0 12px 0;font-family:Arial,Helvetica,sans-serif;font-size:42px;line-height:46px;font-weight:900;letter-spacing:-1px;color:{{ $brand_on_color }};">Your statement for {{ $statement_period }}</h1>
<p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:19px;line-height:28px;color:{{ $brand_on_color }};">Here's a summary of your account.</p>
</td></tr>
<tr><td class="ra-pad" align="left" style="padding:34px 36px 20px 36px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 26px 0;border:3px solid #000000;border-bottom:1px solid #000000;">
@if(!empty($trade_account_number))
<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#4B5563;">Account number</td><td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{ $trade_account_number }}</td></tr>
@endif
@if(!empty($statement_date))
<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#4B5563;">Statement date</td><td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{ $statement_date }}</td></tr>
@endif
@if(!empty($opening_balance))
<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#4B5563;">Opening balance</td><td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{ $opening_balance }}</td></tr>
@endif
@if(!empty($payments_received))
<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#4B5563;">Payments received</td><td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{ $payments_received }}</td></tr>
@endif
@if(!empty($new_invoices))
<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#4B5563;">New invoices</td><td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{ $new_invoices }}</td></tr>
@endif
@if(!empty($statement_balance))
<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#4B5563;">Balance due</td><td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{ $statement_balance }}</td></tr>
@endif
</table>
@if(!empty($items))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 22px 0;">
<tr><td style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#4B5563;padding:0 0 8px 0;border-bottom:1px solid #111111;">Item</td><td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#4B5563;padding:0 0 8px 0;border-bottom:1px solid #111111;text-align:right;">Total</td></tr>
@foreach($items as $item)
<tr><td valign="top" style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:21px;color:#000000;padding:10px 0;border-bottom:1px solid #111111;padding-right:12px;">{{ $item['name'] }}@if(!empty($item['meta']))<br><span style="font-size:13px;color:#4B5563;">{{ $item['meta'] }}</span>@endif</td><td valign="top" align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:21px;color:#000000;padding:10px 0;border-bottom:1px solid #111111;text-align:right;white-space:nowrap;">{{ $item['total'] }}</td></tr>
@endforeach
@if(!empty($totals))
@foreach($totals as $total)
@if($loop->last)
<tr><td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:24px;color:#000000;font-weight:bold;padding:8px 0 0 0;text-align:right;padding-right:16px;">{{ $total['label'] }}</td><td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:24px;color:#000000;font-weight:bold;padding:8px 0 0 0;text-align:right;white-space:nowrap;">{{ $total['value'] }}</td></tr>
@else
<tr><td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:21px;color:#1F2937;padding:6px 0 0 0;text-align:right;padding-right:16px;">{{ $total['label'] }}</td><td align="right" style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:21px;color:#1F2937;padding:6px 0 0 0;text-align:right;white-space:nowrap;">{{ $total['value'] }}</td></tr>
@endif
@endforeach
@endif
</table>
@endif
@if(!empty($statement_url))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0 24px 0;"><tr><td align="center" bgcolor="#000000" style="background:#000000;"><a href="{{ $statement_url }}" target="_blank" style="display:block;padding:19px 24px;font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#ffffff;text-decoration:none;">View statement</a></td></tr></table>
@endif
</td></tr>
<tr><td class="ra-pad" align="left" bgcolor="#000000" style="background:#000000;padding:28px 36px;">
<p style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#D4D4D4;text-align:left;font-weight:bold;">{{ $shop_name }}</p>
@if(!empty($shop_address))<p style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#D4D4D4;text-align:left;">{{ $shop_address }}</p>@endif
@if(!empty($shop_phones))<p style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#D4D4D4;text-align:left;">@foreach($shop_phones as $phone)<span style="white-space:nowrap;">@if(!empty($phone['label'])){{ $phone['label'] }}: @endif<a href="tel:{{ $phone['tel'] }}" style="color:#ffffff;text-decoration:none;">{{ $phone['number'] }}</a></span>@if(!$loop->last) &nbsp;&bull;&nbsp; @endif @endforeach</p>@endif
@if(!empty($shop_email) || !empty($shop_website))<p style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#D4D4D4;text-align:left;">@if(!empty($shop_email))<a href="mailto:{{ $shop_email }}" style="color:#ffffff;text-decoration:none;">{{ $shop_email }}</a>@endif
@if(!empty($shop_email) && !empty($shop_website)) &nbsp;&bull;&nbsp; @endif
@if(!empty($shop_website))<a href="{{ $shop_website_url }}" target="_blank" style="color:#ffffff;text-decoration:none;">{{ $shop_website }}</a>@endif</p>@endif
@if(!empty($footer_note))<p style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#D4D4D4;text-align:left;">{{ $footer_note }}</p>@endif
<p style="margin:0 0 6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#D4D4D4;text-align:left;margin:10px 0 0 0;font-size:12px;">Powered by Repair Access POS</p>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
