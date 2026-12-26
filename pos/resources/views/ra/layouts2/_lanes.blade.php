{{-- Ready to collect, late and due today. On a phone they are three buttons, one list at a time. --}}
@php $P = \App\Services\RaLayoutPages::class; $counter = $P::counter(auth()->user()); $money = fn ($p) => '£'.(($p % 100) ? number_format($p / 100, 2) : number_format($p / 100)); $open = collect($lanes)->search(fn ($l) => $l['n'] > 0) ?: 'ready'; $none = ['ready' => 'Nothing is waiting to be collected.', 'late' => 'Nothing is late.', 'today' => 'Nothing is due today.']; @endphp
<div class="ln" data-open="{{ $open }}">
<div class="ln-tabs" role="group" aria-label="Which repairs">@foreach($lanes as $k => $l)<button type="button" class="{{ $k }}" data-lane="{{ $k }}" aria-pressed="{{ $k === $open ? 'true' : 'false' }}">{{ ['ready' => 'Ready', 'late' => 'Late', 'today' => 'Today'][$k] }} <b>{{ $l['n'] }}</b></button>@endforeach</div>
@foreach($lanes as $k => $l)
<section class="ln-one {{ $k }}" id="lane-{{ $k }}" aria-label="{{ $l['name'] }}"><h2>{{ $l['name'] }} <b>{{ $l['n'] }}</b></h2>
@forelse($l['rows'] as $r)@php [$words, $late] = $P::when($r); @endphp
<article class="ln-job"><a href="{{ $P::link($r) }}"><span><b>{{ $r->device_brand }} {{ $r->device_model }}</b><small>{{ \Illuminate\Support\Str::limit($r->fault, 60) }}, {{ $r->customer_name }}</small></span><i>{{ $r->id }}</i></a>
<div class="ln-foot"><span @class(['late' => $late, 'paid' => $k === 'ready' && $r->paid])>@if($k !== 'ready'){{ $words }}@elseif($r->paid)Paid @elseif($r->left !== null){{ $money($r->left) }} to pay @elseif((int) $r->quote_pence < 1)No price yet @else{{ $money($r->quote_pence) }}@endif</span>
@if($k === 'late' && isset($r->text))<button type="button" class="fr-act" data-text="{{ json_encode($r->text) }}">Text {{ \Illuminate\Support\Str::limit($r->text['first'], 14) }}</button>@else @include('ra.layouts2._act')@endif</div></article>
@empty<p class="ln-none">{{ $none[$k] }}</p>@endforelse
@if($l['n'] > count($l['rows']))<a class="ln-more" href="{{ route('ra.repairs', ['stage' => $k]) }}">See {{ $l['n'] - count($l['rows']) }} more</a>@endif
</section>
@endforeach</div>
@if($counter)
<dialog class="bk-dialog" id="tx" aria-labelledby="tx-title"><header><h2 id="tx-title">Text the customer</h2><button type="button" data-tx-close aria-label="Close">×</button></header>
<p class="tx-to"></p><label for="tx-words">Check the words, then send it yourself</label><textarea id="tx-words" rows="6" maxlength="1000"></textarea>
<footer><button type="button" data-tx-copy>Copy the words</button><a class="tx-go" href="#">Open the message</a></footer></dialog>
@endif
<script>
(()=>{const box=document.querySelector('.ln');box.querySelectorAll('[data-lane]').forEach(b=>b.addEventListener('click',()=>{box.dataset.open=b.dataset.lane;box.querySelectorAll('[data-lane]').forEach(x=>x.setAttribute('aria-pressed',x===b));}));
 const d=document.getElementById('tx');if(!d)return;const words=d.querySelector('textarea'),go=d.querySelector('.tx-go'),copy=d.querySelector('[data-tx-copy]');let t=null;
 // Opens a message with the words filled in. It never sends anything.
 const link=()=>{go.href=t.chat?t.chat+'?words='+encodeURIComponent(words.value):'sms:'+t.to+'?&body='+encodeURIComponent(words.value);};
 box.addEventListener('click',e=>{const b=e.target.closest('[data-text]');if(!b)return;t=JSON.parse(b.dataset.text);d.querySelector('h2').textContent='Text '+t.first;d.querySelector('.tx-to').textContent=t.chat?'Opens your shop\'s WhatsApp chat with '+t.to+'.':'Opens a text message to '+t.to+' on this device.';words.value=t.words;copy.textContent='Copy the words';link();d.showModal();words.focus();});
 words.addEventListener('input',link);d.querySelector('[data-tx-close]').addEventListener('click',()=>d.close());
 copy.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(words.value);}catch(x){words.select();document.execCommand('copy');}copy.textContent='Copied';});})();
</script>
