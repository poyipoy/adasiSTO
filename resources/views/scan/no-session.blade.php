<x-layouts.app :title="'Scanner'">
<div style="max-width: 520px; margin: 48px auto; text-align: center;">
    <div class="card" role="status" style="border: 1px solid var(--status-warn-border, #e2be73); background: var(--status-warn-bg, #fbe9bf);">
        <div class="card-title" style="color: var(--status-warn-fg, #683500);">Scanner Belum Siap</div>
        <p style="color: var(--text-secondary); margin-bottom: 14px;">
            {{ $message ?? 'Silakan setup STO terlebih dahulu sebelum memulai scan.' }}
        </p>
        <a href="{{ route('scan.setup') }}" class="btn btn-primary">Setup STO</a>
    </div>
</div>
</x-layouts.app>
