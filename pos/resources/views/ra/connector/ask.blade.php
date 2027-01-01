@extends('ra.mfa._shell')
@section('title', isset($no) ? 'Not connected' : 'Connect '.$name)
@section('body')
@if(isset($no))
<h1>Not connected</h1>
<p class="sub">{{ $no }}</p>
<a class="btn" href="{{ !empty($manage) ? route('ra.connector') : route('ra.home') }}" style="text-align:center;line-height:44px;text-decoration:none">{{ !empty($manage) ? 'Open the page in the POS' : 'Go to the POS' }}</a>
@else
<h1>Connect {{ $name }} to {{ $shop }}?</h1>
@if($local)<p class="sub"><b>This connects a program on this computer, called “{{ $program }}”.</b> Say yes only if you just started this yourself.</p>@endif
<p class="sub">You are signed in as {{ $user->name }}. {{ $name }} will be able to do what your own login can do, and nothing more.</p>
<ul style="padding-left:18px;line-height:1.5;margin:0 0 16px">
@if($pilot ?? false)
<li>Only shop, branch and role are shared. Owners and managers can preview anonymous repair drafts. No saves, messages, customer details or financial actions.</li>
@else
<li>It asks before it saves.</li>
@if($name==='ChatGPT')
<li>Financial reports, payments, refunds, deletes and messages are not available through ChatGPT.</li>
<li>{{ $see ? 'Exact customer match status, permitted stock counts and repair status may be sent to ChatGPT. Customer record changes, non-anonymous booking and estimate drafts need your own POS tap.' : 'Customer matches, stock counts and repair status are off. The owner can allow limited access.' }}</li>
@else
<li>Payments, refunds, deletes and messages to customers wait for your tap in the POS.</li>
<li>{{ $see ? 'It can see the customers, stock, costs and sales that your login can see. They are sent to '.$name.' to answer. The owner can turn that off.' : 'It can’t see customer details, stock counts or sales. The owner can change that.' }}</li>@endif
@endif
<li>You can disconnect at any time in Plugins.</li>
</ul>
<form method="POST" action="{{ route('ra.connector.allow') }}">@csrf<input type="hidden" name="ask" value="{{ $ask }}">
<button class="btn" name="yes" value="1" type="submit">Yes, connect</button>
<button class="btn" name="yes" value="0" type="submit" style="margin-top:10px;background:#fff;color:#172e43;border:1px solid #c9d3df">No</button></form>
@endif
@endsection
