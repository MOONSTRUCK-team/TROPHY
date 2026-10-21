const focusErrors = () => document.querySelector('.form-errors')?.focus();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', focusErrors, { once: true });
} else {
    focusErrors();
}

document.addEventListener('livewire:navigated', focusErrors);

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
