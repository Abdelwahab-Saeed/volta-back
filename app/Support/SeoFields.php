<?php

namespace App\Support;

/**
 * The search-engine fields products, categories and posts share (see the add_seo_fields migration).
 * All optional: the storefront derives a title and description when they are empty.
 */
class SeoFields
{
    /** Google shows about this many characters; longer texts are cut in the result. */
    public const TITLE_LENGTH = 60;

    public const DESCRIPTION_LENGTH = 155;

    public const RULES = [
        'slug' => 'nullable|string|max:120',
        'meta_title_ar' => 'nullable|string|max:255',
        'meta_title_en' => 'nullable|string|max:255',
        'meta_description_ar' => 'nullable|string|max:500',
        'meta_description_en' => 'nullable|string|max:500',
    ];
}
