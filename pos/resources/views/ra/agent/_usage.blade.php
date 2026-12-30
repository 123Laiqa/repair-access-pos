{{-- The owner decides how much of the shop's Repair Agent allowance each employee gets. --}}
@php
    $names = ['messages' => 'Messages', 'ptt' => 'Push to talk', 'live' => 'Calls'];
    $unit = fn ($k) => ($k === 'messages' ? '' : 'minutes ').($table['plan'][$k][1] === 'trial' ? 'in the trial' : 'a '.$table['plan'][$k][1]);
@endphp
<div class="au" id="au"><h2>Who can use what</h2>
<div class="au-how" role="group" aria-label="Share or keep"><button type="button" data-share="0" aria-pressed="{{ $table['share'] ? 'false' : 'true' }}">Keep it all for me<small>Only you use Repair Agent answers and voice.</small></button><button type="button" data-share="1" aria-pressed="{{ $table['share'] ? 'true' : 'false' }}">Share with staff<small>You choose how much each person gets.</small></button></div>
<table><thead><tr><th scope="col">Person</th>@foreach($names as $k => $n)<th scope="col">{{ $n }}<small>{{ $table['plan'][$k][0] }} {{ $unit($k) }}{{ $table['plan'][$k][1] === 'trial' ? '' : ' in your plan' }}</small></th>@endforeach</tr></thead>
<tbody><tr><th scope="row">You<small>Whatever you don't give out</small></th>@foreach($names as $k => $n)<td><label><span>{{ $n }}</span><b data-mine="{{ $k }}">{{ $table['mine'][$k] }}</b></label></td>@endforeach</tr>
@foreach($table['staff'] as $p)<tr data-person="{{ $p->id }}" @if(!$table['share']) hidden @endif><th scope="row">{{ $p->name }}<small>{{ ucfirst($p->role) }}</small></th>@foreach($names as $k => $n)<td><label><span>{{ ['messages' => 'Messages', 'ptt' => 'Push to talk minutes', 'live' => 'Call minutes'][$k] }} a {{ $table['plan'][$k][1] }}</span><input type="number" inputmode="numeric" min="0" max="{{ $table['plan'][$k][0] }}" step="1" name="{{ $k }}" value="{{ $p->$k }}" data-was="{{ $p->$k }}" aria-label="{{ $n }} for {{ $p->name }}" @disabled(!$table['plan'][$k][0])></label></td>@endforeach</tr>@endforeach</tbody></table>
<p class="au-msg" id="au-msg" role="status"></p>
<p class="rc-tiny" style="color:#6b7f97">@if($table['staff'])Type a number, or 0 to switch it off for that person. It saves as you go. @else When you add staff, they show here. @endif Messages count Repair Agent's answers. The support team always gets what anyone writes.</p></div>
<script>
(() => {
const box = document.getElementById('au'), msg = document.getElementById('au-msg'), url = @json(route('ra.agent.usage.save', [], false)), csrf = @json(csrf_token());
const say = (t, bad) => { msg.textContent = t; msg.classList.toggle('bad', !!bad); };
async function save(body) {
  let r, j = {}; try { r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)}); j = await r.json(); } catch (e) {}
  if (!r || !r.ok) { say((j.errors && Object.values(j.errors)[0][0]) || 'That did not save. Try again.', true); return null; }
  box.querySelectorAll('[data-mine]').forEach(b => b.textContent = j.mine[b.dataset.mine]); say('Saved.'); return j;
}
box.querySelectorAll('[data-share]').forEach(b => b.onclick = async () => { const j = await save({share: b.dataset.share === '1'}); if (!j) return; box.querySelectorAll('[data-share]').forEach(x => x.setAttribute('aria-pressed', String((x.dataset.share === '1') === j.share))); box.querySelectorAll('[data-person]').forEach(x => x.hidden = !j.share); });
box.querySelectorAll('[data-person]').forEach(tr => tr.addEventListener('change', async e => {
  const all = [...tr.querySelectorAll('input')], d = {person: +tr.dataset.person}; all.forEach(i => { i.value = Math.max(0, Math.round(+i.value) || 0); d[i.name] = +i.value; });
  if (await save(d)) all.forEach(i => i.dataset.was = i.value); else e.target.value = e.target.dataset.was;
}));
})();
</script>
