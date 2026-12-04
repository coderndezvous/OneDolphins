(() => {
    const account = document.querySelector('[data-od-account]');
    if (!account) return;
    const trigger = account.querySelector('summary');
    const avatar = account.querySelector('[data-od-avatar]');
    if (avatar) {
        const fallback = () => { avatar.hidden = true; };
        avatar.addEventListener('error', fallback);
        if (avatar.complete && avatar.naturalWidth === 0) fallback();
    }
    document.addEventListener('click', (event) => {
        if (account.open && !account.contains(event.target)) account.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && account.open) {
            account.open = false;
            trigger.focus();
        }
    });
    account.addEventListener('focusout', (event) => {
        if (account.open && event.relatedTarget && !account.contains(event.relatedTarget)) account.open = false;
    });
    window.addEventListener('pageshow', () => { account.open = false; });
})();
