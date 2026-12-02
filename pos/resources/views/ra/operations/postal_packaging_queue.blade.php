@extends('ra.layout')
@section('title', 'Postal packaging')
@section('topbar', 'Repair management')
@section('content')
<div class="pagehead"><div><h1>Postal packaging</h1><p class="sub">Boxes and envelopes customers have requested for postal repairs.</p></div>
<a class="btn light" href="{{ route('ra.repairs') }}">Repair tickets</a></div>
<nav class="actions" aria-label="Packaging status">
@foreach(['requested'=>'To pack','packed'=>'To dispatch','dispatched'=>'Dispatched'] as $key=>$label)
<a class="btn {{ $stage === $key ? '' : 'light' }}" @if($stage===$key) aria-current="page" @endif href="{{ route('ra.packaging.index', ['stage'=>$key]) }}">{{ $label }}</a>
@endforeach
</nav>
<div class="card table-wrap"><table><thead><tr><th>Repair</th><th>Branch</th><th>Packaging</th></tr></thead><tbody>
@forelse($packages as $p)
<tr><td><a href="{{ route('ra.packaging.show', \App\Support\RaRepairSlug::key($p->id)) }}">RA-R{{ $p->id }} · {{ $p->device_model }}</a></td><td>{{ $p->branch }}</td><td>{{ ucfirst($p->package_type) }}</td></tr>
@empty
<tr><td colspan="3">No packaging requests at this stage. Open a postal repair ticket to record a customer’s request.</td></tr>
@endforelse
</tbody></table>{{ $packages->links() }}</div>
@endsection
