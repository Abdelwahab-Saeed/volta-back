@extends('admin.layouts.app')

@section('title', 'صفحة من نحن')
@section('subtitle', 'الصورة والنص اللذان يظهران في صفحة "من نحن" في المتجر، كما تكتبهما هنا بالضبط.')

@section('actions')
    <a href="{{ rtrim(config('app.frontend_url'), '/') }}/about-us" target="_blank" rel="noopener" class="btn-ghost">
        <x-admin.icon name="external" class="w-4 h-4" />
        عرض الصفحة في المتجر
    </a>
@endsection

@section('content')
<form action="{{ route('admin.about-page.update') }}" method="POST" enctype="multipart/form-data" class="max-w-5xl space-y-6">
    @csrf

    <section class="card p-6 space-y-5">
        <div>
            <h2 class="section-title">صورة الصفحة</h2>
            <p class="hint mt-1">اختيارية. تظهر بجانب النص على الشاشات الكبيرة وفوقه على الموبايل.</p>
        </div>

        @include('admin.partials.image-upload', [
            'name' => 'about_image',
            'label' => 'الصورة',
            'current' => $about['about_image'] ?? null,
            'accept' => 'image/*',
            'hint' => 'PNG أو JPG أو WebP، يفضّل صورة عرضية أو مربعة بجودة جيدة',
            'previewClass' => 'w-48 h-36 object-cover',
        ])

        @if (! empty($about['about_image']))
            <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600">
                <input type="checkbox" name="remove_image" value="1" class="rounded border-slate-300 text-red-600 focus:ring-red-500">
                حذف الصورة الحالية (تظهر الصفحة بدون صورة)
            </label>
        @endif
    </section>

    <section class="card p-6 space-y-5">
        <div>
            <h2 class="section-title">محتوى الصفحة</h2>
            <p class="hint mt-1">يظهر للزائر حسب لغته؛ إذا تركت إحدى اللغتين فارغة يظهر نص اللغة الأخرى. بيانات التواصل تظهر تلقائياً أسفل الصفحة من الإعدادات.</p>
        </div>

        @include('admin.partials.translatable-field', [
            'field' => 'about_content', 'model' => (object) $about->all(), 'textarea' => true, 'rows' => 18, 'rich' => true,
            'hint' => view('admin.partials.formatting-hint')->render(),
        ])

        @include('admin.partials.form-actions', ['submit' => 'حفظ الصفحة', 'cancel' => route('admin.about-page.edit')])
    </section>
</form>
@endsection
