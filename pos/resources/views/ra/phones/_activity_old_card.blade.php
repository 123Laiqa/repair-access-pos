<div class="card"><h2>{{ $card['title'] }}</h2>
@foreach($card['tables'] as $t)<div class="table-wrap" @if(!$loop->first) style="margin-top:14px" @endif><table class="ph-list" style="min-width:0;width:100%"><thead><tr>@foreach($t['heads'] as $i => $h)<th @class(['ph-num' => $i > 0])>{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach($t['rows'] as $r)<tr @if($r['k'] === 'bold') style="font-weight:800" @elseif($r['k'] === 'group') style="font-weight:700;background:#f3f8fd" @endif>@foreach($r['c'] as $i => $c)<td @class(['ph-num' => $i > 0])>{{ $cell($c) }}</td>@endforeach</tr>
@endforeach</tbody></table></div>@endforeach
@if($card['note'])<p class="tiny">{{ $card['note'] }}</p>@endif</div>
