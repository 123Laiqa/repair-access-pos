@extends('ra.layout')
@section('title','Edit template')
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Your template</div><h1>Edit {{ $t['name'] }}</h1>
<p class="sub">Use simple formatting (paragraphs, bold, italics, lists and links). Customer details are added with placeholders like @{{customer_name}}.</p></div></div>
@include('ra.business_email._hub', ['hub' => 'templates'])
<form method="post" action="{{ route('ra.email.templates.update',$t['id']) }}" class="card">@csrf
<div style="display:grid;gap:12px">
<div><label for="name">Name</label><input id="name" name="name" maxlength="120" value="{{ old('name',$t['name']) }}"></div>
<div><label for="category">Category</label><select id="category" name="category">@foreach($categories as $k => $label)<option value="{{ $k }}" @selected(old('category',$t['category'])===$k)>{{ $label }}</option>@endforeach</select></div>
<div><label for="subject">Subject</label><input id="subject" name="subject" maxlength="250" value="{{ old('subject',$t['subject']) }}"></div>
<div><label for="body_html">Message</label><textarea id="body_html" name="body_html" rows="16">{{ old('body_html',$t['body_html']) }}</textarea></div>
</div><p class="actions" style="margin-top:16px"><button class="btn" type="submit">Save and preview</button></p></form>
<div class="card"><h2>Placeholders you can use</h2><div class="table-wrap"><table><tbody>
@foreach($placeholders as $k => $p)<tr><td><code>{{ '{'.'{'.$k.'}'.'}' }}</code></td><td>{{ $p[0] }}</td></tr>@endforeach</tbody></table></div></div>
@endsection
