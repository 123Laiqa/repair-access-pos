@php($old = \App\Services\RaEstimates::expired($e))
<span class="es-s {{ $old ? 'no' : (['accepted' => 'ok', 'converted' => 'ok', 'declined' => 'no', 'sent' => 'wait'][$e->status] ?? '') }}">{{ $old ? 'Out of date' : \App\Services\RaEstimates::STATUSES[$e->status] }}</span>
