@php $f = fn ($k, $d = '') => old($k, isset($v) ? ($v->$k ?? $d) : $d); @endphp
<form method="POST" action="{{ $action }}" class="grid">@csrf
<label>Title <input name="title" maxlength="160" required value="{{ $f('title') }}"></label>
<label>Feature <select name="feature_key"><option value="">None</option>
@foreach($topics as $key => $name)<option value="{{ $key }}" @selected(old('feature_key', $a->feature_key ?? '') === $key)>{{ $name }}</option>@endforeach</select></label>
<label>Customer guide (shown to shop staff once approved) <textarea name="customer_body" rows="12" maxlength="20000" required>{{ $f('customer_body') }}</textarea></label>
<label>Frontend handover notes (Super Admin only) <textarea name="frontend_notes" rows="5" maxlength="20000" placeholder="Pages, views, routes, who can open them">{{ $f('frontend_notes') }}</textarea></label>
<label>Backend handover notes (Super Admin only) <textarea name="backend_notes" rows="6" maxlength="20000" placeholder="Code, storage, switches, access, how to test, how to roll back">{{ $f('backend_notes') }}</textarea></label>
<label><input type="checkbox" name="delivery_unverified" value="1" @checked(old('delivery_unverified', isset($a) && !$a->delivery_verified))> Email or message delivery for this feature hasn't been tested yet</label>
<label>What changed (optional) <input name="change_note" maxlength="255" value="{{ old('change_note') }}"></label>
<button class="btn primary">{{ $button }}</button>
</form>
