<form method="POST" action="{{ route('ra.features.plan', $plan ? ['plan' => $plan->id] : []) }}">@csrf
    <p><label>Plan name <input name="name" maxlength="100" required value="{{ $plan?->name }}"></label></p>
    <fieldset>
        <legend>Included features</legend>
        @foreach($features as $key => $info)
            <p><label><input type="checkbox" name="features[]" value="{{ $key }}" @checked($plan && $entitlements->get($plan->id, collect())->contains('feature', $key))> {{ $info['name'] }}</label></p>
        @endforeach
    </fieldset>
    <button class="btn" type="submit">{{ $plan ? 'Save plan' : 'Create plan' }}</button>
</form>
