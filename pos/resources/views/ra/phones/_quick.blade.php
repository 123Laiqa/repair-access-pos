<style>.ph-quick{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px}.ph-quick a{padding:8px 13px;border:1px solid var(--stroke);border-radius:999px;background:#fff;color:var(--ink);font-weight:700;font-size:13px;min-height:40px;display:inline-flex;align-items:center;gap:7px;text-decoration:none}.ph-quick a:hover{border-color:var(--brand)}.ph-quick svg{width:16px;height:16px;fill:none;stroke:var(--brand);stroke-width:2;stroke-linecap:round;stroke-linejoin:round}@media(max-width:700px){.ph-quick{flex-wrap:nowrap;overflow-x:auto;padding-bottom:4px}.ph-quick a{white-space:nowrap;min-height:44px}}@media print{.ph-quick{display:none}}</style>
<nav class="ph-quick" aria-label="Quick links">
<a href="{{ route('ra.phones.sale') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h2l2 10h9l2-7H7M9 20h.01M16 20h.01"/></svg>New sale</a>
<a href="{{ route('ra.phones.return', 'customer') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 7 4 12l5 5M4 12h10a5 5 0 0 1 5 5v1"/></svg>Take returns</a>
<a href="{{ route('ra.sell.index') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v18H7zM12 7v6M9.5 11l2.5 2.5 2.5-2.5"/></svg>Buy a phone</a>
<a href="{{ route('ra.fast_repair') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 6a4 4 0 0 0 4 5l-8 8-3-3 8-8a4 4 0 0 1-1-2zM12 5v14"/></svg>New repair</a>
<a href="{{ route('ra.accounts') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 7a4 4 0 0 0-7 3c0 4 1 6-2 9h10M6 13h7"/></svg>Take payment</a>
</nav>
