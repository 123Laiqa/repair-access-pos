@php
    $T = \App\Services\Grow\TradeJoin::class;
    $v = fn ($k) => is_string($in[$k] ?? null) ? $in[$k] : '';
@endphp
<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Trade account at {{ $shop }}</title>
<style>*{box-sizing:border-box}body{font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:#fff;color:#17212b}main{max-width:620px;margin:0 auto;padding:28px 20px 60px}h1{font-size:30px;line-height:1.2;margin:.3em 0}h2{font-size:20px;margin:36px 0 4px}label.f{display:block;font-weight:600;margin:16px 0 0}label.f small{font-weight:400;color:#4c5e6b}
input:not([type=checkbox]),select,textarea{display:block;width:100%;margin-top:6px;padding:12px;border:1px solid #8496a6;border-radius:8px;font:inherit;background:#fff;color:inherit}textarea{min-height:110px}input:focus-visible,select:focus-visible,textarea:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid #12568d;outline-offset:2px}
.t{display:flex;gap:10px;align-items:flex-start;min-height:44px;padding:10px 0}.t input{width:20px;height:20px;margin:2px 0 0;flex:none}.g{display:grid;grid-template-columns:1fr 1fr;gap:0 16px;border:0;padding:0;margin:8px 0 0}button{margin-top:20px;min-height:50px;padding:0 28px;border:0;border-radius:8px;background:#17212b;color:#fff;font:600 16px system-ui,sans-serif;cursor:pointer}.bad{border:1px solid #b3261e;color:#8c1d18;border-radius:8px;padding:4px 16px;margin:16px 0}.hp{position:absolute;left:-9999px}@media(max-width:440px){.g{grid-template-columns:1fr}}</style></head><body><main>
<a href="/">Back to {{ $shop }}</a>
@if($sent)<h1>Thank you</h1><p role="status">{{ $shop }} has your details and will contact you.</p>
@else<h1>Ask for a trade account</h1><p>{{ $intro ?: 'For repair shops and phone sellers. Tell us about your business and what you need.' }}</p>
@if($bad)<div class="bad" role="alert"><ul>@foreach($bad as $b)<li>{{ $b }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ $T::PATH }}">@csrf
<h2>Your business</h2>
<label class="f">Business name<input name="company" maxlength="160" required autocomplete="organization" value="{{ $v('company') }}"></label>
<label class="f">Your name<input name="contact" maxlength="100" required autocomplete="name" value="{{ $v('contact') }}"></label>
<label class="f">Email<input type="email" name="email" maxlength="190" required autocomplete="email" value="{{ $v('email') }}"></label>
<label class="f">Phone number<input type="tel" name="phone" maxlength="40" required autocomplete="tel" value="{{ $v('phone') }}"></label>
<label class="f">Shop address <small>(if you have one)</small><input name="address" maxlength="300" autocomplete="street-address" value="{{ $v('address') }}"></label>
<label class="f">Company number <small>(if you have one)</small><input name="company_number" maxlength="20" value="{{ $v('company_number') }}"></label>
<label class="f">VAT number <small>(if you have one)</small><input name="vat_number" maxlength="32" value="{{ $v('vat_number') }}"></label>
<h2>What you need</h2>
<fieldset class="g"><legend class="hp">What you need</legend>@foreach($T::WANTS as $k => $n)<label class="t"><input type="checkbox" name="wants[]" value="{{ $k }}" @checked(in_array($k, (array) ($in['wants'] ?? []), true))>{{ $n }}</label>@endforeach</fieldset>
<label class="f">Which brands or models?<input name="brands" maxlength="200" value="{{ $v('brands') }}"></label>
<label class="f">About how much would you spend each month?<select name="spend"><option value="">Choose</option>@foreach($T::SPEND as $o)<option @selected($v('spend') === $o)>{{ $o }}</option>@endforeach</select></label>
<label class="f">How would you like to get your orders?<select name="get"><option value="">Choose</option>@foreach($T::GET as $o)<option @selected($v('get') === $o)>{{ $o }}</option>@endforeach</select></label>
<label class="f">Anything else?<textarea name="more" maxlength="1000">{{ $v('more') }}</textarea></label>
<label class="hp" aria-hidden="true">Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label>
<label class="t"><input type="checkbox" name="agree" value="1" required><span>{{ $shop }} can use these details to contact me about a trade account.</span></label>
<button>Send</button></form>@endif
</main></body></html>
