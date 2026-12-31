@php $isPerson = $who instanceof \App\Models\Contact; $extra = \App\Services\OtherEmails::of($who); $may = $u->can_('clients.edit'); @endphp
@foreach($extra as $e)<div class="small" style="overflow-wrap:anywhere">{{ $e->email }}
@if($may)<form method="post" action="{{ route('clients.emails.main', [$client, $e]) }}" style="display:inline">@csrf @method('put')@if($isPerson)<input type="hidden" name="contact" value="{{ $who->id }}">@endif<button class="btn ghost sm" aria-label="Make {{ $e->email }} the main address">Make main</button></form>
<form method="post" action="{{ route('clients.emails.remove', [$client, $e]) }}" style="display:inline">@csrf @method('delete')@if($isPerson)<input type="hidden" name="contact" value="{{ $who->id }}">@endif<button class="btn ghost sm" aria-label="Remove {{ $e->email }}">Remove</button></form>@endif</div>@endforeach
@if($may)<details><summary class="small">Add an email</summary>
<form method="post" action="{{ route('clients.emails', $client) }}" style="margin-top:8px">@csrf @if($isPerson)<input type="hidden" name="contact" value="{{ $who->id }}">@endif
<div class="field"><label for="{{ $k }}more">{{ $isPerson ? 'Another email for '.$who->name : 'Another email for the business' }}</label><input id="{{ $k }}more" name="email" type="email" maxlength="190" required></div><button class="btn sm">Add</button></form></details>@endif
