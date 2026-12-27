{{-- Our own tip for today, and this month's look at the Google profile. --}}
<div class="card" id="our-tip"><h2>{{ $ours['title'] }}</h2><p style="max-width:66ch">{{ $ours['body'] }}</p>@if($ours['link'])<p><a class="btn light" href="{{ $ours['link'] }}">See what we offer</a></p>@endif<p class="muted">Today's tip. A new one comes tomorrow.</p></div>
@foreach($google as $g)<div class="card"><h2>Google profile this month{{ count($google) > 1 ? ': '.$g['branch'] : '' }}</h2>
<p><b style="font-size:30px">{{ $g['score'] }}%</b> complete{{ $g['was'] === null ? '' : ($g['score'] > $g['was'] ? ', up from '.$g['was'].'% last month' : ($g['score'] < $g['was'] ? ', down from '.$g['was'].'% last month' : ', the same as last month')) }}.</p>
<p>This month: {{ $g['posts'] }} {{ $g['posts'] === 1 ? 'post' : 'posts' }} and {{ $g['photos'] }} {{ $g['photos'] === 1 ? 'photo' : 'photos' }} approved.</p>
@if($g['next'])<p><b>Do next:</b></p><ul>@foreach($g['next'] as $n)<li>{{ $n }}</li>@endforeach</ul>@endif
<p class="muted">Views, calls and directions will show here when Google approves our connection. About 200 views a month is fine for a local shop.</p>
@if(\Illuminate\Support\Facades\Route::has('ra.seo.google'))<p><a class="btn light" href="{{ route('ra.seo.google', ['branch' => $g['id']]) }}">Open my Google listing</a></p>@endif</div>@endforeach
