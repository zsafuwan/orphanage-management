(() => {
    'use strict';
    document.querySelectorAll('.password-field').forEach(container => {
        const field = container.querySelector('input');
        const toggle = container.querySelector('.password-toggle');
        if (!field || !toggle) return;
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const visible = field.type === 'password';
            field.type = visible ? 'text' : 'password';
            toggle.textContent = visible ? 'Hide' : 'Show';
            toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            toggle.setAttribute('aria-pressed', String(visible));
        });
    });
})();
