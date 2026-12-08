<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\BannerCategory;
use App\Support\ImageSize;

class HeroBannerService
{
    public function active(string $placementKey): ?Banner
    {
        if (! in_array($placementKey, [BannerCategory::HERO_TOP, BannerCategory::HERO_BOTTOM], true)) {
            return null;
        }

        return Banner::query()
            ->where('status', 1)
            ->whereHas('category', fn ($query) => $query->where('placement_key', $placementKey))
            ->latest('id')
            ->get(['id', 'category_id', 'image', 'image_alt', 'title', 'link'])
            ->first(function (Banner $banner) {
                return filled($banner->image) && ImageSize::of($banner->image) !== null;
            });
    }
}
