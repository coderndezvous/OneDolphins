/* Camera and local image decoding. Ticket verification remains server-side. */
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('ticket_code');
    const reader = document.getElementById('qr-reader');
    const status = document.getElementById('scan-result');
    if (!input || !reader || !status) return;
    if (typeof Html5QrcodeScanner !== 'function') {
        status.textContent = 'QR scanner library could not load. Check internet access or enter the ticket code manually.';
        return;
    }
    let scanner;
    const reset = document.createElement('button');
    reset.type = 'button'; reset.className = 'admin-secondary-btn'; reset.textContent = 'Restart scanner';
    reader.after(reset);
    let accepted = false;
    const start = () => {
        accepted = false;
        status.textContent = window.isSecureContext ? 'Choose a camera or a QR image to scan.' : 'Camera requires localhost or HTTPS. Upload an image or enter a code manually.';
        try {
            scanner = new Html5QrcodeScanner('qr-reader', {fps: 10, qrbox: (w,h) => {const size=Math.floor(Math.min(w,h)*0.75);return {width:size,height:size};}, rememberLastUsedCamera: false}, false);
            scanner.render((text) => {
                const code = String(text).trim().toUpperCase();
                if (!/^[A-F0-9]{32}$/.test(code)) {status.textContent='This is not a valid OneDolphins ticket code.';return;}
                if (accepted) return;
                accepted = true; input.value = code;
                status.textContent='Ticket scanned. Click Find and Verify Ticket to review the student.';
                // File scans cannot always be paused. Clearing also releases the camera.
                Promise.resolve().then(() => scanner.clear()).catch(() => {});
                input.focus();
            }, () => {});
        } catch (err) {status.textContent='Could not initialize scanner. Try a QR image or manual entry.';}
    };
    reset.addEventListener('click', async () => {try {if(scanner) await scanner.clear();} catch (_) {} input.value=''; start();});
    start();
});
