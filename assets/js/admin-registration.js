(() => {
    'use strict';
    const form = document.getElementById('registration-form');
    if (!form) return;
    const $ = id => document.getElementById(id);
    const type = $('account_type');
    const email = $('email'), main = $('registration-action'), panel = $('verification-panel');
    const send = $('send-code'), verify = $('verify-code'), code = $('verification-code');
    const codePanel = $('code-panel'), back = $('close-verification'), status = $('email-status');
    const message = $('verification-message'), recipient = $('verification-recipient');
    const normalized = () => email.value.trim().toLowerCase();
    const externalAllowed = () => ['organization', 'administrators'].includes(type.value);
    const valid = () => ['faculty', 'staff', 'organization', 'administrators'].includes(type.value) &&
        email.validity.valid && normalized() !== '' && (externalAllowed() || normalized().endsWith('@pcu.edu.ph'));
    let verifiedEmail = form.dataset.verifiedEmail || '', sentEmail = '', busy = false, cooldownUntil = 0;
    let observedEmail = normalized();
    const isVerified = () => valid() && verifiedEmail === normalized();
    function showMessage(text, error = false) {
        message.textContent = text;
        message.classList.toggle('is-error', error);
    }
    function render() {
        const verified = isVerified();
        status.textContent = verified ? '✓ Email verified' : (externalAllowed() ? 'Verify your email before submitting your application.' : 'Faculty and Staff must use a PCU email address.');
        status.classList.toggle('is-verified', verified);
        main.textContent = verified ? 'Submit Application' : 'Verify Email';
        main.type = verified ? 'submit' : 'button';
        main.disabled = busy || !valid();
        main.hidden = !panel.hidden;
        const remaining = Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000));
        send.disabled = busy || !valid() || (sentEmail === normalized() && remaining > 0);
        send.textContent = sentEmail === normalized() ? (remaining ? `Resend Code (${remaining}s)` : 'Resend Code') : 'Send Verification Code';
        verify.disabled = busy;
        back.disabled = busy;
        code.disabled = busy || codePanel.hidden;
        email.readOnly = busy;
        type.disabled = busy;
    }
    function resetPanel() {
        panel.hidden = true;
        codePanel.hidden = true;
        code.value = '';
        sentEmail = '';
        cooldownUntil = 0;
        showMessage('');
    }
    function emailChanged() {
        if (normalized() !== observedEmail) {
            observedEmail = normalized();
            verifiedEmail = '';
            resetPanel();
        }
        render();
    }
    function openPanel() {
        if (busy || !valid() || isVerified()) return;
        recipient.textContent = normalized();
        panel.hidden = false;
        render();
        (codePanel.hidden ? send : code).focus();
    }
    async function request(action) {
        if (busy || !valid()) return;
        const target = normalized();
        const targetType = type.value;
        const data = new URLSearchParams({ action, email: target, account_type: targetType, csrf_token: form.elements.csrf_token.value });
        if (action === 'verify') data.set('code', code.value.trim());
        busy = true;
        showMessage(action === 'send' ? 'Sending verification code…' : 'Verifying email…');
        render();
        try {
            const response = await fetch('/OneDolphins/admin/verify_email.php', { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store' });
            const result = await response.json();
            if (normalized() !== target || type.value !== targetType) { resetPanel(); emailChanged(); return; }
            if (!response.ok || !result.ok) { showMessage(result.message || 'Verification failed. Try again.', true); return; }
            if (result.verified) {
                verifiedEmail = target;
                resetPanel();
            } else if (result.sent) {
                sentEmail = target;
                cooldownUntil = Date.now() + 60000;
                codePanel.hidden = false;
                code.value = '';
                showMessage(result.message);
            } else { showMessage('Unexpected response. Try again.', true); }
        } catch (error) {
            showMessage('Unable to complete verification. Please try again.', true);
        } finally {
            busy = false;
            render();
            if (isVerified()) main.focus();
            else if (!codePanel.hidden && action === 'send') code.focus();
        }
    }
    type.addEventListener('change', () => { resetPanel(); if (!valid()) verifiedEmail = ''; render(); });
    email.addEventListener('input', emailChanged);
    email.addEventListener('change', emailChanged);
    main.addEventListener('click', () => { if (!isVerified()) openPanel(); });
    back.addEventListener('click', () => { panel.hidden = true; render(); main.focus(); });
    send.addEventListener('click', () => request('send'));
    verify.addEventListener('click', () => {
        if (!/^[0-9]{6}$/.test(code.value.trim())) { showMessage('Enter the six-digit verification code.', true); code.focus(); return; }
        request('verify');
    });
    code.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); verify.click(); }
    });
    form.addEventListener('submit', event => {
        if (busy || !isVerified()) { event.preventDefault(); if (!busy) openPanel(); }
    });
    // Restores the countdown without creating another request.
    setInterval(render, 1000);
    render();
})();

(() => {
    'use strict';
    const type = document.getElementById('account_type');
    if (!type) return;
    const labels = {faculty: 'Faculty PCU Email', staff: 'Staff PCU Email', organization: 'Organization Email', administrators: 'Administrator Email'};
    function update() {
        document.querySelectorAll('[data-account-types]').forEach(group => {
            const enabled = group.dataset.accountTypes.split(' ').includes(type.value);
            group.hidden = !enabled;
            group.querySelectorAll('input,select').forEach(input => { input.disabled = !enabled; input.required = enabled; });
        });
        document.getElementById('admin-email-label').textContent = labels[type.value] || 'Email Address';
        document.getElementById('email').placeholder = ['faculty','staff'].includes(type.value) ? 'name@pcu.edu.ph' : 'name@example.com';
        document.getElementById('personnel-label').textContent = type.value === 'staff' ? 'Staff ID Number' : 'Faculty ID Number';
    }
    type.addEventListener('change', update);
    update();
})();
