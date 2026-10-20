const focusErrors = () => document.querySelector('.form-errors')?.focus();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', focusErrors, { once: true });
} else {
    focusErrors();
}

document.addEventListener('livewire:navigated', focusErrors);
