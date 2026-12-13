"""Turns the built PhoneLabs V3 storefront (output of build.py) into a merchant-free
storefront theme for the POS theme gallery (contract ra-storefront-v1).

    python3 build.py  <V3 design html> pl-live.js <built.html>
    python3 build-theme.py <built.html> ../../pos/resources/storefront-themes/phonelabs-v3/1.0.0/index.html

Removes the PhoneLabs logo, workshop photo, town and shop names; the shop's own
name comes from the POS (__RA_TITLE_HTML__ / MERCHANT_COPY). Every replacement
must match exactly, so a changed design fails loudly instead of leaking details.
"""
import hashlib
import re
import sys

src, out = sys.argv[1:3]
h = open(src, encoding='utf-8').read()


def rep(old, new, count=1):
    global h
    n = h.count(old)
    assert n == count, (n, old[:90])
    h = h.replace(old, new)


def sub(pattern, new, count=1):
    global h
    h, n = re.subn(pattern, new, h, flags=re.S)
    assert n == count, (n, pattern[:90])


# Contract: title, CSRF meta, nonce on the script, merchant copy for the script.
rep('<title>PhoneLabs — Premium storefront V3</title>',
    '<title>__RA_TITLE_HTML__</title><meta name="csrf-token" content="__RA_TOKEN_HTML__">')
rep('<script>', '<script nonce="__RA_NONCE__">\nconst MERCHANT_COPY=__RA_COPY_JSON__;\nconst RA_SHOP_NAME=(MERCHANT_COPY.profile&&MERCHANT_COPY.profile.name)||\'Our shop\';')

# Logos (embedded merchant images) become the shop name as text.
sub(r'<img class="logo" src="data:image/png;base64,[A-Za-z0-9+/=]+" alt="PhoneLabs">',
    '<span class="logo logotext">__RA_TITLE_HTML__</span>')
sub(r'<img class="flogo" src="data:image/png;base64,[A-Za-z0-9+/=]+" alt="PhoneLabs">',
    '<span class="flogo logotext">__RA_TITLE_HTML__</span>')
rep('aria-label="PhoneLabs home"', 'aria-label="Home"')
rep('</style></head>', '.logotext{width:auto;height:auto;font-weight:800;font-size:22px;letter-spacing:-.02em;color:var(--ink);text-decoration:none;white-space:nowrap;max-width:46vw;overflow:hidden;text-overflow:ellipsis}'
    '.flogo.logotext{display:inline-block;padding:8px 14px;font-size:18px}</style></head>')

# Workshop photo: dropped; heroes fall back to the illustrated art.
sub(r"const photo='data:image/webp;base64,[A-Za-z0-9+/=]+'", "const photo=''")
rep("${h.photo?'':'artmode'}", "${(h.photo&&photo)?'':'artmode'}")
rep('${h.photo?`<img class="workshop" src="${photo}" alt="PhoneLabs workshop image from supplied assets">`',
    '${(h.photo&&photo)?`<img class="workshop" src="${photo}" alt="">`')
rep('<div class="local"><img src="${photo}" alt="Supplied workshop image" loading="lazy">',
    '<div class="local"><div class="hero-art">${van()}</div>')

# Town and shop names in copy.
rep('<span>Everything tech. Right here in Burnley.</span>', '<span>Repairs, devices and accessories from your local shop.</span>')
rep('<h2>Real people.<br>Right here in Burnley.</h2>', '<h2>Real people.<br>Right here, near you.</h2>')
rep('aria-label="Illustrative PhoneLabs mobile repair van"', 'aria-label="Illustrative mobile repair van"')
rep('font-size="28">Phone<tspan fill="#008ca5">Labs</tspan></text>', 'font-size="28">Device<tspan fill="#008ca5">Care</tspan></text>')
rep('<h3>Explore PhoneLabs</h3>', '<h3>Explore devices</h3>')
rep('<h4>PhoneLabs</h4>', '<h4>__RA_TITLE_HTML__</h4>')
rep('<span>© 2026 PhoneLabs · United Kingdom · GBP £</span>', '<span>© __RA_TITLE_HTML__ · United Kingdom · GBP £</span>')
rep("branch:'PhoneLabs — Burnley'", 'branch:RA_SHOP_NAME')
rep("${i===0?'PhoneLabs — Burnley':", '${i===0?esc(booking.branch):')
rep('<h2>Thanks for choosing PhoneLabs.</h2>', '<h2>Thanks for choosing ${esc(RA_SHOP_NAME)}.</h2>')
rep('// ---- PhoneLabs V3 live layer:', '// ---- Live layer:')

# Inline handlers are blocked by the storefront CSP (script nonce only).
rep(""" onclick="location.hash='#/'\"""", ' data-plhome')
rep('PL.boot();', "PL.boot();document.querySelectorAll('[data-plhome]').forEach(b=>b.addEventListener('click',()=>{location.hash='#/'}));")

# Safety net: nothing merchant-specific or external may remain.
left = re.findall(r'(?i)phone ?labs|burnley|data:image/(?:png|jpe?g|webp)|<iframe|https?://(?!www\.w3\.org)', h)
assert not left, left
assert not re.search(r'\son[a-z]+="', h), 'inline event handler'
assert h.count('<script') == 1 and '__RA_NONCE__' in h and '__RA_COPY_JSON__' in h

open(out, 'w', encoding='utf-8').write(h)
print('ok', len(h), hashlib.sha256(h.encode()).hexdigest())
