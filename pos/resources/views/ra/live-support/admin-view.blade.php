@extends('ra.layout')
@section('title', 'Live support · ' . $shop)
@section('topbar', 'Live support')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin · Live support</div><h1>{{ $shop }}</h1>
<p class="sub">Viewing {{ $sharer }}'s POS, view only. Typed values show as dots; sign-in, security and payment pages are hidden. Ends {{ \Illuminate\Support\Carbon::parse($s->expires_at)->format('H:i') }}.</p></div>
<div class="actions">@if($s->status === 'live')<form method="POST" action="{{ route('ra.admin.live_support.end', $s->id) }}">@csrf<button class="btn light" type="submit">End session</button></form>@endif</div></div>
<div class="card ls-viewer">
    <div class="ls-status" data-ls-status role="status">{{ $s->status === 'live' ? 'Connecting…' : 'This session has ended.' }}</div>
    <iframe title="Read-only copy of the shop's POS page" sandbox="" referrerpolicy="no-referrer" data-ls-frame src="about:blank"></iframe>
</div>
<div class="card"><h2>Session log</h2><p class="tiny">The log records who did what and when. Screen contents are never stored.</p><div class="table-wrap"><table><thead><tr><th>Time</th><th>Event</th><th>By</th></tr></thead><tbody>
@foreach($events as $e)<tr><td>{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('H:i:s') }}</td><td>{{ str_replace('_', ' ', ucfirst($e->kind)) }}@php($why = $e->details ? (json_decode($e->details, true)['reason'] ?? null) : null)@if($why) · {{ str_replace('_', ' ', $why) }}@endif</td><td>{{ ucfirst($e->actor_type) }}</td></tr>@endforeach
</tbody></table></div></div>
<style>
.ls-viewer{padding:0;overflow:hidden;margin-bottom:18px}
.ls-status{padding:10px 16px;border-bottom:1px solid #e6ebf1;font-size:14px;color:#475467;background:#f8fafc}
.ls-viewer iframe{display:block;width:100%;height:72vh;border:0;background:#fff}
</style>
@if($s->status === 'live')
<script>
(() => {
    const frame = document.querySelector('[data-ls-frame]'), status = document.querySelector('[data-ls-status]');
    const url = @json(route('ra.admin.live_support.frame', $s->id));
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const csp = "<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:\">";
    let shown = '', timer;
    async function poll() {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            const out = await res.json();
            if (out.state !== 'live') { status.textContent = 'This session has ended.'; frame.srcdoc = ''; clearInterval(timer); return; }
            const f = out.frame;
            if (!f) { status.textContent = 'Waiting for the shop to open a POS page…'; if (shown !== '') { frame.srcdoc = ''; shown = ''; } return; }
            const age = Math.round((Date.now() - Date.parse(f.at)) / 1000);
            if (f.hidden) {
                status.textContent = 'The shop is on a page that is hidden from support (' + (f.title || 'hidden') + ').';
                const doc = '<!doctype html><html><head><meta charset="utf-8">' + csp + '</head><body style="font:16px system-ui;display:grid;place-items:center;height:90vh;color:#475467">This page is hidden from support.</body></html>';
                if (shown !== doc) { frame.srcdoc = doc; shown = doc; }
                return;
            }
            status.textContent = 'Live · ' + (f.title ? f.title : 'POS page') + (age > 20 ? ' · last update ' + age + 's ago' : '');
            const doc = '<!doctype html><html><head>' + csp + '<title>' + esc(f.title || '') + '</title><style>' + f.css.replace(/<\/style/gi, '') + '</style><style>*{cursor:default!important}</style></head><body>' + f.html + '</body></html>';
            if (doc !== shown) { frame.srcdoc = doc; shown = doc; }
        } catch (e) { status.textContent = 'Connection lost. Retrying…'; }
    }
    poll();
    timer = setInterval(poll, 1500);
})();
</script>
@endif
@endsection
