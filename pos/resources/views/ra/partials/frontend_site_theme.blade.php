@php($raFrontendSite = \App\Support\RaStaffPortalOrigin::site())
@if($raFrontendSite)<link rel="stylesheet" href="/site-assets/custom.css?v={{ (int) $raFrontendSite->assets_version }}">@endif
