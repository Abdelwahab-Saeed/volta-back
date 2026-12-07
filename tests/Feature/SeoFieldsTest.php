<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Slugs and meta texts for the storefront's search-engine tags (add_seo_fields migration, HasSlug, SeoFields).
 */
class SeoFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_slug_comes_from_the_first_part_of_the_english_name(): void
    {
        $product = Product::factory()->create([
            'name_en' => 'VOLTA 10KVA Automatic Voltage Stabilizer | Strong protection | 3-year warranty',
        ]);

        $this->assertSame('volta-10kva-automatic-voltage-stabilizer', $product->slug);
    }

    public function test_slug_falls_back_to_the_arabic_name(): void
    {
        $category = Category::factory()->create(['name_en' => '', 'name_ar' => 'استبليزر فولتا']);

        $this->assertNotEmpty($category->slug);
        $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $category->slug);
    }

    public function test_long_names_are_cut_on_a_word_boundary(): void
    {
        $slug = Slug::make(str_repeat('stabilizer ', 20));

        $this->assertLessThanOrEqual(Slug::MAX_LENGTH, strlen($slug));
        $this->assertStringEndsWith('stabilizer', $slug);
    }

    public function test_a_typed_slug_is_normalized_and_kept_when_the_name_changes(): void
    {
        $product = Product::factory()->create(['name_en' => 'Old name', 'slug' => ' My Stabilizer 10 KVA! ']);
        $this->assertSame('my-stabilizer-10-kva', $product->slug);

        $product->update(['name_en' => 'New name']);
        $this->assertSame('my-stabilizer-10-kva', $product->fresh()->slug);

        // Clearing it generates a new one from the current name.
        $product->update(['slug' => '']);
        $this->assertSame('new-name', $product->fresh()->slug);
    }

    public function test_migration_fills_slugs_without_touching_updated_at(): void
    {
        $migration = require database_path('migrations/2026_12_04_000000_add_seo_fields_to_products_categories_and_posts.php');
        $migration->down();

        $updatedAt = '2026-01-02 03:04:05';
        $postId = DB::table('posts')->insertGetId([
            'title_ar' => 'ما هو الاستبليزر؟', 'title_en' => 'What is a stabilizer?',
            'description_ar' => 'و', 'description_en' => 'D', 'created_at' => $updatedAt, 'updated_at' => $updatedAt,
        ]);

        $migration->up();

        $this->assertDatabaseHas('posts', ['id' => $postId, 'slug' => 'what-is-a-stabilizer', 'updated_at' => $updatedAt]);
    }

    public function test_product_api_sends_the_seo_fields_and_category_id(): void
    {
        $product = Product::factory()->create([
            'name_en' => 'Voltage Stabilizer',
            'meta_title_ar' => 'استبليزر أوتوماتيك 10 ك.ف.أ',
            'meta_title_en' => 'Automatic Stabilizer 10 KVA',
            'meta_description_en' => 'Short description.',
        ]);

        $this->getJson("/api/products/{$product->id}", ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.category_id', $product->category_id)
            ->assertJsonPath('data.slug', 'voltage-stabilizer')
            ->assertJsonPath('data.meta_title', 'Automatic Stabilizer 10 KVA')
            ->assertJsonPath('data.meta_title_ar', 'استبليزر أوتوماتيك 10 ك.ف.أ')
            ->assertJsonPath('data.meta_description', 'Short description.')
            ->assertJsonPath('data.updated_at', $product->updated_at->toIso8601String());

        // The list carries the same fields: the sitemap and prerendered pages are built from it.
        $this->getJson('/api/products')->assertJsonPath('data.items.0.slug', 'voltage-stabilizer')
            ->assertJsonPath('data.items.0.category_id', $product->category_id);
    }

    public function test_category_and_post_apis_send_slugs(): void
    {
        $category = Category::factory()->create(['name_en' => 'Automatic Stabilizers', 'status' => true]);
        $post = Post::create(['title_ar' => 'م', 'title_en' => 'Three-phase stabilizers', 'description_ar' => 'و', 'description_en' => 'D']);

        $this->getJson('/api/categories')->assertJsonPath('data.0.slug', 'automatic-stabilizers');
        $this->getJson("/api/posts/{$post->id}")->assertJsonPath('data.slug', 'three-phase-stabilizers')
            ->assertJsonStructure(['data' => ['meta_title', 'meta_description', 'updated_at']]);
    }

    public function test_admin_saves_the_seo_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $post = Post::create(['title_ar' => 'م', 'title_en' => 'Post', 'description_ar' => 'و', 'description_en' => 'D']);

        $this->actingAs($admin)->get(route('admin.posts.edit', $post))->assertOk()->assertSee('الظهور في جوجل');

        $this->actingAs($admin)->put(route('admin.posts.update', $post), [
            'title_ar' => 'م', 'title_en' => 'Post', 'description_ar' => 'و', 'description_en' => 'D',
            'slug' => 'Choosing A Stabilizer',
            'meta_title_ar' => 'إزاي تختار مثبت جهد',
            'meta_description_ar' => 'دليل سريع لحساب الأحمال.',
        ])->assertRedirect(route('admin.posts.index'));

        $this->assertDatabaseHas('posts', [
            'id' => $post->id,
            'slug' => 'choosing-a-stabilizer',
            'meta_title_ar' => 'إزاي تختار مثبت جهد',
            'meta_description_ar' => 'دليل سريع لحساب الأحمال.',
        ]);

        $category = Category::factory()->create();
        $this->actingAs($admin)->put(route('admin.categories.update', $category), [
            'name_ar' => 'قسم', 'name_en' => 'Section', 'status' => 1,
            'meta_title_ar' => str_repeat('ط', 256),
        ])->assertSessionHasErrors('meta_title_ar');
    }
}
