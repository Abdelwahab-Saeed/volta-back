<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The storefront's "About us" page: written in the admin (settings rows), served by GET /api/about.
 */
class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_migration_starts_from_the_text_the_page_showed(): void
    {
        $this->getJson('/api/about', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.image', null)
            ->assertJsonPath('data.content', fn (string $content) => str_contains($content, '## رؤيتنا'));

        $this->getJson('/api/about', ['Accept-Language' => 'en'])
            ->assertJsonPath('data.content', fn (string $content) => str_contains($content, '## Our Vision'));
    }

    public function test_migration_keeps_what_an_admin_saved(): void
    {
        Setting::where('key', 'about_content_ar')->update(['value' => 'نص الأدمن']);

        $migration = require database_path('migrations/2026_12_23_000000_add_about_page_settings.php');
        $migration->up();

        $this->assertDatabaseHas('settings', ['key' => 'about_content_ar', 'value' => 'نص الأدمن']);
        $this->assertSame(1, Setting::where('key', 'about_content_ar')->count());
    }

    public function test_content_falls_back_to_the_other_language(): void
    {
        Setting::where('key', 'about_content_en')->update(['value' => null]);
        Setting::where('key', 'about_content_ar')->update(['value' => '## عن فولتا']);

        $this->getJson('/api/about', ['Accept-Language' => 'en'])
            ->assertJsonPath('data.content', '## عن فولتا');
    }

    public function test_settings_api_leaves_the_about_texts_out(): void
    {
        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonMissingPath('about_content_ar')
            ->assertJsonMissingPath('about_image');
    }

    public function test_admin_saves_the_text_as_typed_and_an_image(): void
    {
        Storage::fake('public');
        $text = "## من نحن\n\n- نقطة أولى\n- **نقطة** ثانية";

        $this->actingAs($this->admin())
            ->post(route('admin.about-page.update'), [
                'about_content_ar' => $text,
                'about_content_en' => 'About',
                'about_image' => UploadedFile::fake()->image('about.png', 800, 600),
            ])
            ->assertRedirect(route('admin.about-page.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame($text, Setting::where('key', 'about_content_ar')->value('value'));
        $image = Setting::where('key', 'about_image')->value('value');
        $this->assertStringStartsWith('about/', $image);
        Storage::disk('public')->assertExists($image);

        $this->getJson('/api/about', ['Accept-Language' => 'ar'])
            ->assertJsonPath('data.content', $text)
            ->assertJsonPath('data.image', $image);
    }

    public function test_admin_can_remove_the_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('about/old.webp', 'x');
        Setting::where('key', 'about_image')->update(['value' => 'about/old.webp']);

        $this->actingAs($this->admin())
            ->post(route('admin.about-page.update'), ['about_content_ar' => 'نص', 'remove_image' => '1'])
            ->assertRedirect();

        $this->assertNull(Setting::where('key', 'about_image')->value('value'));
        Storage::disk('public')->assertMissing('about/old.webp');
    }

    public function test_saving_without_a_new_image_keeps_the_current_one(): void
    {
        Setting::where('key', 'about_image')->update(['value' => 'about/current.webp']);

        $this->actingAs($this->admin())
            ->post(route('admin.about-page.update'), ['about_content_ar' => 'نص'])
            ->assertRedirect();

        $this->assertSame('about/current.webp', Setting::where('key', 'about_image')->value('value'));
    }

    public function test_only_admins_can_edit_it(): void
    {
        $this->get(route('admin.about-page.edit'))->assertRedirect();
    }
}
