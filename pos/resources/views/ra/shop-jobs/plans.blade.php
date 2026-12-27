@extends('ra.layout')
@section('title','Repair Agent jobs')
@section('topbar','Repair Agent jobs')
@section('content')
@include('ra.shop-jobs._style')
<div class="sj"><div><h1>Repair Agent jobs</h1><p>Tick the jobs each plan includes. A shop's owner still switches each job on in their POS.</p></div>
@if(in_array($shops, ['', '0'], true))<p class="off">These jobs are not live yet. No shop can see them.</p>@endif
<section class="card"><form method="POST" action="{{ route('ra.admin.shop_jobs') }}" style="display:grid;gap:14px">@csrf
<table><thead><tr><th>Job</th>@foreach(\App\Services\ShopJobs\ShopJobs::PLANS as $name)<th class="c">{{ $name }}</th>@endforeach</tr></thead><tbody>
@foreach(\App\Services\ShopJobs\ShopJobs::JOBS as $k => [$name])<tr><td>{{ $name }}</td>@foreach(\App\Services\ShopJobs\ShopJobs::PLANS as $p => $pn)<td class="c"><input type="checkbox" name="in[{{ $p }}][{{ $k }}]" value="1" aria-label="{{ $name }} in {{ $pn }}" @checked(in_array($k, $in[$p], true))></td>@endforeach</tr>@endforeach
</tbody></table><div class="acts"><button class="btn primary">Save</button></div></form></section></div>
@endsection
