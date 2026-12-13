@php($raLookCss = auth()->check() ? \App\Services\RaAppearance::cssFor(auth()->user()) : '')
@if($raLookCss !== '' || request()->routeIs('ra.appearance.*'))<style id="ra-look">{!! $raLookCss !!}</style>@endif
