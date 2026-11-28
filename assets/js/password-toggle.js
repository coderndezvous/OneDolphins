// Each button controls only its associated password field.
(() => {
    'use strict';
    document.querySelectorAll('.password-field > .password-toggle').forEach(button => {
        const field = button.parentElement;
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input || input.parentElement !== field || input.type !== 'password') return;
        const label = button.getAttribute('aria-label');
        button.addEventListener('click', () => {
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(reveal));
        });
        // Keep the accessible toggle name stable; aria-pressed announces its state.
        button.setAttribute('aria-label', label);
        field.classList.add('has-password-toggle');
        button.hidden = false;
    });
})();
