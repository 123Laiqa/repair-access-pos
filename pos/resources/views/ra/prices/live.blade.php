@extends('ra.layout')
@section('title', 'Go live: '.$title)
@section('topbar', 'Prices')
@section('content')
@include('ra.prices._style')
<style>
.pl{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:26px;align-items:start}.pl section{background:#fff;border-radius:20px;box-shadow:0 8px 24px #1e447610;margin-bottom:16px;overflow:hidden}.pl section h2{font-size:16px;margin:0;padding:15px 22px;letter-spacing:0;border-bottom:1px solid #edf2f8;color:var(--d)}.pl .warn{border:1px solid #f0d48e}.pl .warn h2{background:#fff6dd;border-color:#f0e2b6}.pl .row{display:flex;gap:12px;align-items:center;padding:12px 22px;border-bottom:1px solid #edf2f8;flex-wrap:wrap}.pl .row:last-child{border:0}.pl .row div{flex:1;min-width:170px}.pl .row b{display:block;font-size:15.5px}.pl .row small{color:var(--m);font-size:14px}.pp .pl-b{border:0;background:#e8f2fd;color:#1162c0;border-radius:99px;min-height:44px;padding:0 20px;font-weight:650;display:inline-flex;align-items:center}
.pl .ok{background:#def5e6;color:#0b5a36;padding:20px 24px;font-size:17px;font-weight:600;display:flex;gap:14px;align-items:center}.pl .ok b{font-size:30px}.pl .ok.none{background:#eef2f7;color:var(--m)}.pl-site{background:#e6eef8;border-radius:20px;padding:20px;text-align:center}.pl-site h2{font-size:16px;margin:0 0 14px;color:var(--d)}.pl-ph{border:8px solid #122c49;border-radius:34px;background:#fff;padding:20px 16px 24px;text-align:left;min-height:400px}.pl-ph p{margin:0;font-size:13px;color:var(--m)}.pl-ph h3{margin:16px 0 2px;font-size:22px;letter-spacing:-.02em}.pl-ph li{display:flex;justify-content:space-between;gap:10px;padding:11px 0;border-bottom:1px solid #edf2f8;font-size:14.5px}.pl-ph ul{padding:0;margin:12px 0 18px;list-style:none}.pl-ph span{display:flex;justify-content:center;background:var(--b);color:#fff;border-radius:99px;padding:12px;font-weight:650;font-size:14.5px}
.pl-prog{height:10px;border-radius:9px;background:#dbe6f2;overflow:hidden;margin:18px 0}.pl-prog i{display:block;height:100%;width:0;background:var(--b);transition:width .2s}
@media(max-width:800px){.pl{grid-template-columns:1fr}.pl-top .pp-go{position:fixed;left:14px;right:14px;bottom:16px;z-index:900}.pl .row{padding:12px 16px}}
</style>
@php
    $own = $tab === 'accessories';
    $back = $own ? route('ra.prices.accessories') : route('ra.prices', ['tab' => $tab]);
    $fix = fn ($at) => route('ra.prices', ['tab' => $tab, 'model' => $at['d']]);
    $thing = ['repairs' => ['model ready', 'models ready'], 'buy' => ['phone model ready, with one in stock', 'phone models ready, all with one in stock'], 'sell' => ['device ready', 'devices ready'], 'accessories' => ['item ready, in stock', 'items ready, all in stock']][$tab];
@endphp
<div class="pp" id="pl">
<div class="pp-top pl-top"><a class="pl-b" href="{{ $back }}" style="background:#fff">‹ Back to prices</a><h1 data-ours>Go live: {{ $title }}</h1><div class="pp-end">@if($x['waiting'] || $x['fresh'] && $x['online'])<button type="button" class="pp-go" id="plGo" data-ours>Put {{ $title }} live</button>@endif</div></div>
@if($tab === 'buy')<div class="pp-line buy"><b>Buy</b> Customers are buying from you <span>They pay you these prices.</span></div>@endif
@if($tab === 'sell')<div class="pp-line sell"><b>Sell</b> Customers are selling to you <span>You pay them these prices.</span></div>@endif
<div class="pl"><div>
<section class="ok {{ $x['ready'] ? '' : 'none' }}"><b>{{ $x['ready'] }}</b> {{ $thing[$x['ready'] === 1 ? 0 : 1] }}</section>
@if(!$x['waiting'] && !($x['fresh'] && $x['online']))<section><div class="row"><div><b>Everything is live already</b><small>Change a price, then come back here.</small></div></div></section>
@else<p class="pp-hint" style="margin:0 2px 14px">{{ $x['waiting'] }} {{ $x['waiting'] === 1 ? 'price is' : 'prices are' }} waiting. Going live changes your till and your website together.</p>@endif
@if($x['odd'])<section class="warn"><h2 data-ours>{{ $x['odds'] === 1 ? 'Check this price first' : 'Check these '.$x['odds'].' prices first' }}</h2>
@foreach($x['odd'] as $o)<div class="row" data-at="{{ json_encode($o['at']) }}"><div><b>{{ $o['n'] }}</b><small>{{ $o['why'] }}</small></div><span class="pb"><input class="p" value="{{ \App\Services\Prices\RaPricePage::pounds($o['p']) }}" inputmode="decimal" maxlength="12" aria-label="Your price, {{ $o['n'] }}"></span><button type="button" class="pl-b" data-ok>It’s right</button></div>@endforeach
@if($x['odds'] > count($x['odd']))<div class="row"><small>And {{ $x['odds'] - count($x['odd']) }} more. They show here once these are checked.</small></div>@endif</section>@endif
@if($x['noStocks'])<section><h2>Not ready, so these stay hidden</h2>@foreach($x['noStock'] as $o)<div class="row"><div><b>{{ $o['n'] }}</b><small>None in stock</small></div><a class="pl-b" href="{{ $stock }}">{{ $own ? 'Add stock' : 'Add IMEI' }}</a></div>@endforeach
@if($x['noStocks'] > 5)<div class="row"><small>And {{ $x['noStocks'] - 5 }} more with none in stock. Each shows by itself when you add one.</small></div>@endif</section>@endif
@if(!empty($x['losts']))<section><h2>Not in a category, so these stay hidden</h2>@foreach($x['lost'] as $o)<div class="row"><div><b>{{ $o['n'] }}</b><small>No category yet</small></div><a class="pl-b" href="{{ route('ra.prices.accessories', ['cat' => 'none']) }}">Choose</a></div>@endforeach
@if($x['losts'] > 5)<div class="row"><small>And {{ $x['losts'] - 5 }} more.</small></div>@endif</section>@endif
@if($x['hiddens'])<section><h2>You hid these</h2>@foreach($x['hidden'] as $o)<div class="row" data-at="{{ json_encode($o['at']) }}"><div><b>{{ $o['n'] }}</b><small>You hid this price</small></div><button type="button" class="pl-b" data-show>Show it</button></div>@endforeach
@if($x['hiddens'] > 5)<div class="row"><small>And {{ $x['hiddens'] - 5 }} more you hid.</small></div>@endif</section>@endif
@if($x['noPrices'])<section><h2>No price yet, so these stay hidden</h2>@foreach($x['noPrice'] as $o)<div class="row"><div><b>{{ $o['n'] }}</b><small>No {{ $tab === 'repairs' ? 'repair prices' : 'price' }}</small></div><a class="pl-b" href="{{ $o['url'] ?? route('ra.prices', ['tab' => $tab, 'model' => $o['id']]) }}">Add price</a></div>@endforeach
@if($x['noPrices'] > 5)<div class="row"><small>And {{ $x['noPrices'] - 5 }} more {{ $own ? 'items' : 'models' }} without a price.</small></div>@endif</section>@endif
@if($x['waiting'])<form method="POST" action="{{ $own ? route('ra.prices.accessories.undo') : route('ra.prices.undo', ['tab' => $tab]) }}" id="plUndo">@csrf<button class="pp-text">Undo the changes that are waiting</button></form>@endif
</div>
<aside class="pl-site"><h2>How your website will look</h2><div class="pl-ph"><p>{{ $shopName }}</p>
@if($x['sample'])<h3>{{ $x['sample']['name'] }}</h3><p>{{ ['repairs' => 'Repair prices', 'buy' => 'For sale', 'sell' => 'We pay you', 'accessories' => 'In stock'][$tab] }}</p><ul>@foreach(array_slice($x['sample']['rows'], 0, 7) as [$n, $p])<li>{{ $n }}<b @if($p === null) style="color:#1162c0" @endif>{{ $p === null ? 'Ask for quote' : \App\Services\Prices\RaPricePage::pounds($p) }}</b></li>@endforeach</ul><span>{{ ['repairs' => 'Book a repair', 'buy' => 'Buy now', 'sell' => 'Sell my phone', 'accessories' => 'See all'][$tab] }}</span>
@else<h3>Nothing to show yet</h3><p>Prices appear here when they are ready.</p>@endif
</div></aside></div>
<div class="pp-say" id="plSay" role="alert"></div>
<dialog id="plDlg" aria-labelledby="plT"><h2 id="plT" style="margin-right:0">Putting {{ $title }} live</h2><p class="pp-none" id="plTxt" role="status">Keep this page open.</p><div class="pl-prog"><i></i></div><div id="plBad"></div><a class="pp-go" id="plDone" href="{{ $back }}" hidden>Done</a></dialog>
</div>
@php $boot = ['post' => url('/pos/prices/'.$tab), 'csrf' => csrf_token(), 'title' => $title, 'odd' => $x['odds']]; @endphp
@if($tab === 'buy')@include('ra.phones._grid')@endif
<script type="application/json" id="plData">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script>
(() => {
  const b = JSON.parse(document.getElementById('plData').textContent), $ = i => document.getElementById(i), say = t => { $('plSay').textContent = t; setTimeout(() => $('plSay').textContent = '', 6000); };
  async function send(path, data) {
    const r = await fetch(b.post + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': b.csrf}, body: JSON.stringify(data)}), j = await r.json().catch(() => ({}));
    if (!r.ok) { const e = Error((j.errors && Object.values(j.errors).flat()[0]) || (r.status === 429 ? 'Wait a minute, then go on.' : j.message) || 'That did not work. Try again.'); e.status = r.status; throw e; } return j;
  }
  $('pl').addEventListener('click', async e => {
    const x = e.target.closest('[data-ok],[data-show]'); if (!x) return; const row = x.closest('[data-at]'), at = JSON.parse(row.dataset.at), i = row.querySelector('input'); x.disabled = true;
    try { if (i && i.value.trim() !== i.defaultValue) await send('/cell', {...at, price: i.value}); await send('/cell', {...at, ...(i ? {checked: true} : {hidden: false})}); location.reload(); } catch (y) { x.disabled = false; say(y.message); }
  });
  if ($('plUndo')) $('plUndo').onsubmit = e => { if (!confirm('Undo every ' + b.title + ' change that is waiting? Your live prices stay as they are.')) e.preventDefault(); };
  let sure = false;
  if ($('plGo')) $('plGo').onclick = async e => {
    if (b.odd && !sure) { sure = true; e.target.textContent = 'Put live anyway'; return say('Check the prices marked in yellow first, or tap again if they are right.'); }
    const d = $('plDlg'), bar = d.querySelector('i'); d.addEventListener('cancel', x => { if ($('plDone').hidden) x.preventDefault(); }); d.showModal();
    let after = 0, total = 1, done = 0, seen = 0, tries = 0, start = true; const bad = [], cells = [];
    while (true) {
      let j; try { j = await send('/live', {after, start}); tries = 0; } catch (x) { if (x.name === 'AbortError') { d.close(); sure = false; return say(done ? `${done} went live. The rest is still waiting.` : 'Nothing was put live.'); } if (++tries > 5) { $('plTxt').textContent = `${x.message} ${done} went live. The rest is still waiting; nothing is lost.`; break; } await new Promise(r => setTimeout(r, x.status === 429 ? 20000 : 1500 * tries)); continue; }
      if (start) { total = Math.max(1, j.total); start = false; }
      after = j.after; done += j.done; seen += j.done + j.failed.length; bad.push(...j.failed); cells.push(...(j.cells || [])); bar.style.width = Math.min(100, 100 * seen / total) + '%';
      $('plTxt').textContent = `${done} of ${total} live. Keep this page open.`;
      if (!j.left) { bar.style.width = '100%'; $('plT').textContent = b.title + ' are live'.replace('are', ['Repairs', 'Accessories'].includes(b.title) ? 'are' : 'is'); $('plTxt').textContent = `${done} ${done === 1 ? 'price is' : 'prices are'} on your till and your website now.`; break; }
    }
    if (bad.length) { const p = document.createElement('div'); p.className = 'pp-none'; p.style.marginBottom = '16px'; const h = document.createElement('b'); h.textContent = `${bad.length} did not go live and still ${bad.length === 1 ? 'waits' : 'wait'}:`; p.append(h); bad.slice(0, 6).forEach(x => { const q = document.createElement('p'); q.style.margin = '6px 0 0'; q.textContent = `${x.n}: ${x.why}`; p.append(q); }); $('plBad').append(p); }
    const result = `${done} of ${total} went live.${bad.length ? ` ${bad.length} did not and still wait. The reasons are on the screen.` : ''}${done < total && !bad.length ? ' The rest is still waiting.' : ''}`;
    $('plDone').hidden = false; $('plDone').focus();
    if (window.raGridPhones && cells.length) await raGridPhones.ask(cells, result); // phones in stock with a price of their own
    d.dataset.result = result;
  };
})();
</script>
@endsection
