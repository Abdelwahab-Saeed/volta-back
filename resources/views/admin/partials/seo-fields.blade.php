{{--
    Search-engine fields (slug, meta title, meta description) with live character counters and a preview of the
    Google result in Arabic. All optional: the storefront derives the title and description when they are empty.
    Params: $model (nullable, for edit forms), $path (URL segment: 'product' | 'category' | 'blog'),
            $nameField ('name' | 'title': the field the preview falls back to).
--}}
@php
    use App\Support\SeoFields;
    $model = $model ?? null;
    $nameField = $nameField ?? 'name';
    $urlBase = 'volta-eg.com/' . $path . '/' . ($model?->id ? $model->id . '-' : '');
@endphp
<div class="space-y-5" data-seo-fields data-name-field="{{ $nameField }}">
    <div>
        <h2 class="section-title">الظهور في جوجل</h2>
        <p class="hint mt-1">اختياري. لو تركتها فارغة يتم أخذ العنوان من الاسم والوصف من أول الوصف تلقائياً. اكتبها لو عايز تتحكم في شكل النتيجة في جوجل.</p>
    </div>

    {{-- Preview of the Arabic result, updated as you type --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4" dir="rtl" aria-hidden="true">
        <p class="text-xs text-slate-500 mb-1">معاينة نتيجة جوجل</p>
        <p class="text-xs text-emerald-700 truncate" dir="ltr" data-seo-preview-url>{{ $urlBase }}{{ $model?->slug }}</p>
        <p class="text-lg text-[#1a0dab] font-medium leading-snug line-clamp-1" data-seo-preview-title></p>
        <p class="text-sm text-slate-600 leading-relaxed line-clamp-2" data-seo-preview-description></p>
    </div>

    <div>
        <label for="slug" class="label">رابط الصفحة (Slug)</label>
        <div class="flex items-stretch rounded-xl overflow-hidden border border-slate-200 focus-within:border-brand-500 @error('slug') border-red-400 @enderror" dir="ltr">
            <span class="hidden sm:flex items-center px-3 bg-slate-50 text-xs text-slate-500 border-r border-slate-200 whitespace-nowrap">{{ $urlBase }}</span>
            <input type="text" name="slug" id="slug" value="{{ old('slug', $model?->slug) }}" dir="ltr" maxlength="120"
                placeholder="voltage-stabilizer-10kva" class="flex-1 min-w-0 px-3 py-2.5 text-left outline-none" data-seo-slug data-url-base="{{ $urlBase }}">
        </div>
        <p class="hint">حروف إنجليزية صغيرة وأرقام وشرطات. يتولّد تلقائياً من الاسم الإنجليزي؛ امسحه ليتولّد من جديد. تغييره لا يكسر الروابط القديمة.</p>
        @error('slug')<p class="field-error">{{ $message }}</p>@enderror
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        @foreach (['ar' => ['rtl', 'ع', 'عنوان جوجل (بالعربية)'], 'en' => ['ltr', 'EN', 'عنوان جوجل (بالإنجليزية)']] as $locale => [$dir, $tag, $label])
            @php($input = "meta_title_{$locale}")
            <div>
                <label for="{{ $input }}" class="label flex items-center gap-2">
                    <span class="inline-flex items-center justify-center min-w-[1.75rem] h-5 px-1 rounded-md bg-slate-100 text-[10px] font-extrabold text-slate-500">{{ $tag }}</span>
                    {{ $label }}
                    <span class="ms-auto text-xs font-semibold tabular-nums text-slate-400" data-seo-count-for="{{ $input }}" data-limit="{{ SeoFields::TITLE_LENGTH }}"></span>
                </label>
                <input type="text" name="{{ $input }}" id="{{ $input }}" value="{{ old($input, $model?->{$input}) }}" dir="{{ $dir }}" maxlength="255"
                    placeholder="{{ $locale === 'ar' ? 'مثال: استبليزر أوتوماتيك 10 ك.ف.أ فولتا' : 'e.g. VOLTA 10 KVA Automatic Voltage Stabilizer' }}"
                    class="input {{ $dir === 'ltr' ? 'text-left' : '' }} @error($input) input-error @enderror" data-seo-input>
                @error($input)<p class="field-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['ar' => ['rtl', 'ع', 'وصف جوجل (بالعربية)'], 'en' => ['ltr', 'EN', 'وصف جوجل (بالإنجليزية)']] as $locale => [$dir, $tag, $label])
            @php($input = "meta_description_{$locale}")
            <div>
                <label for="{{ $input }}" class="label flex items-center gap-2">
                    <span class="inline-flex items-center justify-center min-w-[1.75rem] h-5 px-1 rounded-md bg-slate-100 text-[10px] font-extrabold text-slate-500">{{ $tag }}</span>
                    {{ $label }}
                    <span class="ms-auto text-xs font-semibold tabular-nums text-slate-400" data-seo-count-for="{{ $input }}" data-limit="{{ SeoFields::DESCRIPTION_LENGTH }}"></span>
                </label>
                <textarea name="{{ $input }}" id="{{ $input }}" rows="3" dir="{{ $dir }}" maxlength="500"
                    class="input {{ $dir === 'ltr' ? 'text-left' : '' }} @error($input) input-error @enderror" data-seo-input>{{ old($input, $model?->{$input}) }}</textarea>
                @error($input)<p class="field-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
    <p class="hint -mt-2">العنوان حوالي {{ SeoFields::TITLE_LENGTH }} حرف والوصف حوالي {{ SeoFields::DESCRIPTION_LENGTH }} حرف؛ جوجل يقص الزيادة. اكتب نص عادي بدون رموز أو إيموجي.</p>
</div>

@once
@push('scripts')
<script>
    // Counters and the Google preview of partials/seo-fields. Falls back to the name and description fields,
    // the same way the storefront does when the SEO fields are empty.
    (function () {
        const root = document.querySelector('[data-seo-fields]');
        if (!root) return;
        const form = root.closest('form');
        const value = name => (form.querySelector(`[name="${name}"]`)?.value || '').trim();
        const plain = text => text
            .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')            // [text](url) → text
            .replace(/[#*_`>|]+/g, ' ')                          // markdown and separator symbols
            .replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}]/gu, '') // emoji
            .replace(/\s+/g, ' ').trim();
        const cut = (text, max) => text.length <= max ? text : text.slice(0, text.lastIndexOf(' ', max) > 0 ? text.lastIndexOf(' ', max) : max) + '…';

        function update() {
            root.querySelectorAll('[data-seo-count-for]').forEach(counter => {
                const length = value(counter.dataset.seoCountFor).length;
                const limit = Number(counter.dataset.limit);
                counter.textContent = `${length} / ${limit}`;
                counter.classList.toggle('text-amber-600', length > limit);
                counter.classList.toggle('text-slate-400', length <= limit);
            });

            const nameField = root.dataset.nameField;
            const title = value('meta_title_ar') || plain(value(`${nameField}_ar`).split('|')[0]);
            root.querySelector('[data-seo-preview-title]').textContent = cut(title, 65) + (title ? ' | فولتا' : '');
            root.querySelector('[data-seo-preview-description]').textContent = cut(plain(value('meta_description_ar') || value('description_ar')), 160);
            const slug = root.querySelector('[data-seo-slug]');
            root.querySelector('[data-seo-preview-url]').textContent = slug.dataset.urlBase + (slug.value.trim() || '…');
        }

        form.addEventListener('input', update);
        update();
    })();
</script>
@endpush
@endonce
