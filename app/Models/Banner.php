<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Banner extends Model
{
    use HasFactory;
    protected $guarded = [];
    public const HOMEPAGE_CACHE_KEY = 'frontend_homepage_v4';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::HOMEPAGE_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::HOMEPAGE_CACHE_KEY));
    }
    public function category()
    {
        return $this->hasOne(BannerCategory::class,'id','category_id')->select('id','name');
    }
}
