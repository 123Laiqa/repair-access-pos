@extends('ra.layout')
@section('title', 'App dashboard · Support ticket')
@section('topbar', 'App dashboard · SPT Manchester')
@section('content')
@include('ra.spt._shell', ['bodyView' => 'ra.spt._ticket'])
@endsection
