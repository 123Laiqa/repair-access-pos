@extends('ra.layout')
@section('title', 'Academy lessons')
@section('topbar', 'Academy lessons')
@section('content')
@php
    $T = array_diff_key(\App\Services\Grow\Academy::TOPICS, ['shop' => 1]);
@endphp
<div class="pagehead"><div><h1>Academy lessons</h1><p class="sub">The one training every shop gets. Shops add their own lessons in their POS, and only they see those.</p></div></div>
<div class="card"><h2>Lessons</h2>@foreach($lessons as $l)<details style="border-top:1px solid #dce8f4;padding:12px 0"><summary style="cursor:pointer"><b>{{ $l->title }}</b>, {{ $T[$l->topic] ?? $l->topic }}{{ $l->live ? '' : ', hidden' }}</summary>@include('ra.grow._lesson_form', ['action' => route('ra.admin.academy.save'), 'topics' => $T, 'pick' => 'marketing', 'central' => true])</details>@endforeach</div>
<div class="card"><h2>Add a lesson</h2>@include('ra.grow._lesson_form', ['l' => null, 'action' => route('ra.admin.academy.save'), 'topics' => $T, 'pick' => 'marketing', 'central' => true])</div>
@endsection
