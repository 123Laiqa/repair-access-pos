@extends('ra.layout')
@section('title', 'This computer')
@section('topbar', 'This computer')
@section('content')
@php($H = \App\Services\Computers\Computers::class)
@php($ready = $H::ready('eva'))
<style>
.tc-side [hidden],.tc-grid [hidden]{display:none!important}
.tc-grid{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:22px;align-items:start}.tc-side{display:grid;gap:22px}
.tc-top,.tc-row{display:flex;justify-content:space-between;align-items:center;gap:16px}.tc-top h2{margin:0 0 4px;font-size:22px}.tc-side .tc-top h2{font-size:19px}.tc-top .pill{white-space:nowrap}.tc-row{border-top:1px solid #dce8f4;padding:14px 0}.tc-row>div:first-child{min-width:0}
.tc-row b{display:block;color:#122c49}.tc-row p,.tc-top p{margin:2px 0 0;color:#5a6f88}.tc-row select{width:auto;min-width:104px}.tc-when{display:flex;gap:8px;align-items:center}
.tc-switch{position:relative;flex:none;width:58px;height:32px;border:0;border-radius:99px;background:#b9c6d5;padding:0}.tc-switch::after{content:"";position:absolute;top:4px;left:4px;width:24px;height:24px;border-radius:50%;background:#fff}.tc-switch[aria-checked=true]{background:#13805b}.tc-switch[aria-checked=true]::after{left:30px}.tc-switch:disabled{cursor:not-allowed}
.tc-note{background:#eaf4ff;border-radius:12px;padding:11px 14px;margin:14px 0;color:#17436f}.tc-warn{background:#fff3d6;color:#5c3900}
.tc-sites{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}.tc-sites form{display:inline-flex}.tc-site{display:inline-flex;gap:6px;align-items:center;background:#eef3f9;border-radius:99px;padding:4px 6px 4px 12px;overflow-wrap:anywhere}.tc-site button{border:0;background:none;width:26px;height:26px;border-radius:50%;font-size:17px;line-height:1;cursor:pointer;color:#44576e}.tc-site button:hover{background:#dbe5f0}
.tc-acts{display:flex;flex-wrap:wrap;gap:10px;margin-top:6px;border-top:1px solid #dce8f4;padding-top:18px}.tc-stop{background:#b42f27!important;border-color:#b42f27!important;color:#fff!important}
.tc-never{background:#122c49;color:#fff}.tc-never h2{color:#fff}.tc-never ul{list-style:none;margin:0;padding:0;display:grid;gap:11px}.tc-never li{display:flex;gap:10px}.tc-never li::before{content:"×";color:#ff9d94;font-weight:800;font-size:19px;line-height:1.1}
.tc-add{border:0;border-radius:18px;padding:24px;width:min(440px,calc(100vw - 32px));box-shadow:0 24px 80px rgba(18,44,73,.3)}.tc-add::backdrop{background:rgba(18,44,73,.45)}
@media(max-width:900px){.tc-grid{grid-template-columns:minmax(0,1fr)}}@media(max-width:480px){.tc-row{flex-wrap:wrap}.tc-acts form,.tc-acts .btn{width:100%}}
</style>
<div class="pagehead"><div><h1>This computer</h1><p class="sub">{{ $d->name }}, {{ $d->branch }}</p></div></div>
@if($stopped)<div class="tc-note tc-warn" role="status">Repair Access has stopped both parts on every computer for now.</div>@endif
<div class="tc-grid">
<section class="card" aria-labelledby="tc-eva">
<div class="tc-top"><div><h2 id="tc-eva">Eva can work on this computer</h2><p>Off until you turn it on. Only the owner can.</p></div>
<button type="button" class="tc-switch" role="switch" aria-checked="{{ $rules->eva_on && $ready ? 'true' : 'false' }}" aria-labelledby="tc-eva" @disabled(!$ready || !$owner)></button></div>
@unless($ready)<p class="tc-note">Not ready yet, so it can't be turned on. You can set her limits now.</p>@endunless
<div class="tc-row"><div><b>Where she works</b><p>She can't see or touch anything else on the computer.</p></div><strong>Her own window</strong></div>
<div class="tc-row"><div><b>Websites she may use</b>
@if($rules->sites)<div class="tc-sites">@foreach($rules->sites as $s)<span class="tc-site">{{ $s }}@if($owner)<form method="post" action="{{ route('ra.computer.site.drop', $d->id) }}">@csrf @method('DELETE')<input type="hidden" name="site" value="{{ $s }}"><button type="submit" aria-label="Take {{ $s }} off the list">×</button></form>@endif</span>@endforeach</div>
@else<p>None yet</p>@endif</div>
@if($owner)<button type="button" class="btn soft" id="tc-add-open">Add a site</button>@endif</div>
<form method="post" action="{{ route('ra.computer.save', $d->id) }}" id="tc-form">@csrf
<div class="tc-row"><b>When</b>@if($owner)<div class="tc-when"><select name="from_hour" aria-label="From">@for($h = 0; $h < 24; $h++)<option value="{{ $h }}" @selected((int) old('from_hour', $rules->from_hour) === $h)>{{ $H::hour($h) }}</option>@endfor</select><span>to</span><select name="to_hour" aria-label="To">@for($h = 1; $h <= 24; $h++)<option value="{{ $h }}" @selected((int) old('to_hour', $rules->to_hour) === $h)>{{ $H::hour($h) }}</option>@endfor</select></div>@else<strong>{{ $H::hour($rules->from_hour) }} to {{ $H::hour($rules->to_hour) }}</strong>@endif</div>
<div class="tc-row"><b>Longest job</b>@if($owner)<select name="job_minutes" aria-label="Longest job">@foreach($H::JOB as $m)<option value="{{ $m }}" @selected((int) old('job_minutes', $rules->job_minutes) === $m)>{{ $m }} minutes</option>@endforeach</select>@else<strong>{{ $rules->job_minutes }} minutes</strong>@endif</div>
<div class="tc-row"><b>Most each day</b>@if($owner)<select name="day_minutes" aria-label="Most each day">@foreach($H::DAY as $m)<option value="{{ $m }}" @selected((int) old('day_minutes', $rules->day_minutes) === $m)>{{ $m }} minutes</option>@endforeach</select>@else<strong>{{ $rules->day_minutes }} minutes</strong>@endif</div>
<div class="tc-row"><div><b>Your yes comes to</b><p>Nothing happens until you press Yes. A yes lasts 10 minutes.</p></div><strong>Owner's phone</strong></div>
@if($owner)<div id="tc-save" hidden style="padding-bottom:16px"><button class="btn" type="submit">Save</button></div>@endif
</form>
<div class="tc-acts"><form method="post" action="{{ route('ra.computer.stop', $d->id) }}" id="tc-stop">@csrf<button class="btn tc-stop" type="submit">Stop Eva now</button></form>
@if($reads)<a class="btn soft" href="{{ route('ra.computer.record', $d->id) }}">See what she did</a>@endif</div>
</section>
<div class="tc-side">
<section class="card" aria-labelledby="tc-help"><div class="tc-top"><h2 id="tc-help">Repair Access support</h2><span class="pill{{ $help['state'] === 'live' ? ' rejected' : '' }}">{{ ['none' => 'Nobody connected', 'asked' => 'Waiting', 'offered' => 'Somebody can help', 'live' => $help['state'] === 'live' && $help['paused'] ? 'Paused' : 'Sharing now'][$help['state']] }}</span></div>
<div id="tc-help-now" data-state="{{ $help['state'] }}{{ !empty($help['paused']) ? '-paused' : '' }}">
@if($help['state'] === 'live')<p>{{ $help['name'] }} from Repair Access can see this screen. They can't control it, and nothing is recorded. It ends by itself in {{ max(1, (int) ceil($help['left'] / 60)) }} min.</p>
@elseif($help['state'] === 'offered')<p>{{ $help['name'] }} from Repair Access can help. A box is open in the app on this computer: the owner or a manager presses Allow there.</p>
@elseif($help['state'] === 'asked')<p>Repair Access has been asked. Stay at this computer. When somebody can help, a box opens in the app.</p>
@else<p>Our staff can see this screen only after the owner or a manager presses Allow, each time. They can't control it.</p>@endif</div>
@if($H::ready('help') && $H::on((int) $d->ra_shop_id))<div class="tc-row"><div><b id="tc-help-on">Screen help</b><p>{{ $owner ? 'Off means nobody can be asked.' : 'Only the owner can turn this on or off.' }}</p></div>
<form method="post" action="{{ route('ra.computer.help.switch', $d->id) }}">@csrf<input type="hidden" name="on" value="{{ $rules->help_on ? 0 : 1 }}"><button type="submit" class="tc-switch" role="switch" aria-checked="{{ $rules->help_on ? 'true' : 'false' }}" aria-labelledby="tc-help-on" @disabled(!$owner || $visitor)></button></form></div>@endif
@if($help['state'] === 'none' && $help['cannot'])<p class="tc-note">{{ $help['cannot'] }}</p>@endif
@if($help['state'] === 'none')<form method="post" action="{{ route('ra.computer.help', $d->id) }}" id="tc-ask">@csrf
@if($tickets->isNotEmpty() && !$help['cannot'])<div class="field"><label for="tc-ticket">Which support ticket is it about?</label><select id="tc-ticket" name="ticket"><option value="">No ticket</option>@foreach($tickets as $n => $t)<option value="{{ $n }}">{{ $n }}: {{ \Illuminate\Support\Str::limit($t, 60) }}</option>@endforeach</select></div>@endif
<div style="display:flex;flex-wrap:wrap;gap:10px"><button type="submit" class="btn" @disabled($help['cannot'] || $visitor)>Ask for help</button>@if($reads)<a class="btn soft" href="{{ route('ra.computer.record', [$d->id, 'part' => 'help']) }}">Past sessions</a>@endif</div></form>
@else<form method="post" action="{{ route('ra.computer.stop', $d->id) }}" data-tc-stop>@csrf<button class="btn {{ $help['state'] === 'live' ? 'tc-stop' : 'light' }}" type="submit">{{ $help['state'] === 'live' ? 'Stop sharing' : 'Cancel the request' }}</button></form>@endif</section>
<section class="card tc-never"><h2>Eva never does these</h2><ul><li>Types a password, code or card number</li><li>Pays, or opens a bank website</li><li>Ticks terms or signs for you</li><li>Uses a website that isn't on your list</li><li>Goes round a “prove you're human” check</li></ul></section>
<section class="card"><h2>The app</h2><p id="tc-app" role="status">{{ $rules->app_version ? 'Version '.$rules->app_version : 'Version not known yet' }}@if($latest && $rules->app_version && version_compare($latest, $rules->app_version, '>')). Version {{ $latest }} is waiting to be put in.@endif</p>
<button type="button" class="btn soft" id="tc-check" hidden>Check for a new version</button> <button type="button" class="btn" id="tc-install" hidden>Restart and update</button></section>
</div></div>
@if($owner)<dialog class="tc-add" id="tc-add" aria-labelledby="tc-add-h"><form method="post" action="{{ route('ra.computer.site', $d->id) }}">@csrf<h2 id="tc-add-h">Add a website</h2>
<div class="field"><label for="tc-site">Website address</label><input id="tc-site" name="site" required maxlength="300" placeholder="https://" autocomplete="off" value="{{ old('site') }}"></div>
<p class="tiny">Check the website allows automated tools first. Banks and payment sites can't be added.</p>
<div style="display:flex;justify-content:flex-end;gap:10px"><button type="button" class="btn light" id="tc-add-no">Cancel</button><button class="btn" type="submit">Add</button></div></form></dialog>@endif
<script>
(()=>{const $=i=>document.getElementById(i),d=$('tc-add'),f=$('tc-form'),save=$('tc-save');
if(d){$('tc-add-open').onclick=()=>d.showModal();$('tc-add-no').onclick=()=>d.close();@if($errors->has('site'))d.showModal();@endif}
if(save){f.addEventListener('change',()=>save.hidden=false);@if($errors->has('to_hour'))save.hidden=false;@endif}
// The support card follows what happens in the app.
const now=$('tc-help-now');if(now.dataset.state!=='none')setInterval(()=>fetch({{ Js::from(route('ra.computer.help.state', $d->id, false)) }},{headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(j=>{if(j&&j.state+(j.paused?'-paused':'')!==now.dataset.state)location.replace(location.pathname)}).catch(()=>{}),4000);
// Inside the app: Stop acts on the computer itself first, without waiting for the internet, and the version shown is the real one.
const a=window.raTill;if(!a||!a.computer)return;
$('tc-stop').addEventListener('submit',()=>{a.stop()});document.querySelectorAll('[data-tc-stop]').forEach(f=>f.addEventListener('submit',()=>{a.stop()}));
if(a.wake&&now.dataset.state==='asked')a.wake(); // the app looks for an answer more often while a request is open
const words={none:'This is the newest version.',checking:'Checking…',downloading:'Getting the new version…',ready:'A new version is ready.',failed:'Could not get the new version. The app tries again later.',off:'New versions come from the Desktop tills page on this computer.'};
const show=c=>{if(!c||c.id!=={{ (int) $d->id }})return;$('tc-app').textContent='Version '+c.version+'. '+(c.update==='ready'?'Version '+c.newer+' is ready.':words[c.update]||'');$('tc-check').hidden=['checking','downloading','ready','off'].includes(c.update);$('tc-install').hidden=c.update!=='ready';if(['checking','downloading'].includes(c.update))setTimeout(look,1500)};
const look=()=>a.computer().then(show).catch(()=>{});look();
$('tc-check').onclick=()=>a.checkUpdate().then(show).catch(()=>{});$('tc-install').onclick=()=>a.installUpdate().catch(()=>{});})();
</script>
@endsection
