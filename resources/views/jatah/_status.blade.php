@if ($status === 'pending')
    <span class="badge bg-warning text-dark">Menunggu</span>
@elseif ($status === 'disetujui')
    <span class="badge bg-success">Disetujui</span>
@else
    <span class="badge bg-secondary">Ditolak</span>
@endif
