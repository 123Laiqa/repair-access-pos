@extends('ra.layout')
@section('title','My Mobile App')
@section('topbar','My Mobile App')
@section('content')
<style>
.mb-wrap{max-width:1150px;margin:auto;color:#182f4c}
.mb-wrap article,.mb-wrap details{padding:18px;border:1px solid #dbe2ea;background:white;border-radius:18px;margin:14px 0;overflow-wrap:anywhere}
.mb-wrap .columns{display:grid;grid-template-columns:minmax(0,1fr) minmax(320px,410px);gap:24px}
.mb-wrap .tiles{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}
.mb-wrap .tile{flex:1;min-width:145px;padding:12px;border:2px solid #dae4ed;border-radius:16px;cursor:pointer}
.mb-wrap .tile:has(:checked){border-color:#2058af;background:#eff6ff}
.mb-wrap .sample{display:block;background:#152c4a;color:white;padding:18px 10px;border-radius:12px;margin-bottom:10px;font-size:20px;letter-spacing:2px}
.mb-wrap .studio{background:#693873}.mb-wrap .bench{background:#085b59}
.mb-wrap input[type=checkbox],.mb-wrap input[type=radio]{width:18px;height:18px;vertical-align:middle;margin:4px}
.mb-wrap textarea{width:100%;min-height:78px}.mb-wrap .action{display:inline-block;padding:12px 16px;background:#163c74;color:white;border:0;border-radius:10px;margin:8px 0;cursor:pointer;font-weight:650}
.mb-wrap .muted{color:#51647d}.mb-wrap .sticky{position:sticky;top:80px;align-self:start}
@media(max-width:960px){.mb-wrap .columns{display:block}.mb-wrap .sticky{position:static}}
</style>
<div class="mb-wrap">
<h1>{{ $manager?'Eva · App review queue':'App Theme Store' }}</h1>
<p class="muted">Managed service · Quote required for every design. Our team reviews your requirements with a manager before any build or store submission.</p>
@foreach($options as $key=>$labels)
<a class="action" href="?kind={{ $key }}" @if($kind===$key) aria-current="page" @endif>{{ $kind===$key?'✓ ':'' }}{{ ucfirst($key) }} app</a>
@endforeach
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@php($editing = !$manager && !request()->has('confirm') && (!$row || in_array($row->status,['draft','blocked','changes requested'])))
@php($concept = $editing ? config('ra_mobile_builder.concepts') === true : isset($data['bottom']))
<div class="columns"><div>
@if($editing)
<article>
<form id="design" method="post" action="{{ route('ra.builder.draft') }}">@csrf
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="base" value="{{ $row->id??0 }}">
@if($concept)
@include('ra.mobile-builder.editor',['catalogue'=>[$kind=>$themes],'choices'=>[$kind=>$options[$kind]]])
@else
<h2>Choose a design</h2>
<div class="tiles">
@foreach($themes as $key=>$label)
<label class="tile"><span class="sample {{ explode('@',$key)[0] }}">{{ ['match@1'=>'◉  ━━━','studio@1'=>'▦  ▦','bench@1'=>'☷  +'][$key] }}</span>
<input name="theme" type="radio" value="{{ $key }}" @checked(($data['theme']??array_key_first($themes))===$key)>{{ $label }}
<br><small>{{ ['match@1'=>'Website branding and familiar navigation','studio@1'=>'Two-column product cards','bench@1'=>'High-contrast parts list'][$key] }}</small></label>
@endforeach
</div>
<h3>Navigation</h3><p>Tick services in the order they should appear.</p>
<div id="services" class="tiles">
@foreach(array_unique(array_merge($data['services']??[],array_keys($options[$kind]))) as $key)
@if(isset($options[$kind][$key]))
<label><input type="checkbox" name="services[]" value="{{ $key }}" @checked(!$data||in_array($key,$data['services']))>{{ $options[$kind][$key] }}</label>
@endif
@endforeach
</div>
@endif
<label>App colour <input type="color" name="colour" value="{{ $data['brand']['colour']??$brand['colour'] }}"></label>
<p>Website logo and typeface where available. Light colours are darkened for readability.</p>
@foreach(['iOS','Android'] as $platform)
<label><input type="checkbox" name="platforms[]" value="{{ $platform }}" @checked(!$data||in_array($platform,$data['platforms']))>{{ $platform }}</label>
@endforeach
<p><label>What else should the team include? Write in English and leave out customer details.<textarea name="notes" maxlength="1500">{{ $data['notes']??'' }}</textarea></label></p>
@if($ready)
<label><input type="checkbox" required name="rights">I approve this shop’s branding and have permission to use it.</label><br>
<button class="action">Save new version</button>
@endif
</form>
</article>
@endif
@if(!$ready)
<article><h2>Private phone preview</h2><p>https://{{ $host }}/app-preview</p>
@if(!$binding && !$manager)
<form method="post" action="{{ route('ra.builder.request') }}">@csrf<input type="hidden" name="host" value="{{ $host }}">
<label><input required type="checkbox" name="confirm">I authorise a staging preview request for this exact address.</label>
<button class="action">Request preview setup</button></form>
@else
<p>Awaiting staff verification of the address and HTTPS.</p>
@endif
</article>
@elseif($row)
<article id="review"><h2>Saved version #{{ $row->id }} · {{ ucfirst($row->status) }}</h2>
<p>{{ $data['theme'] }} · {{ implode(' + ',$data['platforms']) }} · {{ implode(' → ',$data['services']) }}</p>
<p>{{ $data['brand']['name'] }} · {{ $data['brand']['colour'] }} · {{ $data['preview'] }}</p>
@isset($data['bottom'])<p>Bottom bar · Home {{ implode(' → ',$data['bottom']) }}</p>@endisset
<p>{{ $data['notes'] }}</p>
@if($ticket)
<p>Developer request {{ $ticket['key'] }} · Branch {{ $ticket['branch'] }}</p>
<p>Contact the owner in POS, agree any quote and record manager coordination. Status updates record human work only.</p>
@endif
@if($valid)
<form method="post" action="{{ route('ra.builder.launch') }}">@csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="id" value="{{ $row->id }}">
<button class="action">Open saved phone preview</button></form>
@php($next=\App\Services\RaAppBuilder::NEXT[$row->status]??[])
@if($next && $manager!==in_array($row->status,['draft','preview ready']))
<form method="post" action="{{ route('ra.builder.review') }}">@csrf
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="id" value="{{ $row->id }}">
@if($row->status!=='draft')<label>Update or change request<textarea name="note" maxlength="1000"></textarea></label>@endif
<label><input required type="checkbox" name="confirm">I confirm the saved version above and this action.</label><br>
@foreach($next as $status)
<button class="action" name="status" value="{{ $status }}">{{ ['submitted'=>'Submit App for Review','approved'=>'Approve this version','changes requested'=>'Request changes'][$status]??'Record '.ucfirst($status) }}</button>
@endforeach
</form>
@endif
@else
<p>A service or theme is unavailable. Review is paused.</p>
@endif
</article>
@elseif($manager)<p>No submitted app for this branch.</p>@endif
@if($events->count())<details open><summary>Review history</summary>
@foreach($events as $event)<p>#{{ $event->revision }} · {{ $event->created_at }} · {{ ucfirst($event->status) }} {{ $event->note }}</p>@endforeach
</details>@endif
</div>
@if((!$manager && !$row)||$valid||(!$manager && $row && in_array($row->status,['draft','blocked','changes requested'])))
<div class="sticky">
<p>Interactive browser preview · {{ $manager||request()->has('confirm')?'Saved version':'Save edits before review' }}</p>
@if($concept)
@include('ra.mobile-builder.concept')
@else
@include('ra.mobile-builder.phone')
@endif
</div>
@endif
</div></div>
@if($concept && $editing)
@include('ra.mobile-builder.customize')
@else
<script>
(()=>{
const form=document.querySelector('#design');
if(!form)return;
const brand={{ Illuminate\Support\Js::from($brand) }};
function refresh(){
 const fields=new FormData(form);
 window.drawApp({brand:{...brand,colour:fields.get('colour')},theme:fields.get('theme'),services:fields.getAll('services[]')})
}
form.onchange=e=>{
 if(e.target.name==='services[]' && e.target.checked)document.querySelector('#services').append(e.target.parentNode);
 refresh()
};
refresh()
})();
</script>
@endif
@endsection
