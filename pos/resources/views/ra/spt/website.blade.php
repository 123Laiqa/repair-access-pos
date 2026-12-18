@extends('ra.layout')
@section('title', 'Old dashboard · Website designs')
@section('topbar', 'Old dashboard · SPT Manchester')
@section('content')
@include('ra.spt._shell', ['bodyView' => 'ra.spt._website', 'result' => ['error' => null]])
@endsection
