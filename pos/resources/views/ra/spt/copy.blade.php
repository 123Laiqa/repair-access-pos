@extends('ra.layout')
@section('title', 'Old dashboard · Copy SPT into the POS')
@section('topbar', 'Old dashboard · SPT Manchester')
@section('content')
@include('ra.spt._shell', ['bodyView' => 'ra.spt._copy', 'result' => ['error' => null]])
@endsection
