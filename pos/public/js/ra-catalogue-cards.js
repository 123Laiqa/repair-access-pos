// Enhance the native filters only after their own scripts have populated them.
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('catalogueCards');
    if (!root || !window.HTMLDialogElement?.prototype.showModal) return;

    const find = selector => root.querySelector(selector);
    const dialog = find('dialog'), search = find('input'), list = find('.cc-list');
    const more = find('.cc-more'), path = find('.cc-path');
    const context = root.dataset.context;
    const library = context === 'library';
    const fields = {
        library: document.getElementById('catalogBrandName')
            ? ['catalogBrandName', 'catalogType', 'seriesFilter', 'catalogModel']
            : ['catalogType', 'catalogBrand', 'seriesFilter', 'catalogModel'],
        prices: ['ppType', 'ppBrand', 'ppModel'],
        manage: ['pmType', 'pmBrand'],
        parts: ['.pg-bar select[name=brand]', '.pg-bar select[name=device]']
    };
    const selects = fields[context].map(key => context === 'parts'
        ? document.querySelector(key) : document.getElementById(key)).filter(Boolean);
    if (!selects.some(el => el.options.length)) return;

    const button = text => {
        const el = document.createElement('button');
        el.type = 'button';
        el.textContent = text;
        return el;
    };
    let active, limit;
    const redraw = () => {
        const term = search.value.trim().toLowerCase();
        const options = Array.from(active.options).filter(o =>
            !o.hidden && !o.disabled && o.text.toLowerCase().includes(term));
        find('[role=status]').textContent = options.length
            ? options.length + (options.length === 1 ? ' choice' : ' choices')
            : 'No matches. Try a different search.';
        list.replaceChildren(...options.slice(0, limit).map(option => {
            const card = button((option.selected ? '✓ ' : '') + option.text);
            card.setAttribute('aria-pressed', String(option.selected));
            card.onclick = () => {
                dialog.close();
                active.selectedIndex = option.index;
                active.dispatchEvent(new Event('change', {bubbles: true}));
                refresh();
            };
            return card;
        }));
        more.hidden = options.length <= limit;
    };
    search.oninput = () => { limit = 36; redraw(); };
    search.onkeydown = event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        if (list.children.length === 1) list.firstChild.click();
    };
    more.onclick = () => {
        const firstNew = limit;
        limit += 36;
        redraw();
        list.children[firstNew]?.focus();
    };
    find('.cc-close').onclick = () => dialog.close();

    const items = selects.map(select => {
        const label = select.closest('label');
        const title = select.getAttribute('aria-label') || label.firstChild.textContent.trim();
        const trigger = button('');
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.onclick = () => {
            active = select;
            find('#ccTitle').textContent = 'Choose ' + title.toLowerCase();
            search.value = '';
            limit = 36;
            redraw();
            dialog.showModal();
            search.focus();
        };
        path.append(trigger);
        return {select, label, title, trigger};
    });

    function refresh() {
        for (const {select, label, title, trigger} of items) {
            trigger.hidden = !!label?.hidden;
            const caption = document.createElement('small');
            caption.textContent = title;
            trigger.replaceChildren(caption, select.selectedOptions[0]?.text || 'No choices');
            trigger.disabled = !select.options.length || select.disabled;
        }
    }

    if (library) {
        // The library normally lists the whole brand. Narrow its existing rows by ID.
        const model = document.getElementById('catalogModel');
        function filterRows() {
            for (const row of document.querySelectorAll('[data-panel=models] tr[data-brand]')) {
                const id = row.querySelector('input[name=id]')?.value;
                row.classList.toggle('cc-filtered', !!model.value && id !== model.value);
            }
        }
        function resetModel(preferred = '') {
            model.prepend(new Option('All models', ''));
            model.value = Array.from(model.options).some(o => o.value === preferred) ? preferred : '';
            filterRows();
        }
        resetModel(new URLSearchParams(location.search).get('model'));
        for (const select of selects) {
            select.addEventListener('change', () => {
                if (select === model) filterRows();
                else resetModel();
                document.querySelector('[data-section=models]').click();
            });
        }
    }
    refresh();
    for (const {select, label} of items) (label || select).classList.add('cc-replaced');
    if (library) document.querySelector('.catalog-path').classList.add('cc-replaced');
    root.hidden = false;
});
