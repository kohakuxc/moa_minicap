@push('modals')
<div class="modal-backdrop" id="gcash_receipt_modal" hidden>
    <section class="modal gcash-receipt-modal" role="dialog" aria-modal="true" aria-labelledby="gcash_modal_title">
        <button class="modal-close" type="button" onclick="closeGcashReceiptModal()" aria-label="Close receipt preview">&times;</button>
        <div class="gcash-receipt-kicker"><i class="bx bx-receipt"></i> Payment Proof</div>
        <h2 id="gcash_modal_title">GCash Payment Screenshot</h2>
        <p id="gcash_modal_subtitle" class="gcash-receipt-sub"></p>
        <div class="gcash-receipt-frame">
            <img id="gcash_modal_img" src="" alt="GCash Receipt Screenshot">
        </div>
        <div class="gcash-receipt-actions">
            <a id="gcash_modal_open_tab" href="#" target="_blank" rel="noopener noreferrer" class="button button-quiet">Open Full Image</a>
            <button type="button" class="button button-teal" onclick="closeGcashReceiptModal()">Close</button>
        </div>
    </section>
</div>
@endpush

@push('scripts')
<script>
function openGcashReceiptModal(url, invoiceNumber, refNumber) {
    const modal = document.getElementById('gcash_receipt_modal');
    const img = document.getElementById('gcash_modal_img');
    const sub = document.getElementById('gcash_modal_subtitle');
    const openTab = document.getElementById('gcash_modal_open_tab');
    if (!modal || !img) return;
    img.src = url;
    if (openTab) openTab.href = url;
    if (sub) {
        sub.textContent = `Invoice: ${invoiceNumber}` + (refNumber ? ` · GCash Ref: ${refNumber}` : '');
    }
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
}

function closeGcashReceiptModal() {
    const modal = document.getElementById('gcash_receipt_modal');
    if (!modal || modal.hidden) return;
    modal.hidden = true;
    document.body.style.overflow = '';
}

(() => {
    const modal = document.getElementById('gcash_receipt_modal');
    if (!modal) return;
    modal.addEventListener('click', (event) => {
        if (event.target === modal) closeGcashReceiptModal();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) closeGcashReceiptModal();
    });
})();
</script>
@endpush
