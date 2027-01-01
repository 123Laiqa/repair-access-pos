@if(config('ra_desktop_devices.enabled') && config('ra_desktop_devices.document_routing'))
<div id="document-printer" class="print-hide no-print" hidden>
    @if($receiptPage)
    <button type="button" class="btn soft" data-format="80">Till printer · 80 mm</button>
    @endif
    <button type="button" class="btn soft" data-format="a4">Till printer · A4</button>
    <span role="status">Review this document before printing. Use the regular print buttons for system preview or PDF.</span>
</div>
<script>
(() => {
    const panel = document.getElementById('document-printer');
    if (typeof window.raTill?.printDocument !== 'function') return;
    panel.hidden = false;
    const buttons = panel.querySelectorAll('button');
    const status = panel.querySelector('[role=status]');
    const messages = {
        cleared: 'Printer assignment cleared.',
        saved: 'Printer saved for this till. Select the format again to print.',
        sent: 'Print request accepted. Check the paper before printing again.',
        cancelled: 'Cancelled.',
        unavailable: 'The printer or paper size could not be verified. Use the regular print button or ask the owner.',
        busy: 'A print request is already open.'
    };
    for (const button of buttons) button.onclick = async () => {
        buttons.forEach(b => b.disabled = true);
        status.textContent = 'Checking printer…';
        let result;
        try {
            const format = button.dataset.format;
            if (panel.querySelector('[data-format="80"]')) raPrepareReceipt(format);
            result = await window.raTill.printDocument(format);
        } catch {}
        status.textContent = messages[result] || 'Check the queue before retrying or using the regular print button.';
        buttons.forEach(b => b.disabled = false);
    };
})();
</script>
@endif
