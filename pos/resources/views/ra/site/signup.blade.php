@extends('ra.site.layout')
@section('title','Start your free trial')
@section('content')
<div class="form-card">
    @include('ra.site._progress', ['step' => 1])
    <div class="eyebrow">{{ $adv ? 'Free for 30 days' : 'Free for one month' }}</div>
    <h1>Create your shop</h1>
    @if($adv)
    <p class="small" style="margin:0 0 20px" id="adv-terms">Free until {{ $adv['trial_end']->format('j F Y') }}. Cancel by {{ $adv['no_charge_until']->format('j F Y') }} and pay nothing. Otherwise on {{ $adv['first_collect']->format('j F Y') }} we collect {{ $price }} in advance for {{ $adv['first_period_start']->format('j F Y') }} to {{ $adv['first_period_end']->format('j F Y') }} (not for the trial). Cancel by {{ $adv['trial_end']->format('j F Y') }} and it is refunded. After the trial, cancelling needs 30 days' notice.</p>
    @else
    <p class="small" style="margin:0 0 20px">Then {{ $price }} a month. You can cancel before your first payment and pay nothing.</p>
    @endif
    @include('ra.site._errors')
    <form method="POST" action="{{ route('ra.trial.submit') }}" novalidate>
        @csrf
        <div class="field"><label for="shop_name">Shop name</label><input id="shop_name" name="shop_name" value="{{ old('shop_name') }}" required maxlength="160" autocomplete="organization"></div>
        <div class="field">
            <label for="slug">Short name for your shop</label>
            <input id="slug" name="slug" value="{{ old('slug') }}" required maxlength="40" autocapitalize="none" spellcheck="false" aria-describedby="slug-hint" pattern="[a-z0-9-]{3,40}">
            <div id="slug-hint" class="hint" aria-live="polite">Used in your shop's links. Lowercase letters, numbers and hyphens, for example <b>smith-phone-repairs</b>.</div>
        </div>
        <div class="field">
            <label for="business_mode">What kind of shop is it?</label>
            <select id="business_mode" name="business_mode" required>
                <option value="retail" @selected(old('business_mode','retail')==='retail')>Retail: I sell and repair for the public</option>
                <option value="trade" @selected(old('business_mode')==='trade')>Trade: I sell to other businesses</option>
                <option value="both" @selected(old('business_mode')==='both')>Both retail and trade</option>
            </select>
        </div>
        @if(\App\Services\RaStarterMenus::available())
        <div class="field" data-trade-focus @if(!in_array(old('business_mode'), ['trade','both'], true)) hidden @endif>
            <label for="trade_focus">What do you mainly sell to other businesses?</label>
            <select id="trade_focus" name="trade_focus">
                <option value="parts" @selected(old('trade_focus','parts')==='parts')>Parts and accessories</option>
                <option value="devices" @selected(old('trade_focus')==='devices')>Phones and other devices</option>
            </select>
            <div class="hint">This sets up your first menu and stock pages. You can change what you sell later.</div>
        </div>
        <script>(function(){var m=document.getElementById('business_mode'),f=document.querySelector('[data-trade-focus]');if(!m||!f)return;m.addEventListener('change',function(){f.hidden=m.value==='retail';});})();</script>
        @endif
        <div class="row2">
            <div class="field"><label for="owner_name">Your name</label><input id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required maxlength="100" autocomplete="name"></div>
            <div class="field"><label for="phone">Phone (optional)</label><input id="phone" name="phone" value="{{ old('phone') }}" maxlength="40" autocomplete="tel" inputmode="tel"></div>
        </div>
        @if(\App\Services\RaHostingAutoSetup::enabled())
        @if(\App\Services\Domains\RaEnom::signupOpen())
        <fieldset class="field" id="domain-choice"><legend>Domain</legend>
            <label><input type="radio" name="domain_choice" value="existing" @checked(old('domain_choice', 'existing') === 'existing')> I already have a domain</label>
            <label><input type="radio" name="domain_choice" value="new" @checked(old('domain_choice') === 'new')> I want a new domain</label>
        </fieldset>
        @endif
        <div class="field" id="domain-field"><label for="domain">Your shop's domain (optional)</label><input id="domain" name="domain" value="{{ old('domain') }}" maxlength="190" autocomplete="url" inputmode="url" placeholder="yourshop.co.uk" aria-describedby="domain-hint"></div>
        <div class="hint" id="domain-hint">If your domain is hosted with us, we check it belongs to your shop, then set up your POS at pos.yourshop.co.uk and a test website at testweb.yourshop.co.uk. Your current website and email stay as they are. You can use POS straight away on our address.</div>
        @endif
        @if(\App\Services\RaShopVerification::enabled())
        <div class="row2" id="verify-fields">
            <div class="field"><label for="company_number">Company number (optional)</label><input id="company_number" name="company_number" value="{{ old('company_number') }}" maxlength="20" autocomplete="off"></div>
            <div class="field"><label for="postcode">Shop postcode (optional)</label><input id="postcode" name="postcode" value="{{ old('postcode') }}" maxlength="12" autocomplete="postal-code"></div>
        </div>
        <div class="hint">We check your business details before your shop opens. Retail shops that pass are ready straight away; otherwise our team reviews them, usually within one working day.</div>
        @endif
        <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"><div class="hint">You will sign in with this email. We send a link to confirm it.</div></div>
        <div class="row2">
            <div class="field"><label for="password">Password (12+ characters)</label><input id="password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
            <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div>
        </div>
        <label class="check"><input type="checkbox" name="terms" value="1" @checked(old('terms'))><span>@if($adv)I agree to the trial terms: 30 days free; {{ $price }} collected on {{ $adv['first_collect']->format('j F Y') }} in advance for {{ $adv['first_period_start']->format('j F Y') }} to {{ $adv['first_period_end']->format('j F Y') }}, then {{ $price }} for each following 30 days, collected 10 days before each period, until I cancel with 30 days' notice. Cancelling by {{ $adv['no_charge_until']->format('j F Y') }} costs nothing; cancelling by {{ $adv['trial_end']->format('j F Y') }} refunds the advance payment.@else I agree to the trial terms: one month free, then {{ $price }} a month for the POS plan, charged monthly until I cancel. I can cancel before my first payment and pay nothing.@endif I also agree to the <a href="{{ route('ra.legal.terms') }}" target="_blank" rel="noopener" id="terms-link">Terms of service</a> and have read the <a href="{{ route('ra.legal.privacy') }}" target="_blank" rel="noopener" id="privacy-link">Privacy policy</a>.</span></label>
        <button class="btn big" type="submit" style="width:100%">Continue</button>
    </form>
    <p class="small" style="margin-top:16px">Already have an account? <a href="{{ route('ra.login') }}">Sign in</a></p>
</div>
<script>
(function(){
  var name=document.getElementById('shop_name'), slug=document.getElementById('slug'), hint=document.getElementById('slug-hint'), touched=!!slug.value, t;
  function tidy(v){return v.toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,40);}
  function check(){
    clearTimeout(t); var v=slug.value; if(!v){return;}
    t=setTimeout(function(){
      fetch(@json(route('ra.trial.slug'))+'?slug='+encodeURIComponent(v),{headers:{'Accept':'application/json'}}).then(function(r){return r.json();}).then(function(d){
        hint.className='hint '+(d.ok?'ok':'bad'); hint.textContent=d.ok?'That short name is available.':d.message;
      }).catch(function(){});
    },300);
  }
  name.addEventListener('input',function(){ if(!touched){ slug.value=tidy(name.value); check(); } });
  slug.addEventListener('input',function(){ touched=true; check(); });
})();
</script>
@endsection
