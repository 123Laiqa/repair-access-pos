@extends('ra.layout')
@section('title', 'App dashboard · Part views')
@section('topbar', 'App dashboard · SPT Manchester')
@section('content')
@include('ra.spt._shell', ['bodyView' => 'ra.spt._part_views'])
@endsection
