<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mobile app preview</title>
<body style="background:#eef2f6;color:#15243a;font:16px system-ui;margin:12px auto;max-width:420px;padding:0 10px">
<p>Browser preview · #{{ $row->id }} · {{ ucfirst($row->status) }}</p>
@isset($data['bottom'])
@include('ra.mobile-builder.concept')
@else
@include('ra.mobile-builder.phone')
@endisset
<p>{{ $data['theme'] }} · {{ implode(' + ', $data['platforms']) }}</p>
@if($owner)
<a style="display:block;background:#14396d;color:white;text-align:center;padding:14px;border-radius:12px" href="{{ $confirm }}">{{ $row->status==='draft'?'Submit App for Review':($row->status==='preview ready'?'Approve or request changes':'Review status') }}</a>
<p>Confirm this version securely in POS. Our team will coordinate a quote and any future store submission with you.</p>
@endif
</body></html>
