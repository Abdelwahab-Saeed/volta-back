{{--
    Toolbar + preview for long texts the storefront shows formatted (offer and product descriptions, articles,
    the About page). Include this partial once per page and add `data-rich-text` to the textareas.

    The text stays plain: the buttons only write the storefront's light format (## heading, - list, 1. list,
    **bold**, [text](link)), which src/lib/richText.js in volta-app renders. No HTML is ever stored.
    The preview below mirrors that parser; if you change one, change the other.
--}}
@once
@push('scripts')
<script>
(() => {
    const HEADING = /^\s*(#{1,6})\s*(.+?)\s*#*\s*$/;
    const BULLET = /^\s*[-*•]\s+(.*)$/;
    const NUMBERED = /^\s*\d+[.)]\s+(.*)$/;
    const INLINE = /\*\*(.+?)\*\*|\[([^\]]+)\]\(([^)\s]+)\)/g;
    const SITE_HOST = /^https?:\/\/(www\.)?volta-eg\.com(?=\/|$)/i;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    function safeHref(href) {
        const value = String(href || '').trim();
        if (SITE_HOST.test(value)) return value.replace(SITE_HOST, '') || '/';
        if (value.startsWith('/') && !value.startsWith('//')) return value;
        if (/^(https?:|mailto:|tel:)/i.test(value)) return value;
        return null;
    }

    function inlineHtml(text) {
        let html = '';
        let last = 0;
        for (const match of String(text).matchAll(INLINE)) {
            html += escapeHtml(text.slice(last, match.index));
            if (match[1] !== undefined) {
                html += `<strong class="font-bold text-navy-900">${inlineHtml(match[1])}</strong>`;
            } else {
                const href = safeHref(match[3]);
                html += href
                    ? `<a href="${escapeHtml(href)}" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline underline-offset-4">${inlineHtml(match[2])}</a>`
                    : escapeHtml(match[2]);
            }
            last = match.index + match[0].length;
        }
        return html + escapeHtml(text.slice(last));
    }

    function toHtml(text) {
        const blocks = [];
        let paragraph = null;
        let list = null;

        for (const line of String(text ?? '').replace(/\r\n?/g, '\n').split('\n')) {
            if (!line.trim()) { paragraph = list = null; continue; }

            const heading = HEADING.exec(line);
            if (heading) {
                paragraph = list = null;
                blocks.push(heading[1].length <= 2
                    ? `<h3 class="text-lg font-extrabold text-navy-900 pt-1">${inlineHtml(heading[2])}</h3>`
                    : `<h4 class="text-base font-extrabold text-navy-900 pt-1">${inlineHtml(heading[2])}</h4>`);
                continue;
            }

            const bullet = BULLET.exec(line);
            const numbered = bullet ? null : NUMBERED.exec(line);
            if (bullet || numbered) {
                const ordered = Boolean(numbered);
                if (!list || list.ordered !== ordered) {
                    paragraph = null;
                    list = { ordered, items: [] };
                    blocks.push(list);
                }
                list.items.push(inlineHtml((bullet || numbered)[1]));
                continue;
            }

            if (!paragraph) {
                list = null;
                paragraph = { lines: [] };
                blocks.push(paragraph);
            }
            paragraph.lines.push(inlineHtml(line.trim()));
        }

        return blocks.map((block) => {
            if (typeof block === 'string') return block;
            if (block.items) {
                const tag = block.ordered ? 'ol' : 'ul';
                return `<${tag} class="space-y-1 ps-6 ${block.ordered ? 'list-decimal' : 'list-disc'} marker:text-brand-500">${block.items.map((item) => `<li>${item}</li>`).join('')}</${tag}>`;
            }
            return `<p>${block.lines.join('<br>')}</p>`;
        }).join('');
    }

    // ---- Editing helpers: every change goes through insertText so Ctrl+Z still works.
    function replaceRange(textarea, start, end, text, selectStart, selectEnd) {
        textarea.focus();
        textarea.setSelectionRange(start, end);
        if (!document.execCommand('insertText', false, text)) {
            textarea.setRangeText(text, start, end, 'end');
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        }
        textarea.setSelectionRange(selectStart ?? start + text.length, selectEnd ?? start + text.length);
    }

    /** The whole lines the selection touches. */
    function selectedLines(textarea) {
        const { value, selectionStart: from, selectionEnd: to } = textarea;
        const start = from === 0 ? 0 : value.lastIndexOf('\n', from - 1) + 1;
        // A selection that ends just after a line break does not include the next line.
        let end = value.indexOf('\n', to > from && value[to - 1] === '\n' ? to - 1 : to);
        if (end === -1) end = value.length;
        return { start, end, lines: value.slice(start, end).split('\n') };
    }

    /** Adds `prefix(i)` to each selected line, or removes it when every line already has it. */
    function toggleLinePrefix(textarea, pattern, prefix) {
        const { start, end, lines } = selectedLines(textarea);
        const filled = lines.filter((line) => line.trim());
        if (!filled.length) {
            // An empty line: start it with the marker so the admin types right after it.
            const marker = prefix(1);
            replaceRange(textarea, start, end, marker);
            return;
        }
        const remove = filled.length > 0 && filled.every((line) => pattern.test(line));
        let n = 0;
        const next = lines.map((line) => {
            if (!line.trim()) return line;
            const bare = line.replace(HEADING_OR_LIST, '');
            return remove ? bare : prefix(++n) + bare;
        }).join('\n');
        replaceRange(textarea, start, end, next, start, start + next.length);
    }
    const HEADING_OR_LIST = /^\s*(#{1,6}\s*|[-*•]\s+|\d+[.)]\s+)/;

    function wrap(textarea, before, after, placeholder) {
        const { selectionStart: start, selectionEnd: end, value } = textarea;
        const selected = value.slice(start, end);
        const inner = selected || placeholder;
        replaceRange(textarea, start, end, before + inner + after, start + before.length, start + before.length + inner.length);
    }

    const ACTIONS = {
        heading: (t) => toggleLinePrefix(t, /^\s*#{1,6}\s*\S/, () => '## '),
        bold: (t) => wrap(t, '**', '**', 'نص عريض'),
        bullets: (t) => toggleLinePrefix(t, BULLET, () => '- '),
        numbers: (t) => toggleLinePrefix(t, NUMBERED, (n) => `${n}. `),
        link: (t) => {
            const url = window.prompt('الرابط: صفحة في المتجر مثل /product/12 أو /offers، أو رابط كامل يبدأ بـ https://');
            if (!url || !url.trim()) { t.focus(); return; }
            if (!safeHref(url)) {
                window.alert('الرابط غير صالح. اكتب مساراً يبدأ بـ / أو رابطاً كاملاً يبدأ بـ https://');
                t.focus();
                return;
            }
            wrap(t, '[', `](${url.trim()})`, 'نص الرابط');
        },
    };

    const BUTTONS = [
        ['heading', 'عنوان فرعي', '<span class="text-[13px] font-black">H</span>'],
        ['bold', 'عريض (Ctrl+B)', '<span class="text-[13px] font-black">B</span>'],
        ['bullets', 'قائمة نقاط', '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1" fill="currentColor"/><circle cx="4.5" cy="12" r="1" fill="currentColor"/><circle cx="4.5" cy="18" r="1" fill="currentColor"/></svg>'],
        ['numbers', 'قائمة مرقمة', '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M10 6h10M10 12h10M10 18h10"/><text x="2" y="8" font-size="7" fill="currentColor" stroke="none" font-weight="700">1</text><text x="2" y="14" font-size="7" fill="currentColor" stroke="none" font-weight="700">2</text><text x="2" y="20" font-size="7" fill="currentColor" stroke="none" font-weight="700">3</text></svg>'],
        ['link', 'رابط', '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244"/></svg>'],
    ];

    function enhance(textarea) {
        if (textarea.dataset.richTextReady) return;
        textarea.dataset.richTextReady = '1';

        const box = document.createElement('div');
        box.className = 'rounded-xl border bg-white overflow-hidden transition focus-within:ring-2 focus-within:ring-brand-500/20 '
            + (textarea.classList.contains('input-error') ? 'border-red-400' : 'border-slate-200 focus-within:border-brand-400');

        const bar = document.createElement('div');
        bar.className = 'flex flex-wrap items-center gap-0.5 px-1.5 py-1 border-b border-slate-200 bg-slate-50';
        bar.setAttribute('role', 'toolbar');
        bar.setAttribute('aria-label', 'تنسيق النص');

        const tools = document.createElement('div');
        tools.className = 'flex items-center gap-0.5';
        for (const [action, label, icon] of BUTTONS) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'icon-btn w-8 h-8';
            button.title = label;
            button.setAttribute('aria-label', label);
            button.innerHTML = icon;
            button.addEventListener('click', () => ACTIONS[action](textarea));
            tools.appendChild(button);
        }

        const tabs = document.createElement('div');
        tabs.className = 'ms-auto flex items-center rounded-lg bg-slate-200/70 p-0.5 text-xs font-bold';
        const tab = (label) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.className = 'px-2.5 h-7 rounded-md transition';
            tabs.appendChild(button);
            return button;
        };
        const writeTab = tab('كتابة');
        const previewTab = tab('معاينة');

        const preview = document.createElement('div');
        preview.dir = textarea.getAttribute('dir') || 'rtl';
        preview.className = 'hidden px-4 py-3 space-y-3 text-sm leading-7 text-slate-700 overflow-y-auto';

        const show = (previewing, focus = true) => {
            if (previewing) {
                preview.style.minHeight = `${textarea.offsetHeight}px`;
                preview.innerHTML = textarea.value.trim()
                    ? toHtml(textarea.value)
                    : '<p class="text-slate-400">لا يوجد نص بعد.</p>';
            }
            preview.classList.toggle('hidden', !previewing);
            textarea.classList.toggle('hidden', previewing);
            tools.classList.toggle('invisible', previewing);
            writeTab.className = `px-2.5 h-7 rounded-md transition ${previewing ? 'text-slate-500 hover:text-navy-900' : 'bg-white text-navy-900 shadow-sm'}`;
            previewTab.className = `px-2.5 h-7 rounded-md transition ${previewing ? 'bg-white text-navy-900 shadow-sm' : 'text-slate-500 hover:text-navy-900'}`;
            if (!previewing && focus) textarea.focus({ preventScroll: true });
        };
        writeTab.addEventListener('click', () => show(false));
        previewTab.addEventListener('click', () => show(true));

        textarea.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'b') {
                event.preventDefault();
                ACTIONS.bold(textarea);
            }
        });

        bar.append(tools, tabs);
        textarea.parentNode.insertBefore(box, textarea);
        box.append(bar, textarea, preview);
        textarea.classList.add('!border-0', '!rounded-none', '!shadow-none', '!ring-0', 'resize-y', 'min-h-[9rem]');
        textarea.classList.remove('resize-none');
        show(false, false);
    }

    document.querySelectorAll('textarea[data-rich-text]').forEach(enhance);
})();
</script>
@endpush
@endonce
