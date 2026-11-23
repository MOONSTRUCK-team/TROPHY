const focusErrors = () => document.querySelector('.form-errors')?.focus();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', focusErrors, { once: true });
} else {
    focusErrors();
}

document.addEventListener('livewire:navigated', focusErrors);

// Also cover fields rendered by Filament and fields introduced by Livewire.
const enhanceRequiredFields = () => {
    document.querySelectorAll('input[required], textarea[required], select[required]').forEach(field => {
        if (field.type === 'hidden' || field.disabled) return;
        const label = field.labels?.[0];
        if (label && !label.querySelector('.required-mark')) {
            const mark = document.createElement('span');
            mark.className = 'required-mark';
            mark.textContent = ' *';
            mark.setAttribute('aria-hidden', 'true');
            label.append(mark);
        }
        const form = field.closest('form');
        if (form && !form.querySelector('.required-note')) {
            const note = document.createElement('p');
            note.className = 'required-note';
            note.textContent = '* Required field';
            form.prepend(note);
        }
    });
};
let requiredUpdatePending = false;
const scheduleRequiredUpdate = () => {
    if (requiredUpdatePending) return;
    requiredUpdatePending = true;
    requestAnimationFrame(() => {
        requiredUpdatePending = false;
        enhanceRequiredFields();
    });
};
enhanceRequiredFields();
new MutationObserver(scheduleRequiredUpdate).observe(document.body, { childList: true, subtree: true });

// Keep keyboard focus on the controls of the active native modal, including
// browsers that briefly move focus to the document at the end of a Tab cycle.
document.addEventListener('keydown', event => {
    if (event.key !== 'Tab') return;
    const dialog = document.querySelector('dialog.request-dialog[open]');
    if (!dialog) return;
    const controls = [...dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')]
        .filter(element => !element.disabled && element.tabIndex >= 0 && element.getClientRects().length);
    const first = controls[0];
    const last = controls.at(-1);
    if (!first) {
        event.preventDefault();
        dialog.focus();
    } else if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
    }
});
