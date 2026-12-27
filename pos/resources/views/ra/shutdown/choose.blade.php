@extends('ra.layout')
@section('title','Close or reopen my POS')
@section('content')
<style>.reopen .way{border-top:1px solid #d9e2ec;margin-top:20px;padding-top:18px}.reopen h2{font-size:18px;margin:0 0 6px}.reopen .way p{margin:0 0 12px}.reopen .btn{display:flex;align-items:center;justify-content:center;width:100%;min-height:46px;box-sizing:border-box}</style>
<div class="reopen">
<h1>Close or reopen my POS</h1>
<div class="way"><h2>Close my POS</h2>
<p>Sign in with your normal owner sign-in. You then choose what happens to your website and confirm. Nothing is deleted.</p>
<a class="btn" href="{{ route('ra.shutdown') }}">Shut down my POS</a></div>
<div class="way"><h2>Reopen my POS</h2>
<p>Use your backup code or your owner sign-in.</p>
<a class="btn" href="{{ route('ra.reopen') }}">Reopen my POS</a></div>
<p class="footnote"><a href="{{ route('login') }}">Back to sign in</a></p>
</div>
@endsection
