#!/usr/bin/env python3
"""Bundle the shared SPT preview engine with one theme into a single HTML file.

Usage: python3 build.py [--live | --site] [slug ...]      (no slug = every folder in themes/)
Output: dist/<slug>.html, or with --live dist/live/<slug>.html for the SPT test websites (testweb2-6): those load
spt-live.php from the same folder first, which gives the real SPT catalogue and the admin's section switches.
--site makes dist/site/<slug>.html: the same live build without the test banner, the design-pick bar or noindex,
for sptmanchester.co.uk itself. The POS "Use this design" step copies it there (testweb/spt-apply.php).
"""
import json
import os
import sys

ROOT = os.path.dirname(os.path.abspath(__file__))
ENGINE = os.path.join(ROOT, 'engine')
THEMES = os.path.join(ROOT, 'themes')
DIST = os.path.join(ROOT, 'dist')


def read(*p):
    with open(os.path.join(*p), encoding='utf-8') as f:
        return f.read()


POS_WEBSITE = 'https://pos.sptmanchester.co.uk/pos/app-management/spt/website'


def build(slug, mode='preview'):
    live = mode in ('live', 'site')
    tdir = os.path.join(THEMES, slug)
    meta = json.loads(read(tdir, 'theme.json'))
    fonts = meta.get('fonts', '')
    font_link = f'<link rel="preconnect" href="https://fonts.googleapis.com">\n  <link rel="stylesheet" href="{fonts}">' if fonts else ''
    css = read(ENGINE, 'css', 'styles.css') + '\n/* ===== theme: ' + slug + ' ===== */\n' + read(tdir, 'theme.css')
    js = '\n'.join([
        read(ENGINE, 'js', 'data.js'),
        read(ENGINE, 'js', 'api.js'),
        read(tdir, 'theme.js'),
        read(ENGINE, 'js', 'app.js'),
    ]).replace('</script', '<\\/script')
    live_tag = ''
    if live:
        foot = 'Test website · live SPT catalogue · not the live site' if mode == 'live' else '© SPT Smart Part Traders · Manchester'
        js = js.replace('Private preview build · sample data · not the live site', foot)
        js = js.replace('sample data', 'live catalogue')
        live_tag = '<script src="spt-live.php"></script>'
    if mode == 'site':
        title = '<title>SPT Smart Part Traders · Trade phone parts, Manchester</title>\n  <meta name="description" content="Exact-fit phone and tablet repair parts for UK repair shops, from SPT Smart Part Traders in Manchester.">'
        pick = ''
    else:
        title = f"<title>SPT Manchester · {meta['name']} design ({'test website' if live else 'preview'})</title>\n  <meta name=\"robots\" content=\"noindex, nofollow\">"
        href = f' data-href="{POS_WEBSITE}?use={slug}"' if live else ''
        pick = (f'<div id="design-pick" class="design-pick" data-theme-slug="{slug}"><div class="wrap"><span>You\'re looking at the <b>{meta["name"]}</b> design for SPT Manchester</span>'
                f'<button type="button" class="dp-btn" data-pick-design="{slug}"{href}>Use this design on sptmanchester.co.uk</button></div></div>\n')
    html = f"""<!doctype html>
<html lang="en-GB">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  {title}
  {font_link}
  {live_tag}
  <style>
{css}
  </style>
</head>
<body data-dept="parts">
  <a class="skip" href="#view">Skip to content</a>
  {pick}  <header id="site-header"></header>
  <main id="view" tabindex="-1"></main>
  <footer id="site-footer"></footer>
  <div id="preview-panel"></div>
  <div id="toasts" aria-live="polite"></div>
  <script>
{js}
  </script>
</body>
</html>
"""
    dist = os.path.join(DIST, mode) if live else DIST
    os.makedirs(dist, exist_ok=True)
    out = os.path.join(dist, slug + '.html')
    with open(out, 'w', encoding='utf-8') as f:
        f.write(html)
    print(f'{out} {len(html) // 1024} KB')


if __name__ == '__main__':
    args = sys.argv[1:]
    mode = 'site' if '--site' in args else 'live' if '--live' in args else 'preview'
    args = [a for a in args if a not in ('--live', '--site')]
    slugs = args or sorted(d for d in os.listdir(THEMES) if os.path.isdir(os.path.join(THEMES, d)))
    for s in slugs:
        build(s, mode)
