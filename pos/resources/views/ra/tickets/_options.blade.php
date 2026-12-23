{{-- The shop's statuses in its own order. $statuses, $now (selected status id), $skip (stages left out) --}}
@foreach($statuses as $o)@continue(in_array($o->stage, $skip ?? [], true))<option value="s{{ $o->id }}" @selected((int) ($now ?? 0) === (int) $o->id)>{{ $o->name }}</option>@endforeach
