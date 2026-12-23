<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ManagesUploads;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

/**
 * The storefront's "About us" page: an optional image and one text per language, written in the storefront's
 * light format. Stored as settings rows (about_image, about_content_ar, about_content_en) and served by
 * GET /api/about.
 */
class AboutPageController extends Controller
{
    use ManagesUploads;

    public const KEYS = ['about_image', 'about_content_ar', 'about_content_en'];

    public function edit()
    {
        $about = collect(array_fill_keys(self::KEYS, null))
            ->merge(Setting::whereIn('key', self::KEYS)->pluck('value', 'key'));

        return view('admin.about-page.edit', compact('about'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'about_content_ar' => 'nullable|string|max:20000',
            'about_content_en' => 'nullable|string|max:20000',
            'about_image' => 'nullable|image|max:10240',
            'remove_image' => 'nullable|boolean',
        ], [], [
            'about_content_ar' => 'المحتوى (بالعربية)',
            'about_content_en' => 'المحتوى (بالإنجليزية)',
            'about_image' => 'الصورة',
        ]);

        $current = Setting::where('key', 'about_image')->value('value');
        $image = $this->replaceUpload($request, 'about_image', $current, 'about');

        if ($request->boolean('remove_image') && ! $request->hasFile('about_image')) {
            $this->deleteUpload($current);
            $image = null;
        }

        $values = [
            'about_content_ar' => $data['about_content_ar'] ?? null,
            'about_content_en' => $data['about_content_en'] ?? null,
            'about_image' => $image,
        ];

        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return redirect()->route('admin.about-page.edit')->with('success', 'تم حفظ صفحة "من نحن" بنجاح');
    }
}
