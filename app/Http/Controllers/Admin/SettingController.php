<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Setting;
use App\Support\ContactNumber;

class SettingController extends Controller
{
    public function index()
    {
        $settings = Setting::all()->pluck('value', 'key');
        return view('admin.settings.index', compact('settings'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'phone' => ContactNumber::normalize($request->input('phone')),
            'whatsapp' => ContactNumber::normalize($request->input('whatsapp')),
            'email' => is_string($request->input('email')) ? strtolower(trim($request->input('email'))) : null,
        ]);

        $data = $request->validate([
            // The storefront shows these on every page, so they cannot be left empty.
            'phone' => ['required', 'string', 'regex:'.ContactNumber::PHONE],
            'whatsapp' => ['required', 'string', 'regex:'.ContactNumber::MOBILE],
            'email' => 'required|email|max:255',
            'facebook' => 'nullable|url',
            'tiktok' => 'nullable|url',
            'youtube' => 'nullable|url',
            'twitter' => 'nullable|url',
            'instagram' => 'nullable|url',
            'location_ar' => 'nullable|string|max:255',
            'location_en' => 'nullable|string|max:255',
        ], [
            'phone.regex' => 'رقم الهاتف غير صحيح. اكتبه بالأرقام فقط، مثل 01222245464 أو 19xxx.',
            'whatsapp.regex' => 'رقم واتساب يجب أن يكون رقم موبايل مصري صحيح، مثل 01287484676.',
        ], [
            'phone' => 'رقم الهاتف',
            'whatsapp' => 'رقم واتساب',
            'email' => 'البريد الإلكتروني',
        ]);

        foreach ($data as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return redirect()->route('admin.settings.index')->with('success', 'تم تحديث الإعدادات بنجاح');
    }
}
