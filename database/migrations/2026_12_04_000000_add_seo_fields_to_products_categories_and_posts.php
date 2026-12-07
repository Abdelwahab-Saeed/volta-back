<?php

use App\Support\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Search-engine fields for the storefront pages of products, categories and blog posts:
 *
 * - slug: the readable part of the URL (/product/12-voltage-stabilizer-10kva). Filled here for existing
 *   rows from the English name/title, then kept up to date by the HasSlug trait.
 * - meta_title_* / meta_description_*: optional texts for the browser tab and Google's result. When empty
 *   the storefront derives them from the name and description.
 *
 * The backfill writes through the query builder so updated_at stays as it was: the sitemap reports it as
 * the date each page last changed.
 */
return new class extends Migration
{
    /** table => [column the new ones go after, columns the slug is made from (English first)] */
    private const TABLES = [
        'products' => ['name_en', ['name_en', 'name_ar']],
        'categories' => ['name_en', ['name_en', 'name_ar']],
        'posts' => ['title_en', ['title_en', 'title_ar']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$after, $sources]) {
            Schema::table($table, function (Blueprint $table) use ($after) {
                $table->string('slug', 120)->nullable()->after($after);
                $table->string('meta_title_ar')->nullable()->after('slug');
                $table->string('meta_title_en')->nullable()->after('meta_title_ar');
                $table->string('meta_description_ar', 500)->nullable()->after('meta_title_en');
                $table->string('meta_description_en', 500)->nullable()->after('meta_description_ar');
            });

            DB::table($table)->orderBy('id')->select(['id', ...$sources])->chunkById(200, function ($rows) use ($table, $sources) {
                foreach ($rows as $row) {
                    $slug = Slug::from(...array_map(fn ($column) => $row->{$column}, $sources));

                    if ($slug !== null) {
                        DB::table($table)->where('id', $row->id)->update(['slug' => $slug]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['slug', 'meta_title_ar', 'meta_title_en', 'meta_description_ar', 'meta_description_en']);
            });
        }
    }
};
