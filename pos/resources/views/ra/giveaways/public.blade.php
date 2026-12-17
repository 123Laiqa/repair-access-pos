<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $g->title }} · {{ $shopName }}</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;margin:0;background:#f5f7fa;color:#17212b}main{max-width:640px;margin:0 auto;padding:24px 16px}
.card{background:#fff;border:1px solid #d6e0ea;border-radius:14px;padding:18px;margin-bottom:16px}h1{margin:.2em 0}label{display:block;margin:10px 0}
input[type=text],input[type=email]{width:100%;padding:10px;border:1px solid #b8c6d4;border-radius:8px;font-size:16px;box-sizing:border-box}
button{background:#12568d;color:#fff;border:0;border-radius:8px;padding:12px 18px;font-size:16px;cursor:pointer}.muted{color:#4c5e6b}.ok{background:#e7f6ec;border-color:#8cc9a0}
.err{color:#a3261b}.hp{position:absolute;left:-9999px}ol li{margin-bottom:6px}</style></head><body><main>
<p class="muted">{{ $shopName }}</p><h1>{{ $g->title }}</h1>
@if($entered)<div class="card ok" role="status"><strong>Thanks, you're entered.</strong> If you win, we'll email you after the giveaway closes.</div>@endif
<div class="card"><h2>Terms</h2><ol>@foreach(preg_split('/\R/', (string) $g->terms_snapshot) as $line)<li>{{ $line }}</li>@endforeach</ol></div>
@if($g->status !== 'open')
<div class="card"><p><strong>This giveaway has closed.</strong> Thanks to everyone who entered.</p></div>
@elseif(now()->lt(\Carbon\Carbon::parse($g->starts_at)))
<div class="card"><p>Entries open {{ \Carbon\Carbon::parse($g->starts_at)->format('j F Y, H:i') }}.</p></div>
@elseif(!$entered)
<div class="card"><h2>Enter for free</h2>
@if($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('ra.giveaways.enter', $g->public_token) }}">@csrf
<label>Your name <input type="text" name="name" maxlength="80" required autocomplete="name" value="{{ old('name') }}"></label>
<label>Email <input type="email" name="email" maxlength="190" required autocomplete="email" value="{{ old('email') }}"></label>
<label>Postcode <input type="text" name="postcode" maxlength="10" required autocomplete="postal-code" value="{{ old('postcode') }}"></label>
<label class="hp" aria-hidden="true">Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
@if($g->min_age)<label><input type="checkbox" name="age_ok" value="1" required> I'm {{ $g->min_age }} or over</label>@endif
<label><input type="checkbox" name="agree_terms" value="1" required> I've read the terms above</label>
<label><input type="checkbox" name="filming_ok" value="1"> Optional: if I win, I'm open to being asked about filming or photos when I collect my prize</label>
<button type="submit">Enter the giveaway</button></form>
<p class="muted">Your entry is private. We use it only to run this giveaway and contact the winners.</p></div>
@endif
</main></body></html>
