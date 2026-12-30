{{-- Telling the seller, the pictures and the square for a phone. Used on the seller's own page and inside a trade-in. Needs $b (id and route name), $row, $kinds and $notice. --}}
@php $has = $row && $row->notice_at; @endphp
@include('ra.seller-id._told')
<section id="sid-pics" @if(!$has) hidden @endif>
<div class="sid-card"><div class="sid-two">
@foreach($kinds as $k => $n)
@php $t = $has ? $row->{$k.'_at'} : null; @endphp
<div class="sid-tile {{ $t ? 'has' : '' }}" data-kind="{{ $k }}"><b>{{ $n }}</b><p class="sid-state">{{ $t ? 'Added' : (['id' => 'Driving licence or passport', 'back' => 'If it has one', 'person' => 'Face, looking at the camera'][$k]) }}</p>
<div class="sid-row"><button type="button" class="sid-main sid-take">{{ $t ? 'Take again' : 'Take photo' }}</button><label class="sid-b">Choose a picture<input type="file" accept="image/jpeg,image/png,image/webp"></label></div></div>
@endforeach
</div></div>
</section>
<div class="sid-card"><div class="sid-qr"><div id="sid-code" hidden></div><div><h2>Use a phone instead</h2><p class="sid-sub" id="sid-phone" role="status">Show a square, then point the phone's camera at it. The seller can sign on the phone too.</p><button type="button" id="sid-square">Show the square</button></div></div></div>
<p class="sid-say" id="sid-say" role="status"></p>
<dialog id="sid-cam" aria-label="Camera"><h2></h2><video playsinline muted></video><canvas hidden></canvas><div class="sid-row"><button type="button" class="sid-main" data-b="take">Take photo</button><button type="button" class="sid-main" data-b="use" hidden>Use this photo</button><button type="button" data-b="again" hidden>Take again</button><button type="button" data-b="close">Cancel</button></div></dialog>
<script src="{{ asset('js/qrcode.js') }}"></script><script src="{{ asset('js/ra-seller-id.js') }}?v={{ filemtime(public_path('js/ra-seller-id.js')) }}"></script>
<script>
window.RaSellerBox = (() => {
  const $ = i => document.getElementById(i), again = () => location.reload();
  const S = RaSellerId({csrf: @json(csrf_token()), told: @json(route($b->to.'.told', $b->id)), put: {id: @json(route($b->to.'.put', [$b->id, 'id'])), @if(isset($kinds['back'])) back: @json(route($b->to.'.put', [$b->id, 'back'])),@endif person: @json(route($b->to.'.put', [$b->id, 'person']))}, onAdded: () => S.says('Added. It is stored privately.')});
  let poll = 0, had = {id: @json($has ? $row->id_at : null), back: @json($has ? $row->back_at : null), person: @json($has ? $row->person_at : null)}, n = 0;
  $('sid-square').onclick = async () => {
    clearInterval(poll); const say = $('sid-phone');
    try { const j = await S.send(@json(route($b->to.'.link', $b->id))), q = qrcode(0, 'M'); q.addData(j.url); q.make(); $('sid-code').innerHTML = q.createSvgTag({scalable: true, margin: 0}); $('sid-code').hidden = false; $('sid-square').textContent = 'Show a new square'; say.textContent = 'Point the phone\'s camera at the square. It works for {{ (int) config('ra_seller_id.link_minutes') }} minutes.'; } catch (e) { return S.says(e, true); }
    poll = setInterval(async () => {
      let s; try { const r = await fetch(@json(route($b->to.'.state', $b->id)), {headers: {Accept: 'application/json'}, credentials: 'same-origin'}); if (!r.ok) return; s = await r.json(); } catch (e) { return; }
      if (s.told && !$('sid-told').hidden) S.told();
      ['id', 'back', 'person'].forEach(k => { if (s[k] && s[k] !== had[k]) { had[k] = s[k]; S.done(k); n++; } });
      if (s.expired) { clearInterval(poll); $('sid-code').hidden = true; say.textContent = 'That square has run out. Show a new one if you still need the phone.'; }
      else say.textContent = n ? 'The phone sent ' + (n === 1 ? 'a picture.' : n + ' pictures.') : s.opened ? 'The phone is ready. Follow the steps on it.' : say.textContent;
    }, 2500);
  };
  return S;
})();
</script>
