# Four email designs for Repair Access POS. Each turns a template definition into
# email-safe, Blade-ready HTML (tables, inline CSS, 600px).
TONES = {
    'success': ('#166534', '#DCFCE7', '&#10003;'),
    'info':    ('#1E40AF', '#DBEAFE', '&#8226;'),
    'warning': ('#92400E', '#FEF3C7', '!'),
    'danger':  ('#991B1B', '#FEE2E2', '!'),
    'neutral': ('#374151', '#F3F4F6', '&#8226;'),
}
TBL = 'role="presentation" cellpadding="0" cellspacing="0" border="0"'

def head(t, design, font):
    return f'''{{{{-- Repair Access POS email template
     Template: {t['name']} ({t['key']})   Design: {design}
     Subject: {t['subject']}
     Colours: $brand_color (shop pick for this email), $brand_on_color (text on it), $brand_ink (brand text on white), $brand_soft (light tint).
     Logo: $shop_logo_url pre-sized by POS into a 200x56 box, given as $logo_width / $logo_height.
--}}}}
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{t['subject']}</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><style>td,th,p,a,span{{font-family:Arial,Helvetica,sans-serif !important;}}</style><![endif]-->
<style>
  body{{margin:0;padding:0;width:100% !important;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;}}
  table{{border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt;}}
  img{{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;}}
  a{{word-break:break-word;}}
  @media only screen and (max-width:620px){{
    .ra-container{{width:100% !important;}}
    .ra-pad{{padding-left:20px !important;padding-right:20px !important;}}
    .ra-h1{{font-size:26px !important;line-height:32px !important;}}
    .ra-img{{width:100% !important;height:auto !important;}}
  }}
</style>
</head>
'''

def preheader(t):
    return ('<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:transparent;">'
            + t['preheader'] + ' ' + '&#847;&zwnj;&nbsp;' * 30 + '</div>\n')

def logo_img():
    return ('<img src="{{ $shop_logo_url }}" width="{{ $logo_width }}" height="{{ $logo_height }}" alt="{{ $shop_name }}" '
            'style="display:block;border:0;outline:none;text-decoration:none;width:{{ $logo_width }}px;height:{{ $logo_height }}px;">')

def brand_header(name_style, tag_style, pad_logo, gap=14):
    """Logo (optionally on a white pad) + shop name. Name shows when there is no logo, or the shop
    chose to show it beside the logo (icon-style logos)."""
    img = logo_img()
    if pad_logo:
        img = (f'<table {TBL}><tr><td bgcolor="#ffffff" style="background:#ffffff;border-radius:10px;padding:7px;">'
               + img + '</td></tr></table>')
    return (f'<table {TBL}><tr>\n'
            '@if(!empty($shop_logo_url))\n'
            f'<td valign="middle" style="padding-right:{gap}px;">{img}</td>\n'
            '@endif\n'
            '@if(empty($shop_logo_url) || !empty($show_shop_name_with_logo))\n'
            f'<td valign="middle" style="{name_style}">{{{{ $shop_name }}}}'
            '@if(!empty($shop_tagline))<br><span style="' + tag_style + '">{{ $shop_tagline }}</span>@endif</td>\n'
            '@endif\n'
            '</tr></table>')

class Design:
    name = 'Base'
    font = 'Arial,Helvetica,sans-serif'
    inner = 520
    # style hooks
    text = '#374151'; muted = '#6B7280'; strong = '#111827'; line = '#E5E7EB'

    def p(self, extra=''):
        return f'margin:0 0 14px 0;font-family:{self.font};font-size:16px;line-height:25px;color:{self.text};{extra}'

    # ----- blocks -----
    def block(self, b, t):
        kind = b[0]
        return getattr(self, 'b_' + kind)(b, t)

    def b_note(self, b, t):
        return f'<p style="{self.p()}">{b[1]}</p>\n'

    def b_button(self, b, t):
        label, var, sec = b[1], b[2], b[3]
        out = '@if(!empty($' + var + '))\n' + self.button(label, '{{ $' + var + ' }}') + '@endif\n'
        if sec:
            out += ('@if(!empty($' + sec[1] + '))\n'
                    f'<p style="{self.p("text-align:" + self.sec_align + ";margin:-6px 0 22px 0;font-size:15px;")}"><a href="{{{{ ${sec[1]} }}}}" target="_blank" style="color:{{{{ $brand_ink }}}};text-decoration:underline;">{sec[0]}</a></p>\n'
                    '@endif\n')
        return out
    sec_align = 'center'

    def b_hours(self, b, t):
        return ('@if(!empty($opening_hours))\n'
                f'<p style="{self.p("margin:4px 0 6px 0;font-weight:bold;color:" + self.strong + ";")}">Opening hours</p>\n'
                f'<table {TBL} style="margin:0 0 16px 0;">\n'
                '@foreach($opening_hours as $hours)\n'
                f'<tr><td valign="top" style="padding:2px 18px 2px 0;font-family:{self.font};font-size:15px;line-height:22px;color:{self.text};">{{{{ $hours[\'days\'] }}}}</td>'
                f'<td valign="top" style="padding:2px 0;font-family:{self.font};font-size:15px;line-height:22px;color:{self.text};">{{{{ $hours[\'times\'] }}}}</td></tr>\n'
                '@endforeach\n</table>\n@endif\n')

    def b_review(self, b, t):
        return ('@if(!empty($review_url))\n'
                f'<table {TBL} width="100%"><tr><td style="border-top:1px solid {self.line};padding:18px 0 4px 0;font-family:{self.font};font-size:15px;line-height:22px;">'
                '<a href="{{ $review_url }}" target="_blank" style="color:{{ $brand_ink }};font-weight:bold;text-decoration:none;">Happy with us? Leave a quick review &#9733;&#9733;&#9733;&#9733;&#9733;</a></td></tr></table>\n'
                '@endif\n')

    def b_stars(self, b, t):
        stars = ''.join('<a href="{{ $review_url }}" target="_blank" style="color:{{ $brand_ink }};text-decoration:none;font-size:38px;line-height:44px;padding:0 4px;">&#9733;</a>' for _ in range(5))
        return ('@if(!empty($review_url))\n'
                f'<p style="{self.p("text-align:center;margin:6px 0 18px 0;")}">{stars}</p>\n@endif\n')

    def b_image(self, b, t):
        v = b[1]
        return ('@if(!empty($' + v + '))\n'
                f'<img class="ra-img" src="{{{{ ${v} }}}}" width="{self.inner}" alt="" style="display:block;width:{self.inner}px;max-width:100%;height:auto;border:0;margin:0 0 20px 0;{self.img_style}">\n@endif\n')
    img_style = 'border-radius:10px;'

    def b_steps(self, b, t):
        rows = ''
        for i, s in enumerate(b[1], 1):
            rows += (f'<tr><td valign="top" width="40" style="padding:0 0 12px 0;">'
                     f'<table {TBL}><tr><td align="center" valign="middle" width="28" height="28" bgcolor="{{{{ $brand_color }}}}" style="width:28px;height:28px;{self.step_radius}background:{{{{ $brand_color }}}};font-family:{self.font};font-size:14px;font-weight:bold;color:{{{{ $brand_on_color }}}};">{i}</td></tr></table></td>'
                     f'<td valign="middle" style="padding:0 0 12px 0;font-family:{self.font};font-size:16px;line-height:24px;color:{self.text};">{s}</td></tr>\n')
        return f'<table {TBL} width="100%" style="margin:4px 0 12px 0;">\n{rows}</table>\n'
    step_radius = 'border-radius:14px;'

    def b_code(self, b, t):
        return ('@if(!empty($offer_code))\n'
                f'<table {TBL} width="100%" style="margin:0 0 22px 0;"><tr><td align="center" style="{self.code_box}padding:20px 16px;font-family:{self.font};">'
                f'@if(!empty($offer_details))<p style="margin:0 0 6px 0;font-size:16px;line-height:22px;color:{self.text};">{{{{ $offer_details }}}}</p>@endif'
                f'<p style="margin:0;font-size:28px;line-height:36px;font-weight:bold;letter-spacing:3px;color:{self.strong};">{{{{ $offer_code }}}}</p>'
                f'@if(!empty($offer_expires))<p style="margin:6px 0 0 0;font-size:13px;line-height:18px;color:{self.muted};">Use by {{{{ $offer_expires }}}}</p>@endif'
                '</td></tr></table>\n@endif\n')
    code_box = 'border:2px dashed #CBD5E1;border-radius:10px;'

    def b_articles(self, b, t):
        return ('@if(!empty($articles))\n'
                '@foreach($articles as $article)\n'
                f'<table {TBL} width="100%" style="margin:0 0 18px 0;"><tr><td style="{self.article_box}font-family:{self.font};">'
                f'<p style="margin:0 0 6px 0;font-size:18px;line-height:24px;font-weight:bold;color:{self.strong};">{{{{ $article[\'title\'] }}}}</p>'
                f'<p style="margin:0 0 8px 0;font-size:15px;line-height:23px;color:{self.text};">{{{{ $article[\'summary\'] }}}}</p>'
                '@if(!empty($article[\'url\']))<a href="{{ $article[\'url\'] }}" target="_blank" style="font-size:15px;font-weight:bold;color:{{ $brand_ink }};text-decoration:none;">Read more &rarr;</a>@endif'
                '</td></tr></table>\n@endforeach\n@endif\n')
    article_box = 'border-bottom:1px solid #E5E7EB;padding:0 0 16px 0;'

    def b_items(self, b, t):
        f = self.font
        th = f'font-family:{f};font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:{self.muted};padding:0 0 8px 0;border-bottom:1px solid {self.line};'
        td = f'font-family:{f};font-size:15px;line-height:21px;color:{self.strong};padding:10px 0;border-bottom:1px solid {self.line};'
        tt = f'font-family:{f};font-size:15px;line-height:21px;color:{self.text};padding:6px 0 0 0;'
        tb = f'font-family:{f};font-size:17px;line-height:24px;color:{self.strong};font-weight:bold;padding:8px 0 0 0;'
        return ('@if(!empty($items))\n'
                f'<table {TBL} width="100%" style="margin:0 0 22px 0;">\n'
                f'<tr><td style="{th}">Item</td><td align="right" style="{th}text-align:right;">Total</td></tr>\n'
                '@foreach($items as $item)\n'
                f'<tr><td valign="top" style="{td}padding-right:12px;">{{{{ $item[\'name\'] }}}}'
                f'@if(!empty($item[\'meta\']))<br><span style="font-size:13px;color:{self.muted};">{{{{ $item[\'meta\'] }}}}</span>@endif</td>'
                f'<td valign="top" align="right" style="{td}text-align:right;white-space:nowrap;">{{{{ $item[\'total\'] }}}}</td></tr>\n'
                '@endforeach\n'
                '@if(!empty($totals))\n@foreach($totals as $total)\n'
                '@if($loop->last)\n'
                f'<tr><td align="right" style="{tb}text-align:right;padding-right:16px;">{{{{ $total[\'label\'] }}}}</td><td align="right" style="{tb}text-align:right;white-space:nowrap;">{{{{ $total[\'value\'] }}}}</td></tr>\n'
                '@else\n'
                f'<tr><td align="right" style="{tt}text-align:right;padding-right:16px;">{{{{ $total[\'label\'] }}}}</td><td align="right" style="{tt}text-align:right;white-space:nowrap;">{{{{ $total[\'value\'] }}}}</td></tr>\n'
                '@endif\n@endforeach\n@endif\n'
                '</table>\n@endif\n')

    def footer_lines(self, t, color, link, size=13, align='center'):
        st = f'margin:0 0 6px 0;font-family:{self.font};font-size:{size}px;line-height:{size+7}px;color:{color};text-align:{align};'
        a = f'color:{link};text-decoration:none;'
        out = (f'<p style="{st}font-weight:bold;">{{{{ $shop_name }}}}</p>\n'
               f'@if(!empty($shop_address))<p style="{st}">{{{{ $shop_address }}}}</p>@endif\n'
               '@if(!empty($shop_phones))<p style="' + st + '">@foreach($shop_phones as $phone)<span style="white-space:nowrap;">@if(!empty($phone[\'label\'])){{ $phone[\'label\'] }}: @endif<a href="tel:{{ $phone[\'tel\'] }}" style="' + a + '">{{ $phone[\'number\'] }}</a></span>@if(!$loop->last) &nbsp;&bull;&nbsp; @endif @endforeach</p>@endif\n'
               '@if(!empty($shop_email) || !empty($shop_website))<p style="' + st + '">'
               '@if(!empty($shop_email))<a href="mailto:{{ $shop_email }}" style="' + a + '">{{ $shop_email }}</a>@endif'
               '@if(!empty($shop_email) && !empty($shop_website)) &nbsp;&bull;&nbsp; @endif'
               '@if(!empty($shop_website))<a href="{{ $shop_website_url }}" target="_blank" style="' + a + '">{{ $shop_website }}</a>@endif</p>@endif\n'
               f'@if(!empty($footer_note))<p style="{st}">{{{{ $footer_note }}}}</p>@endif\n')
        if t['marketing']:
            out += (f'@if(!empty($unsubscribe_url))<p style="{st}">You get these emails because you are a customer of {{{{ $shop_name }}}}. '
                    f'<a href="{{{{ $unsubscribe_url }}}}" target="_blank" style="{a}text-decoration:underline;">Unsubscribe</a></p>@endif\n')
        out += f'<p style="{st}margin:10px 0 0 0;font-size:12px;">Powered by Repair Access POS</p>\n'
        return out

    def body(self, t):
        return ''.join(self.block(b, t) for b in t['blocks'])

    def build(self, t):
        import re
        out = head(t, self.name, self.font) + self.page(t) + '</html>\n'
        # Blade only sees a directive when the @ follows a non-word character
        return re.sub(r'(?<=[A-Za-z0-9_])@(if|elseif|else|endif|foreach|endforeach)\b', r'\n@\1', out)


class Classic(Design):
    name = 'Classic'
    inner = 520
    def badge(self, t):
        fg, bg, icon = TONES[t['tone']]
        return (f'<table {TBL} style="margin:0 0 22px 0;"><tr><td bgcolor="{bg}" style="background:{bg};border-radius:20px;padding:8px 18px;font-family:{self.font};font-size:15px;line-height:20px;font-weight:bold;color:{fg};">'
                f'{icon}&nbsp;&nbsp;{t["badge"]}</td></tr></table>\n')
    def button(self, label, url):
        return (f'<table {TBL} width="100%" style="margin:6px 0 22px 0;"><tr><td align="center" bgcolor="{{{{ $brand_color }}}}" style="background:{{{{ $brand_color }}}};border-radius:8px;">'
                f'<a href="{url}" target="_blank" style="display:block;padding:17px 24px;font-family:{self.font};font-size:18px;line-height:22px;font-weight:bold;color:{{{{ $brand_on_color }}}};text-decoration:none;border-radius:8px;">{label}</a></td></tr></table>\n')
    def b_rows(self, b, t):
        rows = ''
        for label, var in b[1]:
            rows += ('@if(!empty($' + var + '))\n'
                     f'<tr><td valign="top" width="44%" style="padding:9px 12px 9px 0;font-family:{self.font};font-size:16px;line-height:22px;color:{self.muted};">{label}</td>'
                     f'<td valign="top" align="right" style="padding:9px 0;font-family:{self.font};font-size:16px;line-height:22px;font-weight:bold;color:{self.strong};text-align:right;">{{{{ ${var} }}}}</td></tr>\n@endif\n')
        return (f'<table {TBL} width="100%" style="margin:0 0 24px 0;"><tr><td bgcolor="#F6F8FB" style="background:#F6F8FB;border:1px solid #E2E8F0;border-radius:10px;padding:14px 24px;">'
                f'<table {TBL} width="100%">\n{rows}</table></td></tr></table>\n')
    def page(self, t):
        f = self.font
        return (f'<body style="margin:0;padding:0;background:#EEF2F7;">\n' + preheader(t) +
                f'<table {TBL} width="100%" bgcolor="#EEF2F7" style="background:#EEF2F7;"><tr><td align="center" style="padding:40px 12px;">\n'
                f'<table {TBL} width="600" class="ra-container" align="center" style="width:600px;max-width:600px;margin:0 auto;text-align:left;">\n'
                # header
                f'<tr><td class="ra-pad" align="left" bgcolor="{{{{ $brand_color }}}}" style="background:{{{{ $brand_color }}}};border-radius:16px 16px 0 0;padding:26px 30px;">\n'
                + brand_header(f'font-family:{f};font-size:24px;line-height:30px;font-weight:bold;color:{{{{ $brand_on_color }}}};word-break:break-word;',
                               'font-size:14px;line-height:20px;font-weight:normal;color:{{ $brand_on_color }};', True) +
                '\n</td></tr>\n'
                # body
                f'<tr><td class="ra-pad" align="left" bgcolor="#ffffff" style="background:#ffffff;padding:38px 40px 26px 40px;">\n'
                + self.badge(t) +
                f'<h1 class="ra-h1" style="margin:0 0 14px 0;font-family:{f};font-size:32px;line-height:40px;font-weight:bold;color:{self.strong};">{t["heading"]}</h1>\n'
                f'<p style="{self.p("font-size:18px;line-height:28px;margin:0 0 26px 0;")}">{t["intro"]}</p>\n'
                + self.body(t) +
                '</td></tr>\n'
                # footer
                f'<tr><td class="ra-pad" align="left" bgcolor="#F6F8FB" style="background:#F6F8FB;border-radius:0 0 16px 16px;padding:26px 30px;">\n'
                + self.footer_lines(t, '#6B7280', '#6B7280') +
                '</td></tr>\n</table>\n</td></tr></table>\n</body>\n')


class Modern(Design):
    name = 'Modern'
    font = "'Segoe UI',Helvetica,Arial,sans-serif"
    inner = 536
    text = '#3F3F46'; muted = '#71717A'; strong = '#18181B'; line = '#E4E4E7'
    step_radius = 'border-radius:8px;'
    code_box = 'background:{{ $brand_soft }};border-radius:14px;'
    article_box = 'background:#FAFAFA;border:1px solid #E4E4E7;border-radius:14px;padding:18px 20px;'
    img_style = 'border-radius:14px;'
    def badge(self, t):
        fg, bg, icon = TONES[t['tone']]
        return (f'<table {TBL} style="margin:0 0 16px 0;"><tr><td bgcolor="#ffffff" style="background:#ffffff;border-radius:999px;padding:6px 14px;font-family:{self.font};font-size:13px;line-height:18px;font-weight:bold;color:{fg};">'
                f'<span style="color:{fg};">&#9679;</span>&nbsp; {t["badge"]}</td></tr></table>\n')
    def button(self, label, url):
        return (f'<table {TBL} style="margin:6px 0 22px 0;"><tr><td align="center" bgcolor="{{{{ $brand_color }}}}" style="background:{{{{ $brand_color }}}};border-radius:999px;">'
                f'<a href="{url}" target="_blank" style="display:inline-block;padding:15px 34px;font-family:{self.font};font-size:16px;line-height:20px;font-weight:bold;color:{{{{ $brand_on_color }}}};text-decoration:none;border-radius:999px;">{label} &rarr;</a></td></tr></table>\n')
    sec_align = 'left'
    def b_rows(self, b, t):
        rows = ''
        for label, var in b[1]:
            rows += ('@if(!empty($' + var + '))\n'
                     f'<tr><td style="padding:12px 0;border-bottom:1px solid {self.line};font-family:{self.font};">'
                     f'<span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:{self.muted};">{label}</span>'
                     f'<span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:{self.strong};">{{{{ ${var} }}}}</span></td></tr>\n@endif\n')
        return f'<table {TBL} width="100%" style="margin:0 0 24px 0;">\n{rows}</table>\n'
    def page(self, t):
        f = self.font
        return (f'<body style="margin:0;padding:0;background:#F4F4F5;">\n' + preheader(t) +
                f'<table {TBL} width="100%" bgcolor="#F4F4F5" style="background:#F4F4F5;"><tr><td align="center" style="padding:36px 12px;">\n'
                f'<table {TBL} width="600" class="ra-container" align="center" bgcolor="#ffffff" style="width:600px;max-width:600px;margin:0 auto;text-align:left;background:#ffffff;border-radius:20px;">\n'
                f'<tr><td height="6" bgcolor="{{{{ $brand_color }}}}" style="height:6px;line-height:6px;font-size:6px;background:{{{{ $brand_color }}}};border-radius:20px 20px 0 0;">&nbsp;</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" style="padding:24px 32px 18px 32px;">\n'
                + brand_header(f'font-family:{f};font-size:20px;line-height:26px;font-weight:bold;color:{self.strong};word-break:break-word;',
                               f'font-size:13px;line-height:18px;font-weight:normal;color:{self.muted};', False, 12) +
                '\n</td></tr>\n'
                # hero
                f'<tr><td class="ra-pad" align="left" style="padding:0 32px;">\n'
                f'<table {TBL} width="100%"><tr><td bgcolor="{{{{ $brand_soft }}}}" style="background:{{{{ $brand_soft }}}};border-radius:16px;padding:28px 28px 22px 28px;">\n'
                + self.badge(t) +
                f'<h1 class="ra-h1" style="margin:0 0 10px 0;font-family:{f};font-size:30px;line-height:37px;font-weight:bold;color:{self.strong};">{t["heading"]}</h1>\n'
                f'<p style="{self.p("font-size:17px;line-height:26px;margin:0 0 6px 0;")}">{t["intro"]}</p>\n'
                '</td></tr></table>\n</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" style="padding:26px 32px 20px 32px;">\n'
                + self.body(t) +
                '</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" bgcolor="#18181B" style="background:#18181B;border-radius:0 0 20px 20px;padding:26px 32px;">\n'
                + self.footer_lines(t, '#A1A1AA', '#E4E4E7', align='left') +
                '</td></tr>\n</table>\n</td></tr></table>\n</body>\n')


class Minimal(Design):
    name = 'Minimal'
    font = 'Helvetica,Arial,sans-serif'
    serif = "Georgia,'Times New Roman',serif"
    inner = 520
    text = '#404040'; muted = '#8A8A8A'; strong = '#111111'; line = '#E8E8E8'
    step_radius = 'border-radius:14px;'
    code_box = 'border-top:1px solid #111111;border-bottom:1px solid #111111;'
    img_style = ''
    sec_align = 'left'
    def badge(self, t):
        fg, bg, icon = TONES[t['tone']]
        return (f'<p style="margin:0 0 14px 0;font-family:{self.font};font-size:12px;line-height:16px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:{fg};">'
                f'{t["badge"]}</p>\n')
    def button(self, label, url):
        return (f'<table {TBL} style="margin:8px 0 24px 0;"><tr><td bgcolor="{{{{ $brand_color }}}}" style="background:{{{{ $brand_color }}}};border-radius:4px;">'
                f'<a href="{url}" target="_blank" style="display:inline-block;padding:13px 26px;font-family:{self.font};font-size:15px;line-height:20px;font-weight:bold;color:{{{{ $brand_on_color }}}};text-decoration:none;border-radius:4px;">{label}</a></td></tr></table>\n')
    def b_rows(self, b, t):
        rows = ''
        for label, var in b[1]:
            rows += ('@if(!empty($' + var + '))\n'
                     f'<tr><td valign="top" width="44%" style="padding:11px 12px 11px 0;border-bottom:1px solid {self.line};font-family:{self.font};font-size:15px;line-height:21px;color:{self.muted};">{label}</td>'
                     f'<td valign="top" align="right" style="padding:11px 0;border-bottom:1px solid {self.line};font-family:{self.font};font-size:15px;line-height:21px;color:{self.strong};text-align:right;">{{{{ ${var} }}}}</td></tr>\n@endif\n')
        return f'<table {TBL} width="100%" style="margin:0 0 26px 0;border-top:1px solid {self.line};">\n{rows}</table>\n'
    def page(self, t):
        f = self.font
        return (f'<body style="margin:0;padding:0;background:#ffffff;">\n' + preheader(t) +
                f'<table {TBL} width="100%" bgcolor="#ffffff" style="background:#ffffff;"><tr><td align="center" style="padding:44px 12px;">\n'
                f'<table {TBL} width="560" class="ra-container" align="center" style="width:560px;max-width:560px;margin:0 auto;text-align:left;">\n'
                f'<tr><td class="ra-pad" align="left" style="padding:0 20px 30px 20px;">\n'
                + brand_header(f'font-family:{self.serif};font-size:20px;line-height:26px;color:{self.strong};word-break:break-word;',
                               f'font-family:{f};font-size:12px;line-height:18px;letter-spacing:1px;text-transform:uppercase;color:{self.muted};', False, 12) +
                '\n</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" style="padding:0 20px;"><table {TBL} width="100%"><tr><td height="3" bgcolor="{{{{ $brand_color }}}}" style="height:3px;line-height:3px;font-size:3px;background:{{{{ $brand_color }}}};width:48px;" width="48">&nbsp;</td><td style="font-size:1px;line-height:1px;">&nbsp;</td></tr></table></td></tr>\n'
                f'<tr><td class="ra-pad" align="left" style="padding:30px 20px 10px 20px;">\n'
                + self.badge(t) +
                f'<h1 class="ra-h1" style="margin:0 0 16px 0;font-family:{self.serif};font-size:34px;line-height:42px;font-weight:normal;color:{self.strong};">{t["heading"]}</h1>\n'
                f'<p style="{self.p("font-size:17px;line-height:28px;margin:0 0 28px 0;")}">{t["intro"]}</p>\n'
                + self.body(t) +
                '</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" style="padding:24px 20px 0 20px;"><table {TBL} width="100%"><tr><td style="border-top:1px solid {self.line};padding:22px 0 0 0;">\n'
                + self.footer_lines(t, '#8A8A8A', '#404040', size=12, align='left') +
                '</td></tr></table></td></tr>\n</table>\n</td></tr></table>\n</body>\n')


class Bold(Design):
    name = 'Bold'
    font = 'Arial,Helvetica,sans-serif'
    inner = 528
    text = '#1F2937'; muted = '#4B5563'; strong = '#000000'; line = '#111111'
    step_radius = ''
    code_box = 'border:3px solid #000000;'
    article_box = 'border-left:6px solid {{ $brand_color }};padding:4px 0 4px 16px;'
    img_style = ''
    def badge(self, t):
        fg, bg, icon = TONES[t['tone']]
        return (f'<table {TBL} style="margin:0 0 18px 0;"><tr><td bgcolor="#000000" style="background:#000000;padding:7px 14px;font-family:{self.font};font-size:13px;line-height:16px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:#ffffff;">'
                f'<span style="color:{bg};">{icon}</span>&nbsp; {t["badge"]}</td></tr></table>\n')
    def button(self, label, url):
        return (f'<table {TBL} width="100%" style="margin:6px 0 24px 0;"><tr><td align="center" bgcolor="#000000" style="background:#000000;">'
                f'<a href="{url}" target="_blank" style="display:block;padding:19px 24px;font-family:{self.font};font-size:17px;line-height:22px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#ffffff;text-decoration:none;">{label}</a></td></tr></table>\n')
    def b_rows(self, b, t):
        rows = ''
        for label, var in b[1]:
            rows += ('@if(!empty($' + var + '))\n'
                     f'<tr><td valign="top" width="44%" style="padding:12px 12px 12px 18px;border-bottom:2px solid #000000;font-family:{self.font};font-size:13px;line-height:20px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:{self.muted};">{label}</td>'
                     f'<td valign="top" align="right" style="padding:12px 18px 12px 0;border-bottom:2px solid #000000;font-family:{self.font};font-size:17px;line-height:22px;font-weight:bold;color:#000000;text-align:right;">{{{{ ${var} }}}}</td></tr>\n@endif\n')
        return f'<table {TBL} width="100%" style="margin:0 0 26px 0;border:3px solid #000000;border-bottom:1px solid #000000;">\n{rows}</table>\n'
    def page(self, t):
        f = self.font
        return (f'<body style="margin:0;padding:0;background:#EDEDED;">\n' + preheader(t) +
                f'<table {TBL} width="100%" bgcolor="#EDEDED" style="background:#EDEDED;"><tr><td align="center" style="padding:36px 12px;">\n'
                f'<table {TBL} width="600" class="ra-container" align="center" bgcolor="#ffffff" style="width:600px;max-width:600px;margin:0 auto;text-align:left;background:#ffffff;">\n'
                f'<tr><td class="ra-pad" align="left" bgcolor="{{{{ $brand_color }}}}" style="background:{{{{ $brand_color }}}};padding:30px 36px 40px 36px;">\n'
                + brand_header(f'font-family:{f};font-size:20px;line-height:26px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:{{{{ $brand_on_color }}}};word-break:break-word;',
                               'font-size:13px;line-height:18px;font-weight:normal;letter-spacing:0;text-transform:none;color:{{ $brand_on_color }};', True) +
                '\n<div style="height:34px;line-height:34px;font-size:34px;">&nbsp;</div>\n'
                + self.badge(t) +
                f'<h1 class="ra-h1" style="margin:0 0 12px 0;font-family:{f};font-size:42px;line-height:46px;font-weight:900;letter-spacing:-1px;color:{{{{ $brand_on_color }}}};">{t["heading"]}</h1>\n'
                f'<p style="margin:0;font-family:{f};font-size:19px;line-height:28px;color:{{{{ $brand_on_color }}}};">{t["intro"]}</p>\n'
                '</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" style="padding:34px 36px 20px 36px;">\n'
                + self.body(t) +
                '</td></tr>\n'
                f'<tr><td class="ra-pad" align="left" bgcolor="#000000" style="background:#000000;padding:28px 36px;">\n'
                + self.footer_lines(t, '#D4D4D4', '#ffffff', align='left') +
                '</td></tr>\n</table>\n</td></tr></table>\n</body>\n')


DESIGNS = [Classic(), Modern(), Minimal(), Bold()]
