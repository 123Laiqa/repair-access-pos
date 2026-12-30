<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Repair quotations | {{ $shopName }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f6f8f5;color:#193024;font:1rem/1.5 system-ui,sans-serif}header,main{max-width:60rem;margin:auto;padding:1.25rem}header{display:flex;justify-content:space-between;border-bottom:1px solid #ced7ce;gap:1rem}a{color:#195532}h1{line-height:1.15}section{padding:1.25rem;background:white;border-radius:.75rem;margin:1rem 0}label{display:block;margin:1rem 0}input,select,textarea,button{display:block;border:1px solid #8d9d90;border-radius:.35rem;padding:.55rem;font:inherit;width:min(100%,32rem)}button{background:#185533;color:white;width:auto;cursor:pointer}ul{padding:0;list-style:none}li:not(:last-child){border-bottom:1px solid #e4e8e4}li a{display:block;padding:.6rem .25rem}h2{margin-bottom:.25rem}nav{display:flex;gap:1.5rem}.notice{padding:.75rem 1rem;border-left:3px solid #20673f;background:#ebf4ed}
</style></head><body>
<header><strong>{{ $shopName }}</strong><a href="{{ ($signedTestweb ?? false) ? '/' : '/shop/' }}">Return to shop</a></header>
<main><h1>Ask for a repair quotation</h1>
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<section aria-label="Form errors"><strong>Check your details</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
@if($services->isNotEmpty())
<section><h2>{{ \App\Services\ShopRepairQuotations::modelLabel($services->first()->brand,$services->first()->model) }}</h2><p>The shop will review your request and contact you with a price.</p>
<form method="post" action="{{ route('storefront.repair-quotes.send',['model'=>$filter['model']],false) }}">@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',$requestKey) }}">
<label>Repair service<select name="offer" required><option value="">Choose a service</option>
@foreach($services as $service)<option value="{{ $service->id }}" @selected((string)old('offer',$filter['offer'] ?? '') === (string)$service->id)>{{ $service->service }}</option>@endforeach
</select></label><label>Branch<select name="branch" required>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)old('branch') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
<label>{{ ($signedTestweb ?? false) ? 'Full name' : 'Your name' }}<input name="name" required minlength="2" maxlength="120" autocomplete="name" value="{{ old('name') }}"></label>
<label>Email address<input name="email" required maxlength="254" type="email" autocomplete="email" value="{{ old('email') }}"></label>
<label>More details (optional)<textarea name="message" maxlength="2000" rows="3">{{ old('message') }}</textarea></label>
<button type="submit">Request quotation</button></form></section>
@endif
<section><h2>Choose a model</h2><form method="get" action="{{ route('storefront.repair-quotes.catalogue',[],false) }}">
<label>Search device, brand or repair<input type="search" name="q" maxlength="120" value="{{ $filter['q'] ?? '' }}"></label><button>Search</button></form>
<ul>@forelse($models as $device)<li><a href="{{ route('storefront.repair-quotes.catalogue',['model'=>$device->id],false) }}">{{ $device->category }} · {{ \App\Services\ShopRepairQuotations::modelLabel($device->brand,$device->model) }}</a></li>
@empty<li>No quotation services match this search.</li>@endforelse</ul>
<nav>@if(!$models->onFirstPage())<a href="{{ $models->previousPageUrl() }}">Previous models</a>@endif @if($models->hasMorePages())<a href="{{ $models->nextPageUrl() }}">More models</a>@endif</nav>
</section></main></body></html>
