@php
    $destination = trim((string) $banner->link);
    // Existing banners can have a placeholder destination. The current campaign
    // then falls back to its landing page; a saved URL always takes precedence.
    if ($destination === '' || $destination === '#') {
        $destination = route('offers');
    }
    $safeDestination = ! str_starts_with($destination, '//')
        && ! preg_match('/[\x00-\x1F\x7F]/', $destination)
        && (! preg_match('/^[a-z][a-z0-9+.-]*:/i', $destination) || preg_match('#^https?://#i', $destination));
    $size = \App\Support\ImageSize::of($banner->image);
@endphp
<section class="bilai-hero-promo bilai-hero-promo--{{ $placement }}" aria-label="{{ $placement === 'top' ? 'Promotion above hero' : 'Promotion below hero' }}">
    @if($safeDestination)<a href="{{ $destination }}" aria-label="{{ $banner->image_alt ?: ($banner->title ?: 'View Bilai Ghor offer') }}">@endif
        {{-- Render the original image directly: animated GIFs must stay animated. --}}
        <img src="{{ asset($banner->image) }}"
             alt="{{ $banner->image_alt ?: ($banner->title ?: 'Bilai Ghor promotion') }}"
             @if($size) width="{{ $size[0] }}" height="{{ $size[1] }}" @endif
             loading="{{ $placement === 'top' ? 'eager' : 'lazy' }}" decoding="async">
    @if($safeDestination)</a>@endif
</section>
