@php
    $raHow = \App\Services\AgentPro\AiGuide::forShops();
@endphp
<button type="button" class="btn soft" onclick="document.getElementById('ai-how').showModal()">How it works</button>
<dialog id="ai-how" aria-labelledby="ai-how-t" style="max-width:min(560px,calc(100vw - 32px));border:0;border-radius:16px;padding:24px;color:inherit;box-shadow:0 20px 60px #0005">
<h2 id="ai-how-t" style="margin-top:0">How the AI works</h2>
@foreach($raHow['paragraphs'] as $p)<p>{{ $p }}</p>@endforeach
@if($raHow['lines'])<ul style="padding-left:20px;line-height:1.6">@foreach($raHow['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul>@endif
<form method="dialog"><button class="btn">Close</button></form>
</dialog>
