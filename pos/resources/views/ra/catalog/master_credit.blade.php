@if($node->credit)
<small>@if($node->source_url)<a href="{{ $node->source_url }}" rel="noopener" target="_blank">{{ $node->credit }}</a>@else{{ $node->credit }}@endif
@if(str_contains($node->credit,'CC BY-SA 4.0')) · <a href="https://creativecommons.org/licenses/by-sa/4.0/">Licence</a>@endif</small>
@endif
