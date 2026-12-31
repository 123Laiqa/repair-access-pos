@php($raSharing = \App\Services\Computers\ScreenHelp::banner(auth()->user()))
@foreach($raSharing as $raS)
<div class="notice error" role="status" data-ra-sharing style="display:flex;flex-wrap:wrap;gap:10px 16px;align-items:center;justify-content:space-between"><span><b>{{ $raS->name }} from Repair Access can see the screen of {{ $raS->device->name }}.</b> See only.</span>
<form method="post" action="{{ route('ra.computer.stop', $raS->device->id) }}">@csrf<button class="btn small" type="submit" style="background:#b42f27;border-color:#b42f27">Stop sharing</button></form></div>
@endforeach
@if($raSharing->isNotEmpty())<script>document.querySelectorAll('[data-ra-sharing] form').forEach(f=>f.addEventListener('submit',()=>{window.raTill&&raTill.stop&&raTill.stop()}))</script>@endif
