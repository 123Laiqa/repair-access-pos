{{-- Who it is for and what device. $p = saved row or null --}}
@php($v = fn ($k, $c = null) => old($k, $p->{$c ?? $k} ?? ''))
<div class="form-grid" data-person>
@if(count($branches) > 1)<div class="field"><label for="p-b">Branch</label><select id="p-b" name="branch_id">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((int) $v('branch_id', 'ra_branch_id') === $id)>{{ $n }}</option>@endforeach</select></div>@else<input type="hidden" name="branch_id" value="{{ array_key_first($branches) }}">@endif
<input type="hidden" name="customer_id" value="{{ $v('customer_id', 'ra_customer_id') }}">
<div class="field es-pick"><label for="p-n">Customer *</label><input id="p-n" name="name" maxlength="160" required autocomplete="off" value="{{ $v('name') }}" placeholder="Type a name or phone to find them"><ul hidden></ul><small class="field-help" data-known @if(!$v('customer_id', 'ra_customer_id')) hidden @endif>Saved customer.</small></div>
<div class="field"><label for="p-p">Phone</label><input id="p-p" name="phone" type="tel" maxlength="40" value="{{ $v('phone') }}"></div>
<div class="field"><label for="p-e">Email</label><input id="p-e" name="email" type="email" maxlength="254" value="{{ $v('email') }}"></div>
<div class="field"><label for="p-m">Device make</label><input id="p-m" name="device_brand" maxlength="100" value="{{ $v('device_brand') }}" placeholder="Apple"></div>
<div class="field"><label for="p-d">Device model</label><input id="p-d" name="device_model" maxlength="130" value="{{ $v('device_model') }}" placeholder="iPhone 14"></div>
</div>
<script>
/* A small search list under a box. url(text) gives the address, label(row) the words, pick(row) what to do. */
window.esPick=(input,url,label,pick)=>{const ul=input.parentNode.querySelector('ul');let t,n=0;
 input.addEventListener('input',()=>{clearTimeout(t);const q=input.value.trim(),me=++n;if(q.length<2){ul.hidden=true;return;}t=setTimeout(async()=>{try{const r=await fetch(url(q),{headers:{Accept:'application/json'}});if(!r.ok||me!==n)return;const rows=await r.json();ul.replaceChildren(...rows.map(x=>{const li=document.createElement('li'),b=document.createElement('button');b.type='button';b.textContent=label(x);b.addEventListener('click',()=>{ul.hidden=true;pick(x);});li.append(b);return li;}));ul.hidden=!rows.length;}catch(e){}},250);});
 input.addEventListener('keydown',e=>{if(e.key==='ArrowDown'&&!ul.hidden){e.preventDefault();ul.querySelector('button')?.focus();}if(e.key==='Escape')ul.hidden=true;});
 ul.addEventListener('keydown',e=>{const li=e.target.closest('li'),to=e.key==='ArrowDown'?li.nextElementSibling:e.key==='ArrowUp'?li.previousElementSibling:null;if(e.key==='Escape'){ul.hidden=true;input.focus();}if(['ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();to?to.firstChild.focus():input.focus();}});
 document.addEventListener('click',e=>{if(!input.parentNode.contains(e.target))ul.hidden=true;});};
(()=>{const f=document.querySelector('[data-person]').closest('form'),n=f.elements.name,known=f.querySelector('[data-known]');
 esPick(n,q=>@json(route('ra.fast_repair'))+'?customer_search='+encodeURIComponent(q)+'&branch_id='+f.elements.branch_id.value,c=>[c.name,c.phone,c.email].filter(Boolean).join(', '),c=>{n.value=c.name;f.elements.phone.value=c.phone||'';f.elements.email.value=c.email||'';f.elements.customer_id.value=c.id;known.hidden=false;});
 n.addEventListener('input',()=>{f.elements.customer_id.value='';known.hidden=true;});})();
</script>
