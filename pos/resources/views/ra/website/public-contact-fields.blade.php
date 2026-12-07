@if(auth()->user()?->ra_role === 'owner' && auth()->user()?->ra_status === 'active')
@php($contact = \App\Services\RaStorefrontPublicContact::saved((int) auth()->user()->ra_shop_id))
@if(old('public_contact_action') && $errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="card">
    <h2>Public contact details</h2>
    <p>These details appear on your customer website. Blank fields use the main branch address and its published contact details.</p>
    <form method="post" action="{{ route($contactRoute ?? 'ra.website.page-copy.update') }}" class="form-grid">
        @csrf
        @method('PUT')
        <input type="hidden" name="public_contact_action" value="contact">
        <input type="hidden" name="public_contact_revision" value="{{ \App\Services\RaStorefrontPublicContact::revision($contact) }}">
        <label>Public address<textarea name="address" maxlength="500">{{ old('address', $contact['address'] ?? '') }}</textarea></label>
        <label>Public phone<input name="phone" type="tel" maxlength="40" value="{{ old('phone', $contact['phone'] ?? '') }}"></label>
        <label>Public email<input name="email" type="email" maxlength="254" value="{{ old('email', $contact['email'] ?? '') }}"></label>
        <label>Opening hours<textarea name="opening_hours" maxlength="1000">{{ old('opening_hours', $contact['opening_hours'] ?? '') }}</textarea></label>
        <label>Official website<input name="website" type="url" placeholder="https://" maxlength="500" value="{{ old('website', $contact['website'] ?? '') }}"></label>
        <button class="btn primary" type="submit">Save public contact details</button>
    </form>
</div>
@php($publicBranches = \App\Services\RaStorefrontPublicContact::branchEditor((int) auth()->user()->ra_shop_id))
<div class="card">
    <h2>Branch contact details on the website</h2>
    @if($publicBranches['available'])
        <p>Choose which details to publish from each branch record. <a href="{{ url('/pos/branches') }}">Edit branch contact details</a></p>
        @foreach($publicBranches['rows'] as $branch)
            <form method="post" action="{{ route($contactRoute ?? 'ra.website.page-copy.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="public_contact_action" value="branch">
                <input type="hidden" name="branch_id" value="{{ $branch['id'] }}">
                <input type="hidden" name="public_contact_revision" value="{{ $branch['revision'] }}">
                <fieldset><legend>{{ $branch['name'] }}</legend>
                    @foreach(['phone'=>'Phone','email'=>'Email','opening_hours'=>'Opening hours'] as $key=>$label)
                        <label><input name="fields[]" type="checkbox" value="{{ $key }}" @checked(in_array($key, $branch['selected'], true))> {{ $label }}</label>
                    @endforeach
                    <button class="btn" type="submit">Save branch publication</button>
                </fieldset>
            </form>
        @endforeach
    @else
        <p>Branch contact publication is turned off in Manage Features.</p>
    @endif
</div>
@endif
