<?php

namespace App\Models;

use App\Traits\HasSlug;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Category extends Model
{
    use HasFactory, HasSlug, HasTranslations, SoftDeletes;

    protected $fillable = [
        'name_ar',
        'name_en',
        'description_ar',
        'description_en',
        'image',
        'status',
        'category_order',
        'slug',
        'meta_title_ar',
        'meta_title_en',
        'meta_description_ar',
        'meta_description_en',
    ];

    protected array $translatable = ['name', 'description', 'meta_title', 'meta_description'];

    /** Columns the URL slug is made from, English first (HasSlug). */
    protected array $slugSources = ['name_en', 'name_ar'];

    protected $casts = [
        'status' => 'boolean',
        'category_order' => 'integer',
    ];

    protected $appends = [];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
