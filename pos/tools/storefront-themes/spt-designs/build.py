#!/usr/bin/env python3
"""Bundle the shared SPT preview engine with one theme into a single HTML file.

Usage: python3 build.py [--live] [slug ...]      (no slug = every folder in themes/)
Output: dist/<slug>.html, or with --live dist/live/<slug>.html for the SPT test websites (testweb2-6): those load
spt-live.php from the same folder first, which gives the real SPT catalogue and the admin's section switches.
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


def build(slug, live=False):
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
        js = js.replace('Private preview build · sample data · not the live site', 'Test website · live SPT catalogue · not the live site')
        js = js.replace('sample data', 'live catalogue')
        live_tag = '<script src="spt-live.php"></script>'
    html = f"""<!doctype html>
<html lang="en-GB">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SPT Manchester · {meta['name']} design ({'test website' if live else 'preview'})</title>
  <meta name="robots" content="noindex, nofollow">
  {font_link}
  {live_tag}
  <style>
{css}
  </style>
</head>
<body data-dept="parts">
  <a class="skip" href="#view">Skip to content</a>
  <div id="design-pick" class="design-pick" data-theme-slug="{slug}"><div class="wrap"><span>You're looking at the <b>{meta['name']}</b> design for SPT Manchester</span><button type="button" class="dp-btn" data-pick-design="{slug}">Use this design on sptmanchester.co.uk</button></div></div>
  <header id="site-header"></header>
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
    dist = os.path.join(DIST, 'live') if live else DIST
    os.makedirs(dist, exist_ok=True)
    out = os.path.join(dist, slug + '.html')
    with open(out, 'w', encoding='utf-8') as f:
        f.write(html)
    print(f'{out} {len(html) // 1024} KB')


if __name__ == '__main__':
    args = sys.argv[1:]
    live = '--live' in args
    args = [a for a in args if a != '--live']
    slugs = args or sorted(d for d in os.listdir(THEMES) if os.path.isdir(os.path.join(THEMES, d)))
    for s in slugs:
        build(s, live)
