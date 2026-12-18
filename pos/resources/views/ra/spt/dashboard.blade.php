@extends('ra.layout')
@section('title', 'App dashboard · '.$def['label'])
@section('topbar', 'App dashboard · SPT Manchester')
@section('content')
@include('ra.spt._shell', ['bodyView' => 'ra.spt._page'])
@endsection
