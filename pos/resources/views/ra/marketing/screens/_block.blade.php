@php $S = \App\Services\Marketing\Screens\Screens::class; @endphp
@switch($b['t'])
@case('slip')
<section class="mk-slip"><div><h2>{{ $b['title'] }}</h2><p>{{ $b['text'] }}</p></div><aside><h2>{{ $b['yes'] }}</h2><p>{{ $b['more'] }}</p>@foreach($b['buttons'] as [$l, $u])@if($u)<a class="mk-main" href="{{ $u }}">{{ $l }}</a>@endif @endforeach</aside></section>
@break
@case('steps')
<section class="mk-slip"><div><h2>{{ $b['title'] }}</h2><p class="mk-sub">{{ $b['sub'] }}</p><ol class="mk-how">@foreach($b['steps'] as [$t, $s])<li><b>{{ $t }}</b><span>{{ $s }}</span></li>@endforeach</ol></div><aside><h2>{{ $b['yes'] }}</h2><p>{{ $b['more'] }}</p></aside></section>
@break
@case('sum') @php $s = $b['sum']; @endphp
<section class="mk-card"><h2>{{ $b['title'] }}</h2><p class="mk-sub">Only jobs your staff marked, and what was paid at your till</p><div class="mk-sum"><p><span>Earned back</span><b>{{ $S::pounds($s['earned']) }}</b><small>From {{ $s['jobs'] }} {{ $s['jobs'] === 1 ? 'job' : 'jobs' }}</small></p><em>−</em><p><span>Your cost</span><b>{{ $S::pounds($s['cost']) }}</b><small>Parts</small></p><em>−</em><p><span>Spent</span><b>{{ $b['free'] ? ($b['ads'] ? '–' : '£0') : $S::pounds((int) $b['spent']) }}</b><small>{{ $b['free'] ? ($b['ads'] ? 'Google hasn\'t said' : 'None saved here') : 'The exact total' }}</small></p>
@if($s['left_out'])<em>−</em><p><span>Not counted</span><b>{{ $S::pounds($s['left_out_pence']) }}</b><small>{{ $s['left_out'] }} with no cost saved</small></p>@endif <em>=</em><p class="mk-gold"><span>Profit</span><b>{{ $S::pounds($s['profit']) }}</b></p></div><p class="mk-foot">Wages, rent and VAT are not taken off.</p></section>
@break
@case('jobs')
<section class="mk-card"><h2>Each job marked as done</h2>@if($b['each'])<p class="mk-sub">There is one total, not a price for each customer. So it is shared out, about {{ $S::pounds($b['each']) }} a job.</p>@endif
@if($b['jobs']->isEmpty())<p class="mk-none">No jobs in these days.</p>@else @include('ra.marketing.screens._jobs', ['jobs' => $b['jobs'], 'each' => $b['each']]) @endif
<div class="mk-acts mk-under">@if($b['all'] > 5)<a class="mk-soft" href="{{ $jobsUrl }}">See all {{ $b['all'] }}</a>@endif @if($b['open'])<p>{{ $b['open'] }} {{ $b['open'] === 1 ? 'call or message has' : 'calls or messages have' }} no answer from your staff yet.</p>@if($u->ra_role === 'owner')<a class="mk-soft" href="{{ route('ra.marketing.waiting') }}">See them</a>@endif @endif</div></section>
@break
@case('bars')
<section class="mk-card"><h2>{{ $b['title'] }}</h2><p class="mk-sub">{{ $b['sub'] }}</p>
@foreach([['', $b['rows']], [$b['then'] ?? '', $b['rows2'] ?? false]] as [$t, $rows])@if($rows !== false)@if($t)<h3>{{ $t }}</h3>@endif @if($rows)@php $max = max(1, max($rows)); @endphp<dl class="mk-lines">@foreach($rows as $k => $n)<div><dt>{{ $k }}</dt><dd><i style="width:{{ round($n / $max * 100, 1) }}%"></i></dd><b>{{ number_format($n) }}</b></div>@endforeach</dl>@else<p class="mk-none">Nothing for these days.</p>@endif @endif @endforeach
@isset($b['say'])<p>{{ $b['say'] }}</p>@endisset<p class="mk-foot">{{ $b['foot'] }}</p></section>
@break
@case('cols')
<section class="mk-card"><h2>{{ $b['title'] }}</h2><p class="mk-sub">{{ $b['sub'] }}</p>@if($b['cols'])@php $max = max(1, max(array_column($b['cols'], 1))); @endphp<div class="mk-bars">@foreach($b['cols'] as [$l, $n])<div><b>{{ number_format($n) }}</b><i style="height:{{ round($n / $max * 100, 1) }}%"></i><span>{{ $l }}</span></div>@endforeach</div>@else<p class="mk-none">Nothing for these days.</p>@endif<p class="mk-foot">{{ $b['foot'] }}</p></section>
@break
@case('heat')
<section class="mk-card"><h2>{{ $b['title'] }}</h2><p class="mk-sub">{{ $b['sub'] }}</p>@if($b['grid'])<div class="mk-wide"><table class="mk-heat"><thead><tr><th></th>@foreach($b['cols'] as [$h, $l])<th>{{ $l }}</th>@endforeach</tr></thead><tbody>@foreach($b['grid'] as $day => $row)<tr><th scope="row">{{ $day }}</th>@foreach($b['cols'] as [$h, $l])<td class="h{{ $row[$h] ? (int) ceil($row[$h] / max(1, $b['most']) * 4) : 0 }}">{{ $row[$h] }}</td>@endforeach</tr>@endforeach</tbody></table></div>@else<p class="mk-none">Google hasn't sent the hours yet.</p>@endif<p class="mk-foot">{{ $b['foot'] }}</p></section>
@break
@case('checks')
<section class="mk-card"><h2>{{ $b['title'] }}</h2><p class="mk-sub">{{ $b['sub'] }}</p>@foreach($b['rows'] as [$tone, $t, $s, $l, $u2])<div class="mk-check"><i class="{{ $tone }}">@include('ra.marketing.screens._ic', ['n' => ['ok' => 'tick', 'wait' => 'warn'][$tone] ?? 'pound'])</i><p><b>{{ $t }}</b><span>{{ $s }}</span></p>@if($l && $u2)<a class="mk-soft" href="{{ $u2 }}">{{ $l }}</a>@endif</div>@endforeach @if($b['foot'])<p class="mk-foot">{{ $b['foot'] }}</p>@endif</section>
@break
@case('table')
<section class="mk-card"><h2>{{ $b['title'] }}</h2>@if($b['sub'])<p class="mk-sub">{{ $b['sub'] }}</p>@endif @if($b['rows'])<div class="mk-wide"><table class="mk-table mk-plain"><thead><tr>@foreach($b['head'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>@foreach($b['rows'] as $row)<tr>@foreach($row as $i => $c)@if($i === 0)<th scope="row">{{ $c }}</th>@else<td @if($b['head'][$i]) data-l="{{ $b['head'][$i] }}" @endif>@if(is_array($c))@if($c[1])<a class="mk-soft" href="{{ $c[1] }}">{{ $c[0] }}</a>@endif @else{{ $c }}@endif</td>@endif @endforeach</tr>@endforeach</tbody></table></div>@endif @if($b['foot'])<p class="mk-foot">{{ $b['foot'] }}</p>@endif</section>
@break
@case('cards')
<section class="mk-card"><h2>{{ $b['title'] }}</h2>@if($b['sub'])<p class="mk-sub">{{ $b['sub'] }}</p>@endif<div class="mk-cards">@foreach($b['cards'] as [$ic, $t, $s, $l, $u2])<div><i class="mk-badge">@include('ra.marketing.screens._ic', ['n' => $ic])</i><h3>{{ $t }}</h3><p>{{ $s }}</p>@if($l && $u2)<a class="mk-soft" href="{{ $u2 }}">{{ $l }}</a>@endif</div>@endforeach</div>@if($b['foot'])<p class="mk-foot">{{ $b['foot'] }}</p>@endif</section>
@break
@case('reviews')
<section class="mk-card"><h2>Reviews waiting for an answer</h2><p class="mk-sub">@if($b['average'])<b class="mk-big-n">{{ $b['average'] }}</b> out of 5, from {{ number_format($b['total']) }} reviews @else No reviews yet @endif</p>
@forelse($b['wait'] as $v)@php $who = \Illuminate\Support\Str::before($v['who'], ' '); $text = $v['stars'] >= 4 ? "Thank you, $who. We're glad you came in. See you next time." : "Sorry about that, $who. Please call us".($b['phone'] ? ' on '.$b['phone'] : '').' and we will put it right.'; @endphp
<div class="mk-review"><p><b>{{ $v['who'] }}, {{ $v['stars'] }} {{ $v['stars'] === 1 ? 'star' : 'stars' }}</b><span>{{ $v['text'] ?: 'They left no words.' }}</span></p>
@if($b['can'])<form method="post" action="{{ route('ra.marketing.review') }}">@csrf<input type="hidden" name="branch" value="{{ $b['branch'] }}"><input type="hidden" name="review" value="{{ $v['id'] }}"><label>Your answer<textarea name="text" rows="2" maxlength="1000" required>{{ old('review') === $v['id'] ? old('text') : $text }}</textarea></label><button class="mk-main">Post it on Google</button></form>@endif</div>
@empty<p class="mk-none">Every review has an answer.</p>@endforelse<p class="mk-foot">Everyone can read your answer on Google. Nothing is posted until you press the button.</p></section>
@break
@case('places')
<section class="mk-card" id="places"><h2>{{ $b['title'] }}</h2><p class="mk-sub">{{ $b['sub'] }}</p>
@if($b['kind'] === 'group' && $b['rows']->isNotEmpty())<label class="mk-say">Words to share<textarea id="mk-say" rows="3" maxlength="2000">{{ $b['say'] }}</textarea></label>@endif
@foreach($b['rows'] as $p)<div class="mk-check"><p><b>{{ $p->name }}</b><span>{{ $p->note }}{{ $p->note && $p->last_at ? '. ' : '' }}{{ $p->last_at ? ($b['kind'] === 'group' ? 'Last shared ' : 'Last opened ').\Carbon\CarbonImmutable::parse($p->last_at)->tz('Europe/London')->format('j M') : '' }}</span></p><a class="mk-soft" href="{{ $p->url }}" target="_blank" rel="noopener noreferrer" data-place="{{ route('ra.marketing.places.change', $p->id) }}">{{ $b['kind'] === 'group' ? 'Copy and open' : 'Open' }}</a><form method="post" action="{{ route('ra.marketing.places.change', $p->id) }}">@csrf<input type="hidden" name="say" value="remove"><button class="mk-x" aria-label="Remove {{ $p->name }}">@include('ra.marketing.screens._ic', ['n' => 'cross'])</button></form></div>@endforeach
<form class="mk-add" method="post" action="{{ route('ra.marketing.places.add') }}">@csrf<input type="hidden" name="kind" value="{{ $b['kind'] }}"><label>Name<input name="name" maxlength="80" required value="{{ old('name') }}"></label><label>{{ $b['kind'] === 'group' ? 'Link to the group' : 'Link to their page' }}<input name="url" maxlength="255" required inputmode="url" value="{{ old('url') }}"></label><label>{{ $b['kind'] === 'group' ? "The group's rule" : 'Why' }}<input name="note" maxlength="80" value="{{ old('note') }}" placeholder="{{ $b['kind'] === 'group' ? 'Adverts on Fridays only' : 'Next door' }}"></label><button class="mk-main">Add</button></form></section>
<script>document.querySelectorAll('[data-place]').forEach(a=>a.addEventListener('click',()=>{const t=document.getElementById('mk-say');if(t&&t.value)navigator.clipboard?.writeText(t.value).catch(()=>{});fetch(a.dataset.place,{method:'POST',keepalive:true,headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json','Content-Type':'application/json'},body:'{"say":"opened"}'}).catch(()=>{})}))</script>
@break
@endswitch
