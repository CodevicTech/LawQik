for (const field of document.querySelectorAll('textarea[data-story]')) {
    const form = field.form;
    const section = form.elements.namedItem('section');
    const panel = document.querySelector('#story-tools').content.firstElementChild.cloneNode(true);
    field.after(panel);
    const editor = panel.querySelector('[contenteditable]');
    const picker = panel.querySelector('input');
    const error = panel.querySelector('[role=alert]');
    const pending = new Map();
    function image(url) {
        const img = document.createElement('img');
        img.src = url.replace(/^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?\//, '/');
        img.dataset.original = url;
        img.style.cssText = 'display:block;max-width:100%;max-height:260px;margin:8px auto';
        return img;
    }
    const saved = JSON.parse(field.dataset.story);
    if (!saved.length) editor.textContent = field.value;
    for (const part of saved) {
        if (part.image) editor.append(image(part.image));
        else {
            let node = document.createTextNode(part.text);
            for (const [flag, tag] of [['bold','b'],['italic','i'],['underline','u']]) {
                if (part[flag]) {
                    const wrapper = document.createElement(tag);
                    wrapper.append(node);
                    node = wrapper;
                }
            }
            editor.append(node);
        }
    }
    function toggle() {
        panel.hidden = !!section && section.value !== 'news';
        field.hidden = !panel.hidden;
        field.required = panel.hidden;
    }
    toggle();
    section?.addEventListener('change', toggle);
    editor.addEventListener('paste', event => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    editor.addEventListener('drop', event => event.preventDefault());
    panel.querySelectorAll('[data-format]').forEach(button => {
        button.onmousedown = e => e.preventDefault();
        button.onclick = () => {
            editor.focus();
            document.execCommand(button.dataset.format);
        };
    });
    let range;
    panel.querySelector('[data-insert]').onclick = () => {
        const selection = window.getSelection();
        range = selection.rangeCount && editor.contains(selection.getRangeAt(0).commonAncestorContainer)
            ? selection.getRangeAt(0).cloneRange() : document.createRange();
        if (!editor.contains(range.commonAncestorContainer)) range.selectNodeContents(editor);
        range.collapse(false);
        picker.click();
    };
    picker.onchange = () => {
        for (const file of picker.files) {
            const url = URL.createObjectURL(file);
            pending.set(url, file);
            const img = image(url);
            range.insertNode(img);
            range.setStartAfter(img);
            range.collapse(true);
        }
        editor.focus();
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        picker.value = '';
    };
    let parts, files;
    form.addEventListener('submit', event => {
        if (panel.hidden) return;
        parts = [];
        files = [];
        function visit(node, style = {}) {
            if (node.nodeType === Node.TEXT_NODE) {
                parts.push({text: node.data, ...style});
            } else if (node.tagName === 'IMG') {
                const url = node.dataset.original;
                parts.push(pending.has(url) ? {upload: files.push(pending.get(url)) - 1} : {image: url});
            } else if (node.tagName === 'BR') {
                parts.push({text:'\n'});
            } else {
                if (node !== editor && ['DIV','P'].includes(node.tagName) && parts.length) parts.push({text:'\n'});
                const next = {...style};
                if (['B','STRONG'].includes(node.tagName)) next.bold = true;
                if (['I','EM'].includes(node.tagName)) next.italic = true;
                if (node.tagName === 'U') next.underline = true;
                node.childNodes.forEach(child => visit(child, next));
            }
        }
        visit(editor);
        field.value = parts.map(p => p.text || '').join('').trim();
        const all = [...files, ...form.elements.cover_image.files];
        error.textContent = !field.value || field.value.length > 20000 ? 'Enter 1–20,000 characters.'
            : editor.querySelectorAll('img').length > 10 ? 'Use up to 10 article images.'
            : all.some(f => f.size > 2097152) || all.reduce((n,f) => n + f.size, 0) > 8000000
                ? 'Reduce image sizes before publishing.' : '';
        if (error.textContent) {
            event.preventDefault();
            editor.focus();
        }
    });
    form.addEventListener('formdata', event => {
        if (panel.hidden || !parts) return;
        event.formData.set('news_content', JSON.stringify(parts));
        files.forEach(file => event.formData.append('article_images[]', file));
    });
}
