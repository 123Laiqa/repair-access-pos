<p class="notice" data-column-hint role="status" hidden></p>
<script>
(() => {
    const form = document.currentScript.closest('form');
    const fields = [...form.querySelectorAll('select[data-file-column]')];
    const hint = form.querySelector('[data-column-hint]');
    function checkMapping() {
        const used = new Set();
        let message = '';
        for (const field of fields) {
            const duplicate = field.value !== '' && used.has(field.value);
            const problem = duplicate ? 'Choose a different column for this field.' : '';
            field.setCustomValidity(problem);
            if (problem) message = problem;
            if (field.value !== '') used.add(field.value);
        }
        if (!message && used.size === 1 && fields.every(field => !field.required || field.value !== '')) {
            const empty = fields.find(field => !field.value);
            if (empty) {
                message = 'Map at least one other field to compare with the reference.';
                empty.setCustomValidity(message);
            }
        }
        hint.textContent = message;
        hint.hidden = !message;
    }
    form.addEventListener('change', checkMapping);
    checkMapping();
})();
</script>
