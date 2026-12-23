<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Traits\ApiResponse;
use Illuminate\Support\Facades\App;

/**
 * GET /api/about: the "About us" page as the admin wrote it. `content` is in the request language (the other
 * language when that one is empty) and uses the storefront's light text format; `image` is a path on the
 * public disk, or null.
 */
class AboutPageController extends Controller
{
    use ApiResponse;

    public function show()
    {
        $settings = Setting::whereIn('key', \App\Http\Controllers\Admin\AboutPageController::KEYS)->pluck('value', 'key');

        $content = collect(array_unique([App::getLocale(), ...config('app.supported_locales')]))
            ->map(fn (string $locale) => $settings["about_content_{$locale}"] ?? null)
            ->first(fn (?string $value) => filled($value));

        return $this->successResponse([
            'image' => $settings['about_image'] ?? null,
            'content' => $content,
        ], __('api.about_fetched'));
    }
}
