<?php

namespace App\Models;

use App\Traits\HasSlug;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model
{
    use HasSlug, HasTranslations, SoftDeletes;

    protected $fillable = [
        'title_ar', 'title_en', 'description_ar', 'description_en', 'image',
        'slug', 'meta_title_ar', 'meta_title_en', 'meta_description_ar', 'meta_description_en',
    ];

    protected array $translatable = ['title', 'description', 'meta_title', 'meta_description'];

    /** Columns the URL slug is made from, English first (HasSlug). */
    protected array $slugSources = ['title_en', 'title_ar'];
}
