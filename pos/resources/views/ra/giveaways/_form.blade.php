@php $v = fn ($k, $d = '') => old($k, isset($g) ? ($g->$k ?? $d) : $d); $dt = fn ($k) => old($k, isset($g) && $g->$k ? \Carbon\Carbon::parse($g->$k)->format('Y-m-d\TH:i') : ''); @endphp
<form method="POST" action="{{ $action }}" class="grid">@csrf
<label>Name of the giveaway <input name="title" maxlength="120" required value="{{ $v('title') }}" placeholder="Christmas giveaway"></label>
<label>Prizes, one per line <textarea name="prizes" rows="3" maxlength="2000" required placeholder="Refurbished iPhone 13&#10;£50 repair voucher">{{ $v('prizes') }}</textarea></label>
<label>Local winners <input name="local_winners" type="number" min="0" max="{{ config('ra_giveaways.max_winners') }}" required value="{{ $v('local_winners', 3) }}"></label>
<label>UK-wide winners <input name="uk_winners" type="number" min="0" max="{{ config('ra_giveaways.max_winners') }}" required value="{{ $v('uk_winners', 2) }}"></label>
<label>Local postcode areas <input name="local_areas" maxlength="255" value="{{ $v('local_areas', $suggestedArea ?? '') }}" placeholder="BB11 BB12 or BB">
<small class="field-help">Postcode districts (BB11) or whole areas (BB). Local winners are drawn only from entrants here.</small></label>
<label>Minimum age (optional) <input name="min_age" type="number" min="13" max="25" value="{{ $v('min_age', 18) }}"></label>
<label>Other eligibility (optional) <textarea name="eligibility" rows="2" maxlength="600" placeholder="Staff and their families can't enter.">{{ $v('eligibility') }}</textarea></label>
<label>Collecting the prize (optional) <textarea name="pickup_rule" rows="2" maxlength="400" placeholder="Local prizes are collected from the shop within 30 days. UK-wide prizes are posted free.">{{ $v('pickup_rule') }}</textarea></label>
<label>Opens <input name="starts_at" type="datetime-local" required value="{{ $dt('starts_at') }}"></label>
<label>Closes <input name="ends_at" type="datetime-local" required value="{{ $dt('ends_at') }}"></label>
<button class="btn primary" type="submit">{{ $button }}</button></form>
