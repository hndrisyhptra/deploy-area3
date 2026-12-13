<script>
    function setSdiSavedUim(form, url) {
        const link = form.querySelector('[data-saved-uim]');
        const input = form.querySelector('[data-capture="uim"]');
        const saved = Boolean(url);

        link.hidden = !saved;
        link.setAttribute('href', url || '');
        form.querySelector('[data-capture-panel="uim"]').hidden = saved;
        input.disabled = saved;
        input.required = !saved;
    }

    function syncSdiGoliveForm(form) {
        const hasCaptures = [...form.querySelectorAll('[data-capture]')].every(input => input.disabled || input.files.length > 0);
        const confirmed = form.querySelector('[data-golive-confirmation]').checked;
        const enabled = form.dataset.ready !== 'false' && hasCaptures && confirmed;
        const button = form.querySelector('[type=submit]');

        button.disabled = !enabled;
    }

    document.querySelectorAll('[data-sdi-golive-form]').forEach(form => {
        form.addEventListener('change', () => syncSdiGoliveForm(form));
        syncSdiGoliveForm(form);
    });
</script>
