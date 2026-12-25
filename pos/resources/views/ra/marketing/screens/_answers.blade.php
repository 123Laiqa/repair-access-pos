{{-- The one-tap answers for one waiting thing ($i). --}}
<form method="post" action="{{ route('ra.job-answers') }}" class="mk-acts">@csrf<input type="hidden" name="item" value="{{ $i->key }}">
@if($i->contact)
@php $g = \App\Services\Marketing\Screens\StaffReminders::guesses($i->contact, $branches, auth()->user()); @endphp
<input type="hidden" name="say" value="job"><input type="hidden" name="repair">
@foreach($g->take(1) as $j)<button class="mk-main" data-say="job" data-repair="{{ $j->id }}">{{ \App\Services\Marketing\Screens\StaffReminders::jobName($j) }}, {{ \Carbon\CarbonImmutable::parse($j->created_at)->tz('Europe/London')->format('g:i A') }}</button>@endforeach
@if($g->count() > 1)<details><summary class="mk-soft">Another job</summary><div>@foreach($g->slice(1) as $j)<button class="mk-soft" data-say="job" data-repair="{{ $j->id }}">{{ \App\Services\Marketing\Screens\StaffReminders::jobName($j) }}</button>@endforeach</div></details>@endif
<button class="mk-soft" data-say="no_job">Came, no job</button><button class="mk-soft" data-say="nobody">Nobody came</button>
@elseif($i->kind === 'source')
<input type="hidden" name="say" value="found">@foreach(\App\Services\Marketing\Screens\JobChannels::ANSWERS as $k => $t)<button class="mk-soft" name="found" value="{{ $k }}">{{ $t }}</button>@endforeach
@elseif($i->kind === 'cost')
<input type="hidden" name="say" value="cost"><label class="mk-cost">£<input name="cost" inputmode="decimal" autocomplete="off" aria-label="What the parts cost" required maxlength="9" placeholder="0.00"></label><button class="mk-main">Save the cost</button><button class="mk-soft" name="cost" value="0" formnovalidate>No parts used</button>
@else
<a class="mk-main" href="{{ route('ra.marketing.screens.channel', 'listings') }}">Open the list</a>
@endif
</form>
