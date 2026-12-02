@if(in_array(auth()->user()->ra_role,['owner','manager'],true) && auth()->user()->ra_status==='active')
<div class="actions" style="margin-bottom:1rem">
    <a class="btn light" href="{{ route('ra.catalog-files.index',$fileKind) }}">Import or export {{ $fileLabel }} CSV</a>
</div>
@endif
