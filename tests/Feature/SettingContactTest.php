<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingContactTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_08_000000_add_contact_settings.php';

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function save(array $values)
    {
        return $this->actingAs($this->admin())->post(route('admin.settings.store'), $values + [
            'phone' => '01222245464',
            'whatsapp' => '01287484676',
            'email' => 'info@volta-eg.com',
        ]);
    }

    public function test_migration_adds_the_current_contacts_with_the_new_whatsapp_number(): void
    {
        $this->assertDatabaseHas('settings', ['key' => 'phone', 'value' => '01222245464']);
        $this->assertDatabaseHas('settings', ['key' => 'whatsapp', 'value' => '01287484676']);
        $this->assertDatabaseHas('settings', ['key' => 'email', 'value' => 'info@volta-eg.com']);

        $this->getJson('/api/settings')->assertOk()->assertJson([
            'phone' => '01222245464',
            'whatsapp' => '01287484676',
            'email' => 'info@volta-eg.com',
        ]);
    }

    public function test_migration_keeps_values_an_admin_already_saved_and_rolls_back(): void
    {
        Setting::where('key', 'whatsapp')->update(['value' => '01011112222']);

        $migration = require database_path(self::MIGRATION);
        $migration->up();

        $this->assertDatabaseHas('settings', ['key' => 'whatsapp', 'value' => '01011112222']);
        $this->assertSame(1, Setting::where('key', 'whatsapp')->count());

        $migration->down();

        $this->assertDatabaseMissing('settings', ['key' => 'phone']);
        $this->assertDatabaseMissing('settings', ['key' => 'whatsapp']);
        $this->assertDatabaseMissing('settings', ['key' => 'email']);
    }

    public function test_settings_page_shows_the_contact_fields(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('name="phone"', false)
            ->assertSee('name="whatsapp"', false)
            ->assertSee('name="email"', false)
            ->assertSee('value="01287484676"', false);
    }

    public function test_admin_can_change_the_contacts_and_numbers_are_cleaned(): void
    {
        $this->save([
            'phone' => ' 19 123 ',
            'whatsapp' => '٠١٠ 1234-5678',
            'email' => ' Sales@Volta-EG.com ',
        ])->assertRedirect(route('admin.settings.index'))->assertSessionHasNoErrors();

        $this->getJson('/api/settings')->assertJson([
            'phone' => '19123',
            'whatsapp' => '01012345678',
            'email' => 'sales@volta-eg.com',
        ]);
    }

    public function test_international_forms_are_accepted(): void
    {
        $this->save(['phone' => '+20 2 1234 5678', 'whatsapp' => '00201287484676'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['key' => 'phone', 'value' => '+20212345678']);
        $this->assertDatabaseHas('settings', ['key' => 'whatsapp', 'value' => '+201287484676']);
    }

    public function test_invalid_or_empty_contacts_are_rejected_and_nothing_changes(): void
    {
        $this->save(['whatsapp' => '0222345678'])->assertSessionHasErrors('whatsapp');      // a landline, not a mobile
        $this->save(['phone' => 'call us'])->assertSessionHasErrors('phone');
        $this->save(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->save(['phone' => '', 'whatsapp' => '', 'email' => ''])
            ->assertSessionHasErrors(['phone', 'whatsapp', 'email']);

        $this->assertDatabaseHas('settings', ['key' => 'whatsapp', 'value' => '01287484676']);
        $this->assertDatabaseHas('settings', ['key' => 'phone', 'value' => '01222245464']);
    }
}
