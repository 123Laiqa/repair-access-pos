@extends('ra.layout')
@section('title', 'Old dashboard · POS ⇄ SPT sync')
@section('topbar', 'Old dashboard · SPT Manchester')
@section('content')
@include('ra.spt._shell', ['bodyView' => 'ra.spt._sync', 'result' => ['error' => null]])
@endsection
