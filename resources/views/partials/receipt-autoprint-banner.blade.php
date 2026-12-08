@if(session('success'))
    <div class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
        <span><i class="bx bx-check-circle"></i> {{ session('success') }}</span>
        @if(session('receipt_url'))
            <a href="{{ session('receipt_url') }}" target="_blank" rel="noopener" class="button button-dark" style="font-size: 12px; padding: 6px 12px; white-space: nowrap;">
                <i class="bx bx-printer"></i> Print Receipt{{ session('receipt_invoice_number') ? ' (#' . session('receipt_invoice_number') . ')' : '' }}
            </a>
        @endif
    </div>
    @if(session('receipt_url'))
        <script>
            window.addEventListener('DOMContentLoaded', () => {
                window.open(@json(session('receipt_url')), '_blank', 'noopener');
            });
        </script>
    @endif
@endif
