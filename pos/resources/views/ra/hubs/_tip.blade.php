{{-- One marketing tip: text on the left and its banner or video on the right on desktop; text first, media below on narrow
     screens. Media is optional (text-only tips are normal). A banner shows only with alt text; a video never autoplays. --}}
@php
    $https = fn ($u) => is_string($u) && preg_match('~^https://[^\s"\'<>]+$~i', $u) ? $u : null;
    $img = $https($tip['image_url'] ?? null); $alt = trim((string) ($tip['image_alt'] ?? ''));
    $video = $https($tip['video_url'] ?? null); $captions = $https($tip['captions_url'] ?? null);
    $media = ($img && $alt !== '') || $video;
@endphp
<div class="tip {{ $media ? 'has-media' : '' }}">
  <div class="tip-text">{{ $slot ?? '' }}@if($showTitle ?? true)<h2 class="tip-title">{{ $tip['title'] }}</h2>@endif<p style="white-space:pre-wrap">{{ $tip['body'] }}</p></div>
  @if($media)<div class="tip-media">
    @if($video)<video controls preload="none" playsinline @if($img) poster="{{ $img }}" @endif>
      <source src="{{ $video }}">@if($captions)<track kind="captions" src="{{ $captions }}" srclang="en" label="English" default>@endif
      Your browser cannot play this video.</video>
      @if(!$captions)<small>No captions for this video yet.</small>@endif
    @else<img src="{{ $img }}" alt="{{ $alt }}" loading="lazy">@endif
  </div>@endif
</div>
