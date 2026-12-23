{{-- Shared by create and edit. $post is null on create. --}}
@php($post = $post ?? null)
<div class="space-y-6">
    @include('admin.partials.translatable-field', ['field' => 'title', 'model' => $post])

    @include('admin.partials.translatable-field', [
        'field' => 'description', 'model' => $post, 'textarea' => true, 'rows' => 12, 'rich' => true,
        'hint' => view('admin.partials.formatting-hint')->render(),
    ])

    @include('admin.partials.image-upload', [
        'name' => 'image',
        'label' => 'صورة المقال',
        'current' => $post?->image,
        'accept' => 'image/*',
        'hint' => 'PNG, JPG, GIF حتى 10MB. تظهر أيضاً عند مشاركة المقال على فيسبوك وواتساب.',
        'previewClass' => 'w-40 h-28 object-cover',
    ])

    <div class="border-t border-slate-100 pt-6">
        @include('admin.partials.seo-fields', ['model' => $post, 'path' => 'blog', 'nameField' => 'title'])
    </div>
</div>
