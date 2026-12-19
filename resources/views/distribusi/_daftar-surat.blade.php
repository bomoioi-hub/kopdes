<div class="table-responsive mb-4">
    <table class="table table-sm table-hover bg-white align-middle">
        <thead class="table-light">
            <tr><th>Dikirim</th><th>Dari</th><th>Ke unit</th><th class="text-end">Jenis barang</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
            @forelse ($surat as $s)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($s->shipped_at)->format('d/m/Y H:i') }}</td>
                    <td>{{ $s->dari }}</td>
                    <td>{{ $s->unit }}</td>
                    <td class="text-end">{{ $s->jenis_barang }}</td>
                    <td>
                        @if ($s->status === 'diterima')
                            <span class="badge bg-success">Diterima</span>
                        @else
                            <span class="badge bg-warning text-dark">Dalam pengiriman</span>
                        @endif
                    </td>
                    <td class="text-end"><a href="{{ route('distribusi.tampil', [$organisasi->id, $s->id]) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-muted">Belum ada surat jalan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
