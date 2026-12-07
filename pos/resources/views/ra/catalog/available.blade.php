@extends('ra.layout')
@section('title','Shared device catalogue')
@section('topbar','Shared device catalogue')
@section('content')
<h1>Shared device catalogue</h1>
<p><a href="{{ route('ra.master.available', ['pick' => 'model']) }}">Choose from master catalogue and view image options</a></p>
<nav class="actions">@foreach(['opened'=>'Opened','all'=>'All'] as $key=>$label)<a class="btn {{ $view===$key?'':'light' }}" href="{{ route('ra.master.available',['view'=>$key,'q'=>request('q')]) }}">{{ $label }}</a>@endforeach</nav>
<form method="GET" class="card"><input type="hidden" name="view" value="{{ $view }}"><label>Find model <input type="search" maxlength="150" name="q" value="{{ request('q') }}"></label> <button class="btn light">Search</button></form>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="grid two">
@forelse($models as $model)
@php
$parent=$parents->get($model->parent_id);$series=$parent?->kind==='series' ? $parent : null;
$brand=$series ? $parents->get($series->parent_id) : $parent;
$type=$parents->get($brand?->parent_id);
$image=$model->override_path ? Storage::disk('public')->url($model->override_path) : $model->image_url;
@endphp
<article class="card">@if($image)<img src="{{ $image }}" alt="{{ $model->shop_name ?? $model->name }}" loading="lazy" width="100" height="100" style="object-fit:contain">
@if(!$model->override_path)@include('ra.catalog.master_credit',['node'=>$model])@endif
@endif
<p>{{ $type?->name }} › {{ $brand?->name }}</p><h2>{{ $model->shop_name ?? $model->name }}</h2>
@if($model->shop_name && $model->shop_name !== $model->name)<p>Shared model: {{ $model->name }}</p>@endif
@if($model->shop_model)<a class="btn light" href="{{ route('ra.catalog2.library',['section'=>'models','type'=>$model->local_type,'brand'=>$model->local_brand,'model'=>$model->shop_model]) }}">Open in device library</a>
@elseif(in_array(auth()->user()->ra_role,['manager','owner'],true))
<form method="POST" action="{{ route('ra.master.enable',$model->id) }}">@csrf
@if($series)<label><input type="checkbox" name="with_series" value="1"> Use {{ $series->name }} if this model has no shop series</label>@endif
<button class="btn">Enable model</button></form>@endif</article>
@empty<p>{{ $view==='all'?'No matching published models.':'No matching enabled models. Choose All to browse the shared catalogue.' }}</p>@endforelse</div>
{{ $models->links() }}
@endsection
