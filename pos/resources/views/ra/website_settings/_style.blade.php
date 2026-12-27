<style>
.ws{max-width:980px}.ws .tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 14px}.ws .tabs a{padding:7px 12px;border:1px solid #c9d3df;border-radius:8px;text-decoration:none;color:inherit}.ws .tabs a.on{background:#123;color:#fff;border-color:#123}
.ws .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.ws label{display:block;font-weight:600;margin:10px 0 4px}.ws input[type=text],.ws input[type=tel],.ws input[type=url],.ws input[type=email],.ws input[type=number],.ws input[type=time],.ws input[type=password],.ws textarea,.ws select{width:100%;box-sizing:border-box}
.ws .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.ws .row label{display:flex;gap:6px;align-items:center;font-weight:400;margin:4px 0}.ws table{width:100%;border-collapse:collapse}.ws td,.ws th{padding:6px;border-bottom:1px solid #e3e8ef;text-align:left;vertical-align:middle}
.ws .grid table{min-width:0}.ws .muted{color:#5b6b7c;font-size:.9em}.ws .pill{display:inline-block;padding:2px 8px;border-radius:10px;background:#e7f3ea;font-size:.85em}.ws .pill.off{background:#f3e7e7}
.ws .ws-l{display:flex;gap:7px;align-items:center;margin:10px 0 4px}.ws .ws-l label{margin:0}.ws .ws-must{color:#c62828;font-weight:700}
.ws-q{position:relative;display:inline-flex}.ws-q>button{all:unset;box-sizing:border-box;width:20px;height:20px;border-radius:50%;background:#1f6fd6;color:#fff;font:700 13px/20px system-ui,sans-serif;text-align:center;cursor:pointer;position:relative}.ws-q>button::after{content:"";position:absolute;inset:-9px}.ws-q>button:focus-visible{outline:3px solid #9cc4f5;outline-offset:2px}
.ws-pop{display:none;position:absolute;z-index:40;top:26px;left:0;width:280px;box-sizing:border-box;padding:11px 13px;border-radius:10px;background:#10243b;color:#fff;font-size:14px;font-weight:400;line-height:1.45;box-shadow:0 10px 28px rgba(10,30,55,.3);white-space:pre-line}.ws-q.on .ws-pop{display:block}.ws-pop svg{display:block;width:100%;margin-bottom:9px}.ws-q::after{content:"";display:none;position:absolute;top:18px;left:-6px;width:32px;height:10px}.ws-q.on::after{display:block}
.ws input[type=checkbox]{width:20px;height:20px;min-height:0;flex:none}
@media(max-width:700px){.ws table{min-width:0}.ws td,.ws th{padding:6px 3px;overflow-wrap:break-word}.ws th{letter-spacing:0;font-size:11px;text-transform:none}.ws td input{min-width:0;padding-left:6px;padding-right:2px}.ws td input[type=time]{font-size:14px}.ws table{table-layout:auto}.ws .card{padding-left:14px;padding-right:14px}}
.ws-chips{display:flex;flex-wrap:wrap;gap:6px;align-items:center;border:1px solid #b9c6d4;border-radius:10px;padding:7px;background:#fff;cursor:text}.ws-chips:focus-within{border-color:#1f6fd6;box-shadow:0 0 0 3px #cfe2fa}.ws .ws-chips input[type=text]{flex:1 1 190px;width:auto;border:0;outline:0;box-shadow:none;padding:6px;min-width:0;background:none}
.ws-chip{display:inline-flex;align-items:center;gap:2px;max-width:100%;overflow-wrap:anywhere;background:#e3eefc;color:#12355f;border-radius:16px;padding:3px 4px 3px 11px}.ws-chip.bad{background:#fde6e4;color:#8f1d14}.ws-chip button{all:unset;box-sizing:border-box;flex:none;width:26px;height:26px;border-radius:50%;text-align:center;font-size:18px;line-height:24px;cursor:pointer}.ws-chip button:hover,.ws-chip button:focus-visible{background:rgba(0,0,0,.12)}
</style>
<div class="tabs" role="navigation" aria-label="Website settings">
@foreach(['site'=>'Site settings','branches'=>'Branches','payments'=>'Payments','services'=>'Services & charges'] as $r=>$l)
<a href="{{ route('ra.website.settings.'.$r) }}" class="{{ request()->routeIs('ra.website.settings.'.$r.'*') ? 'on' : '' }}">{{ $l }}</a>
@endforeach
</div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice" role="alert">{{ $errors->first() }}</div>@endif
@once<script src="{{ asset('js/ra-website-settings.js') }}?v={{ @filemtime(public_path('js/ra-website-settings.js')) }}" defer></script>@endonce
