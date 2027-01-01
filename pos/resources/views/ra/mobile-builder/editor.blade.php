<style>
#studio-panel{color:#15283e;font:15px/1.45 system-ui}
#studio-panel fieldset{margin:18px 0;padding:0;border:0;min-width:0}
#studio-panel legend{font-size:17px;font-weight:700;margin:0 0 8px}
#studio-panel .option,#studio-panel .line{display:flex;align-items:center;gap:10px;border:1px solid #cad5dc;background:white;border-radius:12px;margin:6px 0;padding:9px;cursor:pointer}
#studio-panel .option:has(:checked){border-color:#1555a7;box-shadow:inset 0 0 0 1px #1555a7;background:#eef6ff}
#studio-panel .option b{display:block}
#studio-panel small{font-size:13px;color:#465970}
#studio-panel .line{padding:4px 8px}
#studio-panel .line label{flex:1;cursor:pointer}
#studio-panel input{width:18px;height:18px;vertical-align:middle;accent-color:#144996}
#studio-panel button{border:1px solid #c1d2dc;border-radius:9px;color:#14335c;background:#f6faff;min-width:42px;min-height:42px;font-size:18px;cursor:pointer}
#studio-panel button:disabled{opacity:.4;cursor:default}
#studio-panel :focus-visible,#device :focus-visible{outline:3px solid #f9a51c;outline-offset:-3px;box-shadow:0 0 0 2px #161842}
</style>
<div id="studio-panel">
<fieldset><legend>App Theme Store</legend>
@foreach($catalogue as $type=>$group)
@foreach($group as $code=>$name)
<label class="option">
<input type="radio" name="theme" value="{{ $code }}" data-kind="{{ $type }}" @checked(($data['theme']??'')===$code)>
<span><b>{{ $name }}</b><small>{{ ucfirst($type) }} · {{ ['signature@2'=>'Your website colours, logo and services','care@2'=>'Guided device checks and support','supply@2'=>'Parts catalogue and quick ordering','workshop@2'=>'Batch intake and repair workflow','ledger@2'=>'Order history and invoices'][$code] }}</small></span>
</label>
@endforeach
@endforeach
</fieldset>
<fieldset><legend>Home tiles</legend>
<small>Show the services you want. Use the arrows to move each tile. Removing a service also removes its shortcut.</small>
<div id="tiles"></div></fieldset>
<fieldset><legend>Bottom navigation</legend>
<small>Home stays first. Choose up to four shortcuts and set their order.</small>
<div id="shortcuts"></div></fieldset>
<div role="status" id="layout-status"></div>
</div>
<script>
window.builderChoices={{ Illuminate\Support\Js::from($choices) }};
</script>
