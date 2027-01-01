@extends('ra.layout')
@section('title', 'Merge accounts')
@section('topbar', 'Merge accounts')
@section('content')
<div class="pagehead"><h1>Merge accounts</h1></div>
@include('ra.phones._nav')
<div class="card">
<p>Choose the account to move from. Review the destination and confirm separately on its account page.</p>
<ul>
@forelse($accounts as $account)
<li><a href="{{ route('ra.accounts.show', ['id' => $account->id, 'merge' => 1]) }}#merge-account">{{ $account->name }} · #{{ $account->id }}</a></li>
@empty
<li>No active accounts.</li>
@endforelse
</ul>
{{ $accounts->links() }}
</div>
@endsection
