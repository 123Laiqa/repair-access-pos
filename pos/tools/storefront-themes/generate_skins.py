#!/usr/bin/env python3
"""Generates the Theme Store designs (25 from the brief of 16 Dec 2026, 6 combined-shop and 9 premium designs from 18 Dec 2026) as look-only skins on the approved storefront.

Each design is resources/storefront-themes/<slug>/1.0.0/{manifest.json,skin.css}. Pages, booking (no Walk-in),
checkout and delivery rules come unchanged from the core template; only the look differs. Main colours are darkened
until white text on them passes WCAG AA, the same rule shop branding uses. Re-run after editing DESIGNS:
    python3 tools/storefront-themes/generate_skins.py
"""
import colorsys, json, os, sys

ROOT = os.path.join(os.path.dirname(__file__), '..', '..', 'resources', 'storefront-themes')

FONTS = {
    'system': "system-ui,-apple-system,'Segoe UI',Roboto,Arial,sans-serif",
    'humanist': "'Segoe UI','Trebuchet MS',Candara,'Gill Sans',sans-serif",
    'geometric': "Avenir,'Avenir Next','Century Gothic',Montserrat,Futura,sans-serif",
    'rounded': "ui-rounded,'SF Pro Rounded','Arial Rounded MT Bold','Nunito',system-ui,sans-serif",
    'serif': "Georgia,'Iowan Old Style','Palatino Linotype',Palatino,serif",
    'didone': "'Didot','Bodoni 72','Bodoni MT',Georgia,serif",
    'mono': "ui-monospace,'SFMono-Regular',Menlo,Consolas,monospace",
    'condensed': "'Arial Narrow','Roboto Condensed','Helvetica Neue',Arial,sans-serif",
    'classic': "Arial,Helvetica,sans-serif",
}

def hex2rgb(h):
    h = h.lstrip('#')
    return tuple(int(h[i:i + 2], 16) / 255 for i in (0, 2, 4))

def rgb2hex(c):
    return '#' + ''.join('%02x' % max(0, min(255, round(v * 255))) for v in c)

def lum(h):
    def ch(v):
        return v / 12.92 if v <= 0.03928 else ((v + 0.055) / 1.055) ** 2.4
    r, g, b = (ch(v) for v in hex2rgb(h))
    return 0.2126 * r + 0.7152 * g + 0.0722 * b

def contrast(a, b):
    la, lb = sorted((lum(a), lum(b)), reverse=True)
    return (la + 0.05) / (lb + 0.05)

def mix(a, b, t):
    return rgb2hex(tuple(x + (y - x) * t for x, y in zip(hex2rgb(a), hex2rgb(b))))

def readable(h, on='#ffffff', need=4.5):
    for _ in range(40):
        if contrast(on, h) >= need:
            return h
        h = mix(h, '#000000', 0.06)
    return h

def hue(h):
    return colorsys.rgb_to_hls(*hex2rgb(h))[0] * 360

CORE_HUE = hue('#52c102')   # the approved storefront's illustration green

def skin(d):
    p = readable(d['primary'])
    accent = readable(mix(p, '#000000', 0.22), '#ffffff', 7)          # text and icons on light backgrounds
    tint = d.get('tint') or mix(p, '#ffffff', 0.9)
    ink = d.get('ink', '#141a22')
    bg = d.get('bg', '#ffffff')
    surface = d.get('surface', '#ffffff')
    line = d.get('line') or mix(ink, bg, 0.86)
    muted = readable(mix(ink, bg, 0.38), bg, 4.6)
    dark = d.get('dark') or mix(p, '#000000', 0.72)
    v = {
        '--green': p, '--accent': accent, '--soft': tint, '--ink': ink, '--muted': muted, '--line': line, '--bg': mix(tint, '#ffffff', 0.55), '--page': bg, '--surface': surface,
        '--font': FONTS[d.get('font', 'system')], '--head-font': FONTS[d.get('head', d.get('font', 'system'))],
        '--head-weight': str(d.get('weight', 800)), '--head-case': d.get('case', 'none'), '--head-track': d.get('track', '-.03em'),
        '--r-card': d.get('radius', '16px'), '--r-btn': d.get('btn_radius', '999px'), '--btn-case': d.get('btn_case', 'none'),
        '--card-shadow': {'outline': 'none', 'shadow': '0 10px 28px rgba(15,23,42,.08)', 'flat': 'none',
                          'bold': '4px 4px 0 '+ink, 'lift': '0 2px 0 rgba(15,23,42,.06),0 14px 30px rgba(15,23,42,.06)'}[d.get('cards', 'outline')],
        '--card-border': {'outline': line, 'shadow': 'transparent', 'flat': 'transparent', 'bold': ink, 'lift': line}[d.get('cards', 'outline')],
        '--tile-bg': d.get('tile_bg') or mix(tint, '#ffffff', 0.35),
        '--dark': dark, '--art-hue': '%ddeg' % round((hue(p) - CORE_HUE) % 360),
    }
    header = d.get('header', 'light')
    v['--header-bg'], v['--header-ink'] = {'light': ('#ffffff', ink), 'dark': (dark, '#ffffff'), 'brand': (p, '#ffffff'),
                                           'tint': (tint, ink)}[header]
    v['--logo-accent'] = p if header in ('light', 'tint') else mix(p, '#ffffff', 0.55) if header == 'dark' else '#ffffff'
    nav = d.get('nav', 'underline')
    v['--nav-bg'], v['--nav-ink'] = {'underline': (v['--header-bg'], v['--header-ink']), 'pills': (v['--header-bg'], v['--header-ink']),
                                     'dark': (dark, '#ffffff'), 'brand': (p, '#ffffff'), 'tint': (tint, ink)}[nav]
    v['--nav-hover'] = v['--accent'] if v['--nav-bg'] in ('#ffffff', tint) else '#ffffff'
    strip = d.get('strip', 'dark')
    v['--strip-bg'], v['--strip-ink'] = {'dark': (dark, '#ffffff'), 'brand': (p, '#ffffff'), 'tint': (tint, ink), 'ink': (ink, '#ffffff')}[strip]
    hero = d.get('hero', 'gradient')
    v['--hero-bg'], v['--hero-ink'] = {
        'gradient': ('linear-gradient(110deg,%s,%s)' % (mix(tint, '#ffffff', 0.4), tint), ink),
        'tint': (tint, ink), 'plain': (bg, ink),
        'brand': ('linear-gradient(120deg,%s,%s)' % (p, mix(p, '#000000', 0.35)), '#ffffff'),
        'dark': ('linear-gradient(120deg,%s,%s)' % (dark, mix(dark, p, 0.35)), '#ffffff'),
        'dots': ('radial-gradient(%s 1.2px,transparent 1.4px) 0 0/18px 18px,%s' % (mix(p, '#ffffff', 0.65), mix(tint, '#ffffff', 0.5)), ink),
        'split': ('linear-gradient(90deg,%s 0 58%%,%s 58%% 100%%)' % (mix(tint, '#ffffff', 0.3), tint), ink),
    }[hero]
    footer = d.get('footer', 'dark')
    v['--footer-bg'], v['--footer-ink'], v['--footer-muted'] = {'dark': (dark, '#ffffff', mix(dark, '#ffffff', 0.72)),
        'ink': (ink, '#ffffff', mix(ink, '#ffffff', 0.72)), 'brand': (mix(p, '#000000', 0.3), '#ffffff', mix(p, '#ffffff', 0.8)),
        'light': (tint, ink, readable(mix(ink, tint, 0.3), tint, 4.6))}[footer]
    css = ':root{' + ';'.join('%s:%s' % kv for kv in v.items()) + '}'
    extra = []
    light_hero = v['--hero-ink'] != '#ffffff'
    if not light_hero:
        extra.append('.hero .eyebrow,.hero .tagline{color:#fff;opacity:.88}.hero .link{color:#fff}.hero .btn.dark{background:#fff;color:var(--ink)}')
    if hero == 'split':
        extra.append('@media(min-width:701px){.hero .wrap{grid-template-columns:1fr 1fr}}')
    layout = d.get('layout', [])
    if 'hero-reverse' in layout:
        extra.append('@media(min-width:701px){.hero .wrap>:first-child{order:2}}')
    if 'hero-centered' in layout:
        extra.append('@media(min-width:701px){.hero .wrap{grid-template-columns:1fr;text-align:center;justify-items:center;min-height:380px}'
                     '.hero h1,.hero p{margin-left:auto;margin-right:auto}.hero .searchwrap{width:min(720px,100%)}.heroart{display:none}}')
    if 'hero-tall' in layout:
        extra.append('@media(min-width:701px){.hero .wrap{min-height:540px}}')
    if 'hero-short' in layout:
        extra.append('@media(min-width:701px){.hero .wrap{min-height:330px;padding:30px 0}.heroart{height:270px}}')
    if 'nav-left' in layout:
        extra.append('@media(min-width:701px){.navinner{justify-content:flex-start}}')
    if nav == 'pills':
        extra.append('.navrow{border-bottom:1px solid var(--line)}@media(min-width:701px){.navinner{gap:8px}.navinner button{padding:8px 16px;border-radius:999px}'
                     '.navinner button:hover{background:var(--soft);color:var(--accent)}}')
    if d.get('section_mark') == 'bar':
        extra.append('.sectionhead h2:after{content:"";display:block;width:46px;height:4px;border-radius:4px;background:var(--green);margin-top:10px}')
    elif d.get('section_mark') == 'side':
        extra.append('.sectionhead h2{border-left:5px solid var(--green);padding-left:12px}')
    elif d.get('section_mark') == 'caps':
        extra.append('.sectionhead h2{font-size:24px;letter-spacing:.08em;text-transform:uppercase}')
    if d.get('trust') == 'cards':
        extra.append('.trust{background:var(--page);border:0}@media(min-width:701px){.trustitem{background:var(--surface);border:1px solid var(--line);'
                     'border-radius:var(--r-card);padding:14px;box-shadow:var(--card-shadow)}}')
    elif d.get('trust') == 'brand':
        extra.append('.trust{background:var(--green);border:0;color:#fff}.trustitem .icon{color:#fff}')
    if d.get('density') == 'compact':
        extra.append('@media(min-width:701px){.section{padding:34px 0}.section.tight{padding:22px 0}.product{padding:12px;gap:6px}'
                     '.product .pic{height:150px}.product h3{font-size:15px}.product .price{font-size:21px}.tile img{height:110px}}')
    if d.get('price') == 'accent':
        extra.append('.product .price{color:var(--accent)}')
    if d.get('btn_case') == 'uppercase':
        extra.append('.btn{letter-spacing:.06em;font-size:13px}')
    if d.get('logo') == 'caps':
        extra.append('.logo{text-transform:uppercase;letter-spacing:.04em}')
    elif d.get('logo') == 'serif':
        extra.append('.logo{font-family:var(--head-font);font-weight:700;letter-spacing:-.02em}')
    if d.get('cards') == 'bold':
        extra.append('.product,.card{border-width:2px}.btn{border:2px solid var(--ink)}')
    if bg != '#ffffff':
        extra.append('.trust{background:var(--page)}')
    if d.get('premium'):
        extra.append(premium_css(d, v, p, header))
    return css + ''.join(extra) + d.get('css', '')

def premium_css(d, v, p, header):
    """Premium designs (18 Dec 2026): a richer layer on the same storefront. Motion, glass, glow and display type only;
    every colour still comes from the design variables, so shop branding recolours it too, and reduced-motion is honoured."""
    second = d['second']
    css = [
        # Glow shapes behind the hero content.
        '.hero{position:relative;isolation:isolate}.hero:before,.hero:after{content:"";position:absolute;border-radius:50%%;pointer-events:none;'
        'z-index:-1;filter:blur(64px);opacity:.55}.hero:before{width:440px;height:440px;top:-150px;right:-90px;background:%s}'
        '.hero:after{width:340px;height:340px;bottom:-170px;left:6%%;background:%s}'
        '@media(max-width:700px){.hero:before{width:240px;height:240px;top:-90px;right:-70px}.hero:after{display:none}}' % (p, second),
        # Gradient buttons that lift, cards that rise and zoom their picture.
        '.btn:not(.dark):not(.outline):not(.light){background:linear-gradient(135deg,var(--green),var(--accent));box-shadow:0 6px 16px %s38}' % p,
        '.btn{transition:transform .18s ease,box-shadow .18s ease}.btn:hover{transform:translateY(-1px)}',
        '.product,.card,.tile{transition:transform .22s ease,box-shadow .22s ease,border-color .22s ease}',
        '@media(hover:hover){.product:hover{transform:translateY(-4px);box-shadow:0 18px 40px rgba(15,23,42,.13);border-color:var(--green)}'
        '.product .pic{transition:transform .35s ease}.product:hover .pic{transform:scale(1.045)}.tile:hover{transform:translateY(-3px)}}',
        # Accent rule under section headings and a gradient edge on the footer.
        '.sectionhead h2:after{content:"";display:block;width:64px;height:4px;border-radius:4px;margin-top:10px;'
        'background:linear-gradient(90deg,var(--green),%s)}' % second,
        '.footer{border-top:4px solid var(--green);border-image:linear-gradient(90deg,var(--green),%s) 1}' % second,
        '.pill{background:linear-gradient(135deg,var(--soft),#fff);border:1px solid var(--line)}',
    ]
    style = d['style']
    if style == 'glass':
        bgc = v['--header-bg'] if v['--header-bg'].startswith('#') else '#ffffff'
        css.append('.header{background:%scc;-webkit-backdrop-filter:saturate(1.6) blur(14px);backdrop-filter:saturate(1.6) blur(14px);'
                   'box-shadow:0 1px 0 rgba(255,255,255,.4),0 8px 24px rgba(15,23,42,.08)}' % bgc)
        css.append('@media(min-width:701px){.hero .searchwrap,.hero .searchbar{background:rgba(255,255,255,.72);'
                   '-webkit-backdrop-filter:blur(10px);backdrop-filter:blur(10px)}}')
    elif style == 'aurora':
        css.append('.hero{background:linear-gradient(120deg,%s,%s,%s,%s);background-size:300%% 300%%;animation:raAurora 18s ease infinite}'
                   '@keyframes raAurora{0%%{background-position:0%% 50%%}50%%{background-position:100%% 50%%}100%%{background-position:0%% 50%%}}'
                   % (mix(p, '#ffffff', .86), mix(second, '#ffffff', .82), mix(p, '#ffffff', .74), mix(p, '#ffffff', .86)))
    elif style == 'editorial':
        css.append('@media(min-width:701px){.hero h1{font-size:clamp(46px,5.2vw,74px);line-height:1.02;letter-spacing:-.035em}'
                   '.section+.section{border-top:1px solid var(--line)}.sectionhead h2{font-size:34px}}')
        css.append('.hero h1 em,.hero h1 i{font-style:italic;color:var(--accent)}')
    elif style == 'luxe':
        css.append('.hero{background:radial-gradient(1100px 420px at 78%% 10%%,%s55,transparent 60%%),%s}' % (second, v['--hero-bg']))
        css.append('.topstrip{letter-spacing:.08em;text-transform:uppercase;font-size:12px}'
                   '.logo b{background:linear-gradient(90deg,%s,%s);-webkit-background-clip:text;background-clip:text;color:transparent}'
                   % (mix(second, '#ffffff', .2), second))
    css.append('@media(prefers-reduced-motion:reduce){.hero{animation:none}.btn,.product,.card,.tile,.product .pic{transition:none}'
               '.product:hover,.tile:hover,.btn:hover,.product:hover .pic{transform:none}}')
    return ''.join(css)

R, TP, TD, AO = (['retail_repair', 'retail_website'], ['trade_parts', 'trade_website'], ['trade_devices', 'trade_website'],
                 ['accessories_only', 'retail_website'])
# Combined shops (18 Dec 2026): accessories with parts, accessories with devices, and all-in-one.
AP, AD, AIO = (['accessories_parts', 'retail_website'], ['accessories_devices', 'retail_website'], ['all_in_one', 'retail_website'])

DESIGNS = [
    # ---- 10 retail repair ----
    dict(slug='fixpoint-fresh', name='Fixpoint Fresh', cat='retail', f=R, primary='#0f766e', font='system', hero='gradient', cards='shadow',
         trust='cards', section_mark='bar', desc='Clean teal design with soft cards and a bright repair search up front. Suits a busy high-street repair shop.'),
    dict(slug='clinic-blue', name='Clinic Blue', cat='retail', f=R, primary='#1d4ed8', font='humanist', hero='tint', cards='outline', radius='10px',
         btn_radius='10px', nav='underline', section_mark='side', strip='brand', desc='Calm, clinical blue with crisp outlines. Reassuring for customers booking a repair.'),
    dict(slug='midnight-repair', name='Midnight Repair', cat='retail', f=R, primary='#7c3aed', font='geometric', header='dark', nav='dark',
         hero='dark', cards='lift', footer='dark', dark='#160f2e', section_mark='bar', layout=['hero-tall'],
         desc='Dark header and hero with violet highlights for a premium evening-shop feel. Content stays light and easy to read.'),
    dict(slug='urban-fix', name='Urban Fix', cat='retail', f=R, primary='#b91c1c', font='condensed', weight=900, case='uppercase', track='0',
         btn_case='uppercase', radius='4px', btn_radius='4px', cards='bold', hero='plain', strip='ink', logo='caps', section_mark='caps',
         desc='Bold red with square corners and strong uppercase headings. A confident street-level repair brand.'),
    dict(slug='friendly-local', name='Friendly Local', cat='retail', f=R, primary='#c2410c', font='rounded', head='serif', weight=700,
         bg='#fffaf3', tint='#fdebd8', hero='split', cards='shadow', radius='22px', footer='light', trust='cards', logo='serif',
         desc='Warm cream and orange with rounded cards and serif headings. Feels like the friendly repair shop round the corner.'),
    dict(slug='tech-lab', name='Tech Lab', cat='retail', f=R, primary='#0e7490', font='system', head='mono', weight=700, track='-.01em',
         header='dark', nav='dark', hero='dots', cards='outline', radius='8px', btn_radius='8px', section_mark='side', layout=['hero-reverse'],
         desc='Workshop-style design with monospace headings and a dotted grid. For repair labs that like to show their expertise.'),
    dict(slug='green-planet', name='Green Planet', cat='retail', f=R, primary='#15803d', font='humanist', hero='gradient', cards='lift',
         radius='20px', bg='#f8fbf6', footer='brand', trust='brand', section_mark='bar',
         desc='Natural greens with soft curves for repair-not-replace shops that put sustainability first.'),
    dict(slug='premium-care', name='Premium Care', cat='retail', f=R, primary='#92400e', font='system', head='didone', weight=600, track='0',
         header='light', nav='tint', hero='plain', cards='outline', radius='2px', btn_radius='2px', btn_case='uppercase', footer='ink',
         logo='serif', layout=['hero-centered'], desc='Refined bronze and serif headings with fine lines. For high-end repair and device care.'),
    dict(slug='quick-fix-express', name='Quick Fix Express', cat='retail', f=R, primary='#be185d', font='geometric', weight=900,
         hero='brand', cards='shadow', radius='18px', strip='brand', nav='pills', trust='cards', layout=['hero-short'],
         desc='Energetic magenta with a bold hero and pill navigation. For while-you-wait repair counters.'),
    dict(slug='neighbourhood-classic', name='Neighbourhood Classic', cat='retail', f=R, primary='#1e3a8a', font='classic', head='serif',
         weight=700, hero='tint', cards='outline', radius='6px', btn_radius='6px', footer='ink', logo='serif', section_mark='bar',
         desc='Traditional navy with serif headings and tidy bordered cards. A trusted local shop look.'),
    # ---- 5 trade parts & accessories ----
    dict(slug='parts-depot', name='Parts Depot', cat='trade', f=TP, primary='#1e40af', font='system', header='light', nav='dark',
         hero='plain', cards='outline', radius='6px', btn_radius='6px', density='compact', price='accent', section_mark='side',
         layout=['hero-short', 'nav-left'], desc='Dense, square parts catalogue with a dark category bar. Built for trade buyers who order by part.'),
    dict(slug='wholesale-grid', name='Wholesale Grid', cat='trade', f=TP, primary='#9a3412', font='condensed', weight=800, header='dark',
         nav='dark', hero='dark', cards='flat', radius='4px', btn_radius='4px', btn_case='uppercase', density='compact', logo='caps',
         section_mark='caps', layout=['hero-short'], desc='Rust and charcoal wholesale look with flat tiles and compact rows for quick bulk ordering.'),
    dict(slug='component-pro', name='Component Pro', cat='trade', f=TP, primary='#4338ca', font='system', head='mono', weight=700,
         header='brand', nav='tint', hero='tint', cards='outline', radius='8px', btn_radius='8px', density='compact', price='accent',
         layout=['hero-short'], desc='Indigo header with monospace headings and an exact, technical feel for screens, batteries and parts.'),
    dict(slug='trade-counter', name='Trade Counter', cat='trade', f=TP, primary='#166534', font='humanist', hero='split', cards='lift',
         radius='10px', btn_radius='10px', density='compact', trust='cards', footer='ink', section_mark='bar', layout=['nav-left'],
         desc='Green trade counter with clear sections and quick-add product cards. Suits repair shops buying parts weekly.'),
    dict(slug='bulk-supply', name='Bulk Supply', cat='trade', f=TP, primary='#0369a1', font='classic', weight=800, header='light',
         nav='brand', strip='ink', hero='plain', cards='outline', radius='3px', btn_radius='3px', density='compact', price='accent',
         layout=['hero-short', 'hero-centered'], desc='Blue, very compact, plenty of products per screen. For high-volume parts and accessories suppliers.'),
    # ---- 5 trade devices & accessories ----
    dict(slug='device-exchange', name='Device Exchange', cat='trade', f=TD, primary='#6d28d9', font='geometric', hero='gradient',
         cards='shadow', radius='18px', nav='pills', trust='cards', price='accent', section_mark='bar',
         desc='Violet design with roomy device cards for trade buyers of phones, tablets and accessories.'),
    dict(slug='refurb-market', name='Refurb Market', cat='trade', f=TD, primary='#047857', font='rounded', hero='dots', cards='lift',
         radius='20px', footer='brand', trust='brand', density='compact', layout=['hero-reverse'],
         desc='Fresh emerald look for refurbished device stock, graded and ready to ship.'),
    dict(slug='b2b-handsets', name='B2B Handsets', cat='trade', f=TD, primary='#111827', font='system', weight=700, header='light',
         nav='underline', hero='plain', cards='outline', radius='0px', btn_radius='0px', btn_case='uppercase', footer='ink', strip='ink',
         logo='caps', density='compact', layout=['hero-centered', 'hero-short'],
         desc='Minimal black and white with sharp edges. Lets the handsets and prices speak for themselves.'),
    dict(slug='stock-hub', name='Stock Hub', cat='trade', f=TD, primary='#b45309', font='condensed', weight=800, header='dark', nav='brand',
         hero='dark', cards='flat', radius='6px', btn_radius='6px', density='compact', price='accent', section_mark='side',
         desc='Amber on charcoal with condensed type. Built for fast-moving trade device stock.'),
    dict(slug='wholesale-devices', name='Wholesale Devices', cat='trade', f=TD, primary='#1d4ed8', font='humanist', header='light',
         nav='dark', hero='brand', cards='shadow', radius='12px', btn_radius='12px', trust='cards', density='compact', layout=['hero-tall'],
         desc='Strong blue hero and clean device grid for wholesale phone and tablet sellers.'),
    # ---- 5 accessories only ----
    dict(slug='case-studio', name='Case Studio', cat='retail', f=AO, primary='#be123c', font='rounded', weight=900, tint='#ffe4ea',
         hero='tint', cards='shadow', radius='26px', nav='pills', trust='cards', section_mark='bar', layout=['hero-reverse'],
         desc='Playful pink and big rounded cards for phone cases, screen protectors and gifts.'),
    dict(slug='charge-corner', name='Charge Corner', cat='retail', f=AO, primary='#4f46e5', font='geometric', hero='brand', cards='lift',
         radius='16px', strip='brand', footer='dark', dark='#14123a', price='accent', layout=['hero-short'],
         desc='Electric indigo for chargers, cables and power banks, with a bold promotional hero.'),
    dict(slug='gadget-boutique', name='Gadget Boutique', cat='retail', f=AO, primary='#57534e', font='system', head='didone', weight=600,
         track='0', bg='#faf8f5', tint='#efe9e1', hero='plain', cards='flat', radius='4px', btn_radius='999px', footer='light', logo='serif',
         layout=['hero-centered'], desc='Quiet boutique look in stone and ivory with elegant headings. For premium accessories.'),
    dict(slug='cable-co', name='Cable Co', cat='retail', f=AO, primary='#0f172a', font='mono', weight=700, track='-.01em', hero='dots',
         cards='outline', radius='6px', btn_radius='6px', footer='ink', strip='ink', section_mark='side', density='compact',
         desc='Minimal monochrome with monospace type and fine outlines. For no-nonsense cables and adapters.'),
    dict(slug='pocket-style', name='Pocket Style', cat='retail', f=AO, primary='#0d9488', font='rounded', weight=800, hero='split',
         cards='shadow', radius='22px', nav='pills', trust='brand', footer='brand', layout=['hero-tall'],
         desc='Bright teal with soft pills and rounded cards for everyday phone accessories.'),
    # ---- 2 accessories & parts ----
    dict(slug='fix-and-kit', name='Fix & Kit', cat='retail', f=AP, primary='#3f6212', font='system', head='mono', weight=700, track='-.01em',
         header='dark', nav='dark', dark='#1a2410', hero='split', cards='outline', radius='8px', btn_radius='8px', density='compact',
         price='accent', section_mark='side', layout=['nav-left'],
         desc='Olive and charcoal with a workshop feel. Accessories for walk-in customers and a trade Parts page for repairers.'),
    dict(slug='spare-and-case', name='Spare & Case', cat='retail', f=AP, primary='#c2410c', font='rounded', weight=800, tint='#ffeadf',
         hero='tint', cards='shadow', radius='20px', nav='pills', trust='cards', footer='ink', section_mark='bar', layout=['hero-reverse'],
         desc='Warm coral with rounded cards. Cases and chargers up front, with replacement parts for trade buyers alongside.'),
    # ---- 2 accessories & devices ----
    dict(slug='phone-and-more', name='Phone & More', cat='retail', f=AD, primary='#1d4ed8', font='geometric', hero='brand', cards='shadow',
         radius='18px', nav='pills', strip='brand', trust='cards', price='accent', layout=['hero-tall'],
         desc='Confident blue with a bold hero for shops selling new and refurbished phones with the accessories to match.'),
    dict(slug='handset-house', name='Handset House', cat='retail', f=AD, primary='#0f766e', font='system', head='serif', weight=700,
         bg='#f7faf9', hero='plain', cards='lift', radius='10px', btn_radius='10px', footer='brand', logo='serif', section_mark='bar',
         layout=['hero-centered'], desc='Calm teal with serif headings and roomy device cards. A trusted place to buy a phone and its case.'),
    # ---- 2 all-in-one: devices, accessories and parts ----
    dict(slug='tech-superstore', name='Tech Superstore', cat='retail', f=AIO, primary='#b91c1c', font='condensed', weight=900, case='uppercase',
         track='0', header='dark', nav='brand', dark='#1c1414', hero='dark', cards='flat', radius='6px', btn_radius='6px', btn_case='uppercase',
         density='compact', price='accent', logo='caps', section_mark='caps',
         desc='Big-store red and charcoal with compact grids. Devices, accessories and a trade Parts page under one roof.'),
    dict(slug='one-stop-mobile', name='One Stop Mobile', cat='retail', f=AIO, primary='#6d28d9', font='humanist', hero='gradient',
         cards='lift', radius='16px', nav='pills', trust='brand', footer='dark', dark='#1b1036', section_mark='bar',
         desc='Friendly violet with soft cards and clear sections, so customers find phones, accessories and parts easily.'),
    # ---- 9 premium (paid section; Super Admin sets each price, none is sold until it has one) ----
    dict(slug='aurora-repair', name='Aurora Repair', cat='retail', f=R, premium=True, style='aurora', primary='#7c3aed', second='#06b6d4',
         font='geometric', weight=900, cards='shadow', radius='22px', nav='pills', trust='cards', layout=['hero-tall'],
         desc='Premium. A slowly shifting violet-to-aqua hero, glowing shapes and cards that lift as you browse. A standout repair brand.'),
    dict(slug='glasshouse', name='Glasshouse', cat='retail', f=R, premium=True, style='glass', primary='#0e7490', second='#22c55e',
         font='system', hero='dots', cards='lift', radius='18px', trust='cards', footer='dark', dark='#082f38', layout=['hero-reverse'],
         desc='Premium. Frosted-glass header and search over a soft glow, with crisp teal cards. Modern and calm for a busy repair counter.'),
    dict(slug='noir-gold', name='Noir & Gold', cat='retail', f=R, premium=True, style='luxe', primary='#a16207', second='#facc15',
         font='system', head='didone', weight=600, track='0', header='dark', nav='dark', hero='dark', dark='#0c0a09', strip='ink',
         footer='dark', cards='outline', radius='2px', btn_radius='2px', btn_case='uppercase', logo='serif', layout=['hero-centered', 'hero-tall'],
         desc='Premium. Black and gold with elegant serif headings and a spotlight hero. For high-end repair and device care.'),
    dict(slug='editorial-fix', name='Editorial Fix', cat='retail', f=R, premium=True, style='editorial', primary='#be123c', second='#f59e0b',
         font='humanist', head='serif', weight=700, bg='#fffcf8', tint='#fde8ec', hero='plain', cards='flat', radius='4px', btn_radius='999px',
         footer='ink', logo='serif', layout=['hero-short'],
         desc='Premium. Magazine-style headlines, fine rules between sections and a warm ivory page. Repair with personality.'),
    dict(slug='flagship-store', name='Flagship Store', cat='retail', f=AIO, premium=True, style='glass', primary='#2563eb', second='#9333ea',
         font='geometric', weight=800, hero='brand', cards='shadow', radius='16px', nav='pills', strip='brand', density='compact',
         price='accent', layout=['hero-tall'],
         desc='Premium. A flagship look for shops selling devices, accessories and parts together: glass header, bold blue hero and quick grids.'),
    dict(slug='pulse-mobile', name='Pulse Mobile', cat='retail', f=AD, premium=True, style='aurora', primary='#db2777', second='#8b5cf6',
         font='rounded', weight=900, cards='shadow', radius='24px', nav='pills', trust='brand', footer='dark', dark='#1e0b24',
         desc='Premium. Pink-to-violet moving hero and big rounded cards for shops selling phones with the accessories to match.'),
    dict(slug='atelier', name='Atelier', cat='retail', f=AO, premium=True, style='editorial', primary='#57534e', second='#d4a373',
         font='system', head='didone', weight=600, track='0', bg='#faf7f2', tint='#efe7dc', hero='plain', cards='flat', radius='0px',
         btn_radius='0px', btn_case='uppercase', footer='light', logo='serif', layout=['hero-centered'],
         desc='Premium. Gallery-like accessories boutique with large display type, ivory and sand tones, and square edges.'),
    dict(slug='prime-devices', name='Prime Devices', cat='trade', f=TD, premium=True, style='glass', primary='#0f766e', second='#0ea5e9',
         font='system', weight=800, header='light', nav='dark', hero='gradient', cards='lift', radius='12px', btn_radius='12px',
         density='compact', price='accent', trust='cards', layout=['hero-short'],
         desc='Premium. Trade device catalogue with a glass header, glowing hero and fast compact grids for wholesale buyers.'),
    dict(slug='parts-pro-elite', name='Parts Pro Elite', cat='trade', f=TP, premium=True, style='luxe', primary='#1e40af', second='#f97316',
         font='system', head='mono', weight=700, track='-.01em', header='dark', nav='dark', hero='dark', dark='#0b1020', cards='outline',
         radius='8px', btn_radius='8px', density='compact', price='accent', strip='ink', layout=['hero-short', 'nav-left'],
         desc='Premium. Midnight blue with orange highlights and monospace headings. A precise, high-end parts supplier catalogue.'),
]

def main():
    assert len(DESIGNS) == 40, len(DESIGNS)
    assert sum(1 for d in DESIGNS if d.get('premium')) == 9
    counts = {}
    for d in DESIGNS:
        key = d['f'][0]
        counts[key] = counts.get(key, 0) + 1
    assert counts == {'retail_repair': 14, 'trade_parts': 6, 'trade_devices': 6, 'accessories_only': 6,
                      'accessories_parts': 2, 'accessories_devices': 3, 'all_in_one': 3}, counts
    base = open(os.path.join(os.path.dirname(__file__), 'skin-base.css')).read()
    with open(os.path.join(ROOT, '_skin-base.css'), 'w') as fh:
        fh.write('/* Generated from tools/storefront-themes/skin-base.css. Shared by every skinned design. */\n' + base)
    for d in DESIGNS:
        out = os.path.join(ROOT, d['slug'], '1.0.0')
        os.makedirs(out, exist_ok=True)
        with open(os.path.join(out, 'skin.css'), 'w') as fh:
            fh.write('/* ' + d['name'] + ' (generated by tools/storefront-themes/generate_skins.py) */\n' + skin(d) + '\n')
        m = {'slug': d['slug'], 'name': d['name'], 'description': d['desc'], 'category': d['cat'], 'version': '1.0.0',
             'contract': 'ra-storefront-v1', 'template': 'core:dedicated-shop', 'skin': 'skin.css', 'status': 'ready',
             'source': 'Repair Access Theme Store design (approved brief 16 Dec 2026), on the approved storefront',
             'filters': d['f'], 'branding': {'primary': '--green', 'dark': '--accent', 'tint': '--soft'}}
        if d.get('premium'):
            m['tier'] = 'premium'   # paid section; no design is sold until Super Admin sets its price
        for k, f in (('thumbnail', 'thumb-desktop.jpg'), ('thumbnail_mobile', 'thumb-mobile.jpg')):
            if os.path.exists(os.path.join(out, f)):
                m[k] = f
        with open(os.path.join(out, 'manifest.json'), 'w') as fh:
            fh.write(json.dumps(m, indent=2) + '\n')
    print('Wrote', len(DESIGNS), 'designs')

if __name__ == '__main__':
    main()
