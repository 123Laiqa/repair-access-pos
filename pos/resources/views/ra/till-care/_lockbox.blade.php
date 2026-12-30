{{-- The unlock box: a page on its own, and dropped over the current page by _lock.blade.php so a basket is not lost. --}}
<div class="sl" id="sl-box">
<style>.sl{max-width:420px;margin:8vh auto;background:#fff;border:1px solid #c9d6e3;border-radius:16px;padding:28px;color:#172e43;font-family:inherit}.sl h1{font-size:24px;margin:0 0 4px}.sl p{margin:0 0 14px;color:#4c5e6b;line-height:1.5}.sl label{display:block;font-weight:600;margin:14px 0 6px}.sl input,.sl select{width:100%;box-sizing:border-box;min-height:48px;border:1px solid #8496a8;border-radius:10px;padding:0 12px;font-size:18px;background:#fff;color:inherit}.sl button{width:100%;min-height:48px;margin-top:16px;border:0;border-radius:10px;background:#1561ba;color:#fff;font-weight:700;font-size:16px;cursor:pointer}.sl button.q{background:#fff;color:#125196;border:1px solid #b9c9da}.sl details{border-top:1px solid #dde5ed;margin-top:20px;padding-top:14px}.sl summary{cursor:pointer;font-weight:600;min-height:32px;color:#125196}.sl .er{color:#991b1b;font-weight:600;margin:10px 0 0}.sl :focus-visible{outline:3px solid #1561ba;outline-offset:2px}</style>
<h1>Screen locked</h1><p>{{ $name }}</p>
<form method="POST" action="{{ route('ra.lock.open') }}" data-sl="open" autocomplete="off">@csrf
<label for="sl-secret">{{ $hasPin ? 'Your PIN or password' : 'Your password' }}</label><input id="sl-secret" name="secret" type="password" data-eye-on maxlength="200" required autofocus autocomplete="off">
<p class="er" role="alert" @if(!$errors->has('secret')) hidden @endif>{{ $errors->first('secret') }}</p>
<button>Unlock</button></form>
@if($others->isNotEmpty())
<details @if($errors->has('pin') || $errors->has('user_id')) open @endif><summary>Someone else is using this till</summary>
<form method="POST" action="{{ route('ra.lock.switch') }}" data-sl="switch" autocomplete="off">@csrf
<label for="sl-who">Name</label><select id="sl-who" name="user_id" required><option value="">Choose your name</option>@foreach($others as $o)<option value="{{ $o->id }}" @selected((int) old('user_id') === (int) $o->id)>{{ $o->name }}</option>@endforeach</select>
<label for="sl-pin">Your PIN</label><input id="sl-pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="off">
<p class="er" role="alert" @if(!$errors->has('pin') && !$errors->has('user_id')) hidden @endif>{{ $errors->first('pin') ?: $errors->first('user_id') }}</p>
<p style="margin-top:12px">{{ $name }} will be signed out, and anything not saved on this screen is lost.</p>
<button>Change person</button></form></details>
@endif
<form method="POST" action="{{ route('ra.logout') }}">@csrf<button class="q">Log out</button></form>
</div>
