{{-- Eva inside the Repair Agent chat window: the same screen in a small frame, so nothing extra loads until it is opened. --}}
<!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Talk to Eva</title>
<style>*{box-sizing:border-box}body{margin:0;padding:10px 14px;background:#fff;color:#111827;font:14px/1.4 Inter,system-ui,-apple-system,"Segoe UI",Arial,sans-serif}p{margin:6px 0}.muted{color:#5b6472}.tiny{font-size:12px}
.btn{border:0;border-radius:12px;background:#1668d6;color:#fff;font:700 16px/1 inherit;font-family:inherit;padding:12px 16px;cursor:pointer}.btn:disabled{opacity:.55;cursor:not-allowed}.btn:focus-visible{outline:3px solid #111827;outline-offset:2px}</style></head>
<body class="eva-window">
@include('ra.eva._talk')
<style>.eva-window .eva h1{display:none}.eva-window .eva-how{margin-top:6px}.eva-window .eva-face{width:64px;height:64px;margin:12px auto 8px}.eva-window .eva-face svg{width:30px;height:30px}.eva-window .eva-limits{grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}.eva-window .eva-limits>div{padding:8px 10px;font-size:13px}.eva-window #eva-go{width:100%}.eva-window #eva-words{max-height:none;margin-top:12px}@media(max-width:300px){.eva-window .eva-limits{grid-template-columns:1fr}}</style>
</body></html>
