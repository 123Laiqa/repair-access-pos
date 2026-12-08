@extends('ra.layout')
@section('title','Stripe Payment Settings')
@section('topbar','Stripe payment settings')
@section('content')
<div class="pagehead">
    <div>
        <div class="eyebrow">Retail POS payments</div>
        <h1>Stripe payment settings</h1>
        <p class="sub">Save the matching Stripe keys, check this installation, then enable the approved mode.</p>
    </div>
</div>

<div class="card">
    <h2>1. Save keys for this shop</h2>

    @if($errors->any())
        <div style="color:#b42318;margin-bottom:16px">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('ra.stripe.settings.save') }}" autocomplete="off">
        @csrf

        <div class="field">
            <label for="stripe_pk">Publishable Key</label>
            <input id="stripe_pk" type="text" name="publishable_key"
                   placeholder="pk_test_... or pk_live_..."
                   autocomplete="off" spellcheck="false" required>
        </div>

        <div class="field">
            <label for="stripe_sk">Secret Key</label>
            <input id="stripe_sk" type="password" name="secret_key"
                   placeholder="Leave blank to keep the saved secret key"
                   autocomplete="new-password" spellcheck="false">
        </div>
        <div class="field">
            <label for="stripe_webhook">Webhook signing secret</label>
            <input id="stripe_webhook" type="password" name="webhook_secret" placeholder="whsec_…" autocomplete="new-password" spellcheck="false">
            <small class="field-help">Register the matching endpoint with Stripe and enter its signing secret. Leave blank to retain a previously saved secret for this mode.</small>
        </div>

        <p class="tiny">Both keys must belong to the same Stripe mode. This installation supports standard pk_test_ / sk_test_ or pk_live_ / sk_live_ key pairs. Saving or replacing keys keeps new online payments disabled.</p>
        <button class="btn" type="submit">Save Stripe Keys</button>
    </form>
</div>

<div class="card" style="margin-top:18px">
    <h2>2. Review local readiness</h2>
    <div class="retail-warning">These are local checks only. No request is sent to Stripe, and this page does not verify the account, key permissions, webhook registration or a payment. Provider acceptance must be completed separately before enabling payments.</div>
    @foreach(['test'=>'Test','live'=>'Live'] as $mode=>$label)
        @php
            $state = $readiness->get($mode);
            $credentialLabels = ['publishable_key'=>'Publishable key', 'secret_key'=>'Secret key', 'webhook_secret'=>'Webhook signing secret'];
            $statusLabels = ['missing'=>'Not saved', 'saved'=>'Saved; local format check passed', 'invalid'=>'Needs replacement: format or mode mismatch', 'unreadable'=>'Needs replacement: saved value cannot be read'];
        @endphp
        <section aria-labelledby="stripe-{{ $mode }}-status" style="margin-top:22px">
        <h3 id="stripe-{{ $mode }}-status">{{ $label }} mode</h3>
        <p><strong>{{ $state['available'] ? 'New online checkout is enabled locally' : 'New online checkout is unavailable' }}</strong>
            · Shop switch {{ $state['shop_enabled'] ? 'on' : 'off' }}</p>
        <ul>@foreach($credentialLabels as $field=>$fieldLabel)
            <li>{{ $fieldLabel }}: {{ $statusLabels[$state['credentials'][$field]] }}</li>
        @endforeach</ul>
        @if($state['webhook_endpoint'])
            <p class="tiny">Register this exact endpoint in the matching Stripe mode and use that endpoint’s signing secret: <code style="overflow-wrap:anywhere">{{ $state['webhook_endpoint'] }}</code></p>
        @else
            <p class="retail-warning">The webhook endpoint is unavailable until this installation has a trusted HTTPS application URL.</p>
        @endif
        @if(count($state['activation_blockers']))
            <div class="retail-warning"><strong>Before this mode can be enabled:</strong><ul>
                @foreach($state['activation_blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach
            </ul></div>
        @elseif(!$state['shop_enabled'])
            <p>Local prerequisites pass. The shop switch stays off until the owner confirms the separate provider setup and acceptance checks.</p>
        @endif
        @if($state['has_settings'] && ($state['shop_enabled'] || $state['can_enable']))
        <form method="POST" action="{{ route('ra.stripe.settings.enabled') }}" style="margin-bottom:18px">@csrf
            <input type="hidden" name="mode" value="{{ $mode }}">
            @if($state['shop_enabled'])<input type="hidden" name="enabled" value="0"><button class="btn soft">Disable new {{ $label }} payments</button>
            @else
            <input type="hidden" name="enabled" value="1"><label style="display:flex;align-items:flex-start;gap:8px"><input type="checkbox" name="acceptance_confirmed" value="1" style="width:auto;min-height:0;flex:none" required> The matching provider setup and acceptance checks have been approved for this installation.</label><button class="btn">Enable approved {{ $label }} payments</button>
            @endif
        </form>
        @endif
        </section>
    @endforeach
    <p class="tiny">Saving keys keeps new payments disabled. Deployment approval, matching webhook registration and provider acceptance are separate steps. Test mode can only post to an isolated testing, local or staging installation. No terminal or cash-drawer provider is selected by these settings.</p>
    <p><a href="{{ route('ra.stripe.payments.index') }}">Review online payment attempts</a></p>
</div>
@php
  $raLinkShop = (int) auth()->user()->ra_shop_id;
  $raLinkSaved = \Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'payment_link_minutes') ? \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', $raLinkShop)->value('payment_link_minutes') : null;
  $raLinkEffective = app(\App\Services\RaStripePaymentService::class)->linkMinutes($raLinkShop);
  $raLinkChoices = [35 => '35 minutes', 45 => '45 minutes (standard)', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 480 => '8 hours', 720 => '12 hours', 1380 => '23 hours (longest allowed)'];
@endphp
@if(auth()->user()->ra_role === 'owner')
<div class="card" style="margin-top:18px" id="payment-link-expiry">
<h2>How long payment links stay open</h2>
<p class="sub">Applies to new card payment links and online checkout sessions. Stock is held for the same time. Links already sent keep the time they were created with.</p>
<form method="POST" action="{{ route('ra.stripe.settings.link-expiry') }}" class="form-grid">@csrf
<div class="field"><label for="ra-link-minutes">Link lifetime</label><select id="ra-link-minutes" name="payment_link_minutes"><option value="" @selected($raLinkSaved === null)>Standard ({{ \App\Services\RaStripePaymentService::LINK_DEFAULT_MINUTES }} minutes)</option>@foreach($raLinkChoices as $v => $l)<option value="{{ $v }}" @selected((int) $raLinkSaved === $v && $raLinkSaved !== null)>{{ $l }}</option>@endforeach
@if($raLinkSaved !== null && !array_key_exists((int) $raLinkSaved, $raLinkChoices))<option value="{{ $raLinkSaved }}" selected>{{ $raLinkSaved }} minutes</option>@endif</select>
<small class="field-help">Stripe allows between 35 minutes and 24 hours; the POS keeps a small margin. Currently: {{ $raLinkEffective }} minutes.</small></div>
<div class="field"><label>&nbsp;</label><button class="btn soft" type="submit">Save link lifetime</button></div>
</form>
</div>
@endif
@endsection
