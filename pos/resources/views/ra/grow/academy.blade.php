@extends('ra.layout')
@section('title', 'Academy')
@section('topbar', 'Academy')
@section('content')
@php
    $T = \App\Services\Grow\Academy::TOPICS;
    $read = count($done);
@endphp
<style>.ac{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:16px}.ac .card{margin:0}.ac a{display:flex;justify-content:space-between;gap:12px;padding:12px 0;border-top:1px solid #dce8f4;color:inherit;text-decoration:none;font-weight:600;min-height:44px;align-items:center}.ac a:hover span{text-decoration:underline}.ac a small{color:#23683c;font-weight:600;white-space:nowrap}</style>
<div class="pagehead"><div><h1>Academy</h1><p class="sub">Short lessons to help your shop grow. You have finished {{ $read }} of {{ $all }}.</p></div></div>
<div class="ac">@foreach($topics as $t => $ls)<section class="card"><h2>{{ $T[$t] ?? $t }}</h2>@foreach($ls as $l)<a href="{{ route('ra.academy.lesson', $l->id) }}"><span>{{ $l->title }}</span>@if(isset($done[$l->id]))<small>Finished</small>@endif</a>@endforeach</section>@endforeach</div>
<div class="card" style="margin-top:16px"><details @if($errors->any()) open @endif><summary style="cursor:pointer;min-height:44px;display:list-item;font-weight:600">Add a lesson for your own shop</summary>
<p class="muted">Only people in your shop see it. Leave out passwords, card numbers and customers' details.</p>@include('ra.grow._lesson_form', ['l' => null, 'action' => route('ra.academy.save'), 'topics' => $T, 'pick' => 'shop'])</details></div>
@endsection
