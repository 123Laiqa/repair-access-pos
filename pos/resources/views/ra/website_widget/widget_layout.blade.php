<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>{{ $shop->name ?? 'Repair booking' }}</title>
<style>
:root{--accent:{{ $w->accent ?? '#1849a9' }}}
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:0;background:transparent;color:#1d2433;font-size:15px}
main{max-width:620px;margin:0 auto;padding:12px}.card{background:#fff;border:1px solid #e4e7ec;border-radius:12px;padding:16px}
.tabs{display:flex;gap:6px;margin-bottom:10px}.tabs a{flex:1;text-align:center;padding:10px;border-radius:8px;background:#eef0f3;color:#1d2433;text-decoration:none;font-weight:600}
.tabs a.on{background:var(--accent);color:#fff}label{display:block;font-weight:600;margin:10px 0 4px}
input,select,textarea{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cfd4dc;border-radius:8px;font:inherit}
.row{display:flex;gap:10px}.row>div{flex:1}.btn{border:0;border-radius:8px;padding:12px 18px;font-size:1rem;cursor:pointer;background:var(--accent);color:#fff;width:100%;margin-top:14px}
.err{background:#fef3f2;color:#b42318;border-radius:8px;padding:10px;margin-bottom:10px}.muted{color:#667085;font-size:.9rem}
.slots{display:flex;flex-wrap:wrap;gap:6px}.slots label{font-weight:400;margin:0;border:1px solid #cfd4dc;border-radius:8px;padding:8px 10px;cursor:pointer}
.slots input{width:auto;margin-right:4px}.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.check{display:flex;gap:8px;align-items:flex-start;font-weight:400}.check input{width:auto;margin-top:3px}
.status{display:inline-block;background:#e8f1ff;color:#1849a9;border-radius:999px;padding:4px 12px;font-weight:600}
</style></head><body><main>@yield('body')</main>
<script>
(function(){function h(){parent.postMessage({raWidgetHeight:document.documentElement.scrollHeight},'*');}
window.addEventListener('load',h);new ResizeObserver(h).observe(document.body);})();
</script>
@yield('scripts')
</body></html>
