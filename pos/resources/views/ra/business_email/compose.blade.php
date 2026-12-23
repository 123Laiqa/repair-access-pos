@extends('ra.layout')
@section('title','Write email')
@section('topbar','Business Email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Business Email</div><h1>{{ ['new'=>'Write email','reply'=>'Reply','replyall'=>'Reply all','forward'=>'Forward'][$mode] }}</h1><p class="sub">From {{ $mb->display_name ? $mb->display_name.' <'.$mb->email.'>' : $mb->email }}</p></div></div>
@include('ra.business_email._tabs', ['folder' => 'compose', 'canSend' => true])
@php($editor = $editor ?? null)
@if(!$editor && ($mgmt ?? false) && $templates)
<form method="get" action="{{ route('ra.email.compose',$mb->id) }}" class="card" style="display:flex;gap:8px;align-items:end">
<input type="hidden" name="mode" value="{{ $mode }}"><input type="hidden" name="folder" value="{{ $folder }}">@if($uid)<input type="hidden" name="uid" value="{{ $uid }}">@endif
<div style="flex:1"><label for="template">Use a template</label><select id="template" name="template"><option value="">Choose a template</option>
@foreach($templates as $t)<option value="{{ $t['ref'] }}" @selected($templateRef===$t['ref'])>{{ $t['name'] }}{{ $t['source']==='shop' ? ' (yours)' : '' }}</option>@endforeach</select>
<span class="tiny">This replaces what you have typed. Fill in anything shown in [square brackets] before sending.</span></div><button class="btn light" type="submit">Insert</button></form>
@endif
<form method="post" action="{{ route('ra.email.send',$mb->id) }}" enctype="multipart/form-data" class="card" id="ec-form">@csrf
<input type="hidden" name="client_token" value="{{ old('client_token',$token) }}"><input type="hidden" name="mode" value="{{ $mode }}">
<input type="hidden" name="folder" value="{{ $folder }}"><input type="hidden" name="uid" value="{{ $uid }}">@if($draftId)<input type="hidden" name="draft_id" value="{{ $draftId }}">@endif
<div style="display:grid;gap:12px">
@if(($mgmt ?? false) && $fromBoxes->count() > 1)<div><label for="from_mailbox">From</label><select id="from_mailbox" name="from_mailbox">
@foreach($fromBoxes as $b)<option value="{{ $b->id }}" @selected((int) old('from_mailbox',$mb->id)===$b->id)>{{ $b->display_name ? $b->display_name.' <'.$b->email.'>' : $b->email }}</option>@endforeach</select></div>@endif
@if($editor)@include('ra.business_email._compose_customer')@endif
<div id="ec-typed"><label for="to">{{ $editor ? 'Email address' : 'To' }}</label><input id="to" name="to" value="{{ old('to',$pre['to']) }}" placeholder="name@example.com, another@example.com" autocomplete="off"></div>
@if($editor)<div><label for="ec-template">Template</label><div style="display:flex;gap:8px"><select id="ec-template" style="flex:1;min-width:0"><option value="">Choose a template</option>
@foreach($templates as $t)<option value="{{ $t['ref'] }}" @selected($templateRef===$t['ref'])>{{ $t['name'] }}{{ $t['source']==='shop' ? ' (yours)' : '' }}</option>@endforeach</select><button class="btn light" type="button" id="ec-insert">Insert</button></div>
<span class="tiny">Insert replaces what you have typed.</span></div>@endif
<div><label for="cc">Cc</label><input id="cc" name="cc" value="{{ old('cc',$pre['cc']) }}" autocomplete="off"></div>
<div><label for="subject">Subject</label><input id="subject" name="subject" maxlength="250" value="{{ old('subject',$pre['subject']) }}"></div>
<div><label for="body">Message</label>@if($editor)@include('ra.business_email._compose_editor')@endif<textarea id="body" name="body" rows="14">{{ old('body',$pre['body']) }}</textarea><span class="tiny" id="ec-plain-note">Plain text.@if($editor) <button type="button" class="linkish" id="ec-use-design">Use my shop's email design</button>@endif</span></div>
@if($pre['attachments'])<div><label>Include the original attachments</label>@foreach($pre['attachments'] as $a)
<label style="display:flex;gap:6px;align-items:center;font-weight:500"><input type="checkbox" name="forward_attachments[]" value="{{ $a['id'] }}" checked style="width:auto;min-height:0"> {{ $a['name'] }}</label>@endforeach</div>@endif
<div><label for="attachments">Attach files (up to {{ $maxFiles }})</label><input id="attachments" name="attachments[]" type="file" multiple></div>
</div>
<p class="actions" style="margin-top:16px"><button class="btn" type="submit" name="action" value="send">Send</button>
<button class="btn light" type="submit" name="action" value="draft" formnovalidate>Save draft</button></p>
</form>
@if($draftId)<form method="post" action="{{ route('ra.email.drafts.delete',[$mb->id,$draftId]) }}" onsubmit="return confirm('Delete this draft?')">@csrf<button class="btn danger small" type="submit">Delete this draft</button></form>@endif
<div class="card"><h2>Your drafts</h2><p class="sub">Only you can see your drafts.</p>
<div class="table-wrap"><table><thead><tr><th>To</th><th>Subject</th><th>Saved</th></tr></thead><tbody>
@forelse($drafts as $d)<tr><td>{{ $d->to ?: '—' }}</td><td><a href="{{ route('ra.email.compose',[$mb->id,'draft'=>$d->id]) }}">{{ $d->subject ?: '(no subject)' }}</a></td><td>{{ \Illuminate\Support\Carbon::parse($d->updated_at)->format('j M Y H:i') }}</td></tr>
@empty<tr><td colspan="3">No drafts.</td></tr>@endforelse</tbody></table></div></div>
@if($editor)@include('ra.business_email._compose_script')@endif
@endsection
