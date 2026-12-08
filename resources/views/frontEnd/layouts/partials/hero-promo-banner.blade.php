<section class="bilai-hero-promo bilai-hero-promo--{{ $placement }}" aria-label="{{ $placement === 'top' ? 'Promotion above hero' : 'Promotion below hero' }}">
    <div class="bilai-container">
        <x-picture :src="$banner->image"
            :alt="$banner->image_alt ?: ($banner->title ?: 'Bilai Ghor promotion')"
            :size="\App\Support\ImageSize::of($banner->image)"
            :loading="$placement === 'top' ? 'eager' : 'lazy'"
            decoding="async" />
    </div>
</section>
