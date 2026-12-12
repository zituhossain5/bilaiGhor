@extends('frontEnd.layouts.master')

@section('title', '12.12 Mega Offer | Bilai Ghor')
@section('canonical', 'https://bilaighor.bd/offer')

@push('seo')
<meta name="description" content="Shop Bilai Ghor's 12.12 Mega Offer with special cat food, treats, toys, grooming and care combo deals at limited-time offer prices.">
<meta name="robots" content="index, follow">
@endpush

@push('css_after')
<link rel="stylesheet" href="{{ asset_v('public/frontEnd/css/bilai-offer.css') }}">
@endpush

@section('content')
<div class="bilai-offer-page">
    <div class="bilai-offer-hero">
        <img src="{{ asset('frontEnd/images/offers/12_12_heroBanner.jpg') }}"
             alt="Bilai Ghor 12.12 Mega Combo Offer"
             width="2137" height="736" fetchpriority="high" decoding="async">
    </div>

    <section class="bilai-offer-section" aria-labelledby="bilai-offer-title">
        <div class="bilai-offer-container">
            <div class="bilai-offer-heading">
                <span class="bilai-offer-eyebrow">Bilai Ghor 12.12</span>
                <h1 id="bilai-offer-title">12.12 Mega Combo Offers</h1>
                <p>Limited-time special bundles for your cats.</p>
            </div>

            <div class="bilai-offer-grid">
                @foreach($offers as $offer)
                <article class="bilai-offer-card">
                    <div class="bilai-offer-media">
                        <span class="bilai-offer-badge">12.12 Offer</span>
                        @if(count($offer['images']) > 1)
                        <div class="bilai-offer-slider owl-carousel" role="region" aria-label="{{ $offer['name'] }} images">
                            @foreach($offer['images'] as $index => $image)
                            <div class="bilai-offer-slide">
                                <img src="{{ asset($image) }}" alt="{{ $offer['name'] }}: image {{ $index + 1 }} of {{ count($offer['images']) }}"
                                     width="430" height="530" loading="lazy" decoding="async">
                            </div>
                            @endforeach
                        </div>
                        @elseif(count($offer['images']) === 1)
                        <div class="bilai-offer-single-image">
                            <img src="{{ asset($offer['images'][0]) }}" alt="{{ $offer['name'] }}"
                                 width="430" height="530" loading="lazy" decoding="async">
                        </div>
                        @else
                        <div class="bilai-offer-no-image" aria-label="Image unavailable">Image coming soon</div>
                        @endif
                    </div>

                    <div class="bilai-offer-details">
                        <h2>{{ $offer['name'] }}</h2>
                        <div class="bilai-offer-price-row">
                            <span class="bilai-offer-price">৳{{ number_format($offer['offer_price']) }}</span>
                            <span class="bilai-offer-regular" aria-label="Regular price">৳{{ number_format($offer['regular_price']) }}</span>
                            <span class="bilai-offer-saving">Save ৳{{ number_format($offer['regular_price'] - $offer['offer_price']) }}</span>
                        </div>
                        <div class="bilai-offer-contents">
                            <h3>What's Inside</h3>
                            <ul>
                                @foreach($offer['items'] as $item)
                                <li><span>{{ $item['name'] }}</span><strong>×{{ $item['quantity'] }}</strong></li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="bilai-offer-actions">
                            @if($offer['available'] > 0)
                            <form action="{{ route('kitten.packs.cart', $offer['pack']->id) }}" method="post">
                                @csrf
                                <input type="hidden" name="qty" value="1">
                                <button type="submit" class="bilai-offer-add">Add to Cart</button>
                            </form>
                            <form action="{{ route('kitten.packs.cart', $offer['pack']->id) }}" method="post">
                                @csrf
                                <input type="hidden" name="qty" value="1">
                                <input type="hidden" name="order_now" value="1">
                                <button type="submit" class="bilai-offer-buy">Buy Now</button>
                            </form>
                            @else
                            <button type="button" disabled>{{ $offer['ended'] ? 'Offer Ended' : ($offer['upcoming'] ? 'Coming Soon' : 'Out of Stock') }}</button>
                            <button type="button" disabled>Buy Now</button>
                            @endif
                        </div>
                        <p class="bilai-offer-feedback" role="status" aria-live="polite"></p>
                    </div>
                </article>
                @endforeach
            </div>
        </div>
    </section>
</div>
@endsection

@push('script')
<script src="{{ asset_v('public/frontEnd/js/bilai-offer.js') }}" defer></script>
@endpush
