<style>
.ws{max-width:980px}.ws .tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 14px}.ws .tabs a{padding:7px 12px;border:1px solid #c9d3df;border-radius:8px;text-decoration:none;color:inherit}.ws .tabs a.on{background:#123;color:#fff;border-color:#123}
.ws .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.ws label{display:block;font-weight:600;margin:10px 0 4px}.ws input[type=text],.ws input[type=url],.ws input[type=email],.ws input[type=number],.ws input[type=time],.ws input[type=password],.ws textarea,.ws select{width:100%;box-sizing:border-box}
.ws .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.ws .row label{display:flex;gap:6px;align-items:center;font-weight:400;margin:4px 0}.ws table{width:100%;border-collapse:collapse}.ws td,.ws th{padding:6px;border-bottom:1px solid #e3e8ef;text-align:left;vertical-align:middle}
.ws .grid table{min-width:0}.ws .muted{color:#5b6b7c;font-size:.9em}.ws .pill{display:inline-block;padding:2px 8px;border-radius:10px;background:#e7f3ea;font-size:.85em}.ws .pill.off{background:#f3e7e7}
</style>
<div class="tabs" role="navigation" aria-label="Website settings">
@foreach(['site'=>'Site settings','branches'=>'Branches','payments'=>'Payments','services'=>'Services & charges'] as $r=>$l)
<a href="{{ route('ra.website.settings.'.$r) }}" class="{{ request()->routeIs('ra.website.settings.'.$r.'*') ? 'on' : '' }}">{{ $l }}</a>
@endforeach
</div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice" role="alert">{{ $errors->first() }}</div>@endif
