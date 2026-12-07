<?php

namespace App\Traits;

use App\Support\Slug;

/**
 * Keeps the model's `slug` column filled for storefront URLs (see App\Support\Slug).
 *
 * A slug is generated once, when the record has none, from the columns listed in `$slugSources`
 * (English first). An admin can type their own; it is normalized but otherwise kept, so renaming a
 * product does not change its URL unless the admin clears the slug.
 */
trait HasSlug
{
    public static function bootHasSlug(): void
    {
        static::saving(function ($model) {
            $model->slug = filled($model->slug) ? Slug::make($model->slug) : null;
            $model->slug ??= Slug::from(...array_map(
                // Raw column values: HasTranslations' accessors would fall back to the other language.
                fn (string $column) => $model->getAttributes()[$column] ?? null,
                $model->slugSources,
            ));
        });
    }
}
