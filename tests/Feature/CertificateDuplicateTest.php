<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sending the same "add certificate" form more than once (double click, refresh) adds one certificate. */
class CertificateDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function send(array $data = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.certificates.store'), $data + [
            '_submission' => 'form-1',
            'title_ar' => 'أيزو 9001',
            'image' => UploadedFile::fake()->image('cert.jpg', 60, 80),
            'is_active' => '1',
        ]);
    }

    public function test_same_form_sent_four_times_adds_one_certificate_and_one_image(): void
    {
        foreach (range(1, 4) as $ignored) {
            $this->send()->assertRedirect(route('admin.certificates.index'))->assertSessionHasNoErrors();
        }

        $this->assertSame(1, Certificate::count());
        $this->assertCount(1, Storage::disk('public')->files('uploads/certificates'));
    }

    public function test_changed_content_or_a_fresh_form_still_adds_a_new_certificate(): void
    {
        $this->send();
        $this->send(['title_ar' => 'أيزو 14001']); // browser back, then a different certificate
        $this->send(['image' => UploadedFile::fake()->image('other.jpg', 90, 80)]);
        $this->send(['_submission' => 'form-2']);

        $this->assertSame(4, Certificate::count());
    }

    public function test_a_failed_validation_can_be_sent_again(): void
    {
        $this->send(['title_ar' => ''])->assertSessionHasErrors('title_ar');
        $this->send()->assertSessionHasNoErrors();

        $this->assertSame(1, Certificate::count());
    }

    public function test_a_failed_save_can_be_sent_again(): void
    {
        $fail = true;
        Certificate::creating(function () use (&$fail) {
            throw_if($fail, new \RuntimeException('database down'));
        });

        $this->send()->assertStatus(500);
        $fail = false;
        $this->send()->assertSessionHasNoErrors();

        $this->assertSame(1, Certificate::count());
    }

    public function test_every_create_page_carries_its_own_submission_id(): void
    {
        $ids = [];
        foreach (range(1, 2) as $ignored) {
            $html = $this->actingAs($this->admin)->get(route('admin.certificates.create'))->assertOk()
                ->assertSee('data-submit-once', false)->getContent();
            $this->assertSame(1, preg_match('/name="_submission" value="([0-9a-f-]{36})"/', $html, $match));
            $ids[] = $match[1];
        }

        $this->assertNotSame($ids[0], $ids[1]);
    }
}
