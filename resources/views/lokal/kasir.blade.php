@extends('layouts.app')

@section('judul', 'Kasir Unit')

@section('konten')
    <h1 class="kp-judul">Kasir Unit</h1>
    <p class="kp-lead">Penjualan di halaman ini dicatat di komputer unit dan tetap bisa dilakukan saat offline. Jumlah yang bisa dijual dibatasi sisa jatah unit.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $pesan)
                <div>{{ $pesan }}</div>
            @endforeach
        </div>
    @endif

    <div class="kp-status-unit">
        <span>
            <span class="kp-titik {{ $tertunda > 0 ? 'tertunda' : '' }}" aria-hidden="true"></span>
            Penjualan yang belum terkirim ke pusat: <strong class="kp-mono">{{ $tertunda }}</strong>
        </span>
        @if ($galat)
            <span class="text-danger">Penjualan terakhir yang ditahan: {{ $galat }}</span>
        @endif
        <span class="d-flex gap-2 ms-lg-auto">
            <form method="POST" action="{{ route('lokal.kasir.segarkan') }}">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">Perbarui data dari pusat</button>
            </form>
            <form method="POST" action="{{ route('lokal.kasir.sinkron') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm" {{ $tertunda === 0 ? 'disabled' : '' }}>Kirim penjualan tertunda</button>
            </form>
        </span>
        <small class="w-100 text-muted">Kedua tombol hanya bisa berhasil saat terhubung ke database regional.</small>
    </div>

    @if ($produk->isEmpty())
        <div class="alert alert-warning">Belum ada produk di komputer ini. Lakukan pembaruan data dari pusat saat terhubung.</div>
    @else
        <form method="POST" action="{{ route('lokal.kasir.jual') }}" class="kp-kasir" id="form-kasir">
            @csrf
            <input type="hidden" name="kunci" value="{{ $kunci }}">

            <div class="card kp-kasir-produk">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th class="text-end">Harga (Rp)</th>
                                <th class="text-end">Sisa jatah</th>
                                <th class="text-end" style="width: 148px;">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($produk as $p)
                                <tr data-harga="{{ $p['unit_price'] }}" data-nama="{{ $p['name'] }}">
                                    <td>{{ $p['name'] }}</td>
                                    <td class="text-end">{{ number_format($p['unit_price'], 2, ',', '.') }}</td>
                                    <td class="text-end {{ $p['sisa'] <= 0 ? 'text-danger' : '' }}">{{ number_format($p['sisa'], 3, ',', '.') }}</td>
                                    <td class="text-end">
                                        <input type="number" step="any" min="0" max="{{ max($p['sisa'], 0) }}" inputmode="decimal"
                                               name="jumlah[{{ $p['id'] }}]" value="{{ old('jumlah.'.$p['id']) }}"
                                               aria-label="Jumlah {{ $p['name'] }}"
                                               class="form-control form-control-sm" {{ $p['sisa'] <= 0 ? 'disabled' : '' }}>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <aside class="kp-nota" aria-label="Nota penjualan">
                <div class="kp-nota-kepala">
                    <strong>{{ \Illuminate\Support\Arr::last($jejakPengguna['jejak'] ?? []) ?? 'KOPDES POS' }}</strong>
                    <span>{{ now()->format('d/m/Y H:i') }} WIB</span>
                </div>

                <div id="nota-butir" aria-live="polite">
                    <div class="kp-nota-kosong">Isi jumlah barang di tabel untuk mulai</div>
                </div>

                <div class="kp-nota-garis"></div>
                <div class="kp-nota-baris"><span class="kp-nama">Subtotal</span><span class="kp-titik-titik"></span><span class="kp-nilai" id="nota-subtotal">0,00</span></div>

                @if ($bisaDiskon)
                    <div class="kp-nota-baris"><span class="kp-nama">Diskon</span><span class="kp-titik-titik"></span><span class="kp-nilai" id="nota-diskon">0,00</span></div>
                @endif

                <div class="kp-nota-garis"></div>
                <div class="kp-nota-baris kp-nota-total"><span class="kp-nama">Total (Rp)</span><span class="kp-titik-titik"></span><span class="kp-nilai" id="nota-total">0,00</span></div>
                <div class="kp-nota-baris" id="nota-kembali-baris" hidden><span class="kp-nama">Kembalian</span><span class="kp-titik-titik"></span><span class="kp-nilai" id="nota-kembali">0,00</span></div>

                <div class="kp-nota-garis"></div>

                <div class="row g-2">
                    @if ($bisaDiskon)
                        <div class="col-5">
                            <label for="diskon" class="form-label">Diskon (Rp)</label>
                            <input type="number" step="any" min="0" id="diskon" name="diskon" value="{{ old('diskon', 0) }}" class="form-control">
                        </div>
                        <div class="col-7">
                            <label for="alasan_diskon" class="form-label">Alasan diskon</label>
                            <input type="text" id="alasan_diskon" name="alasan_diskon" value="{{ old('alasan_diskon') }}" maxlength="255" class="form-control" placeholder="Wajib jika ada diskon">
                        </div>
                    @endif
                    <div class="col-5">
                        <label for="metode" class="form-label">Pembayaran</label>
                        <select id="metode" name="metode" class="form-select">
                            <option value="tunai" @selected(old('metode', 'tunai') === 'tunai')>Tunai</option>
                            <option value="transfer" @selected(old('metode') === 'transfer')>Transfer</option>
                            <option value="qris" @selected(old('metode') === 'qris')>QRIS</option>
                        </select>
                    </div>
                    <div class="col-7">
                        <label for="tunai" class="form-label">Uang tunai (Rp)</label>
                        <input type="number" step="any" min="0" id="tunai" name="tunai" value="{{ old('tunai') }}" class="form-control" placeholder="Hanya untuk tunai">
                    </div>
                    <div class="col-12">
                        <label for="penyedia" class="form-label">Bank / penyedia</label>
                        <input type="text" id="penyedia" name="penyedia" value="{{ old('penyedia') }}" maxlength="100" class="form-control" placeholder="Wajib untuk transfer/QRIS">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Catat penjualan</button>
            </aside>
        </form>

        <script>
            // Nota hanya pratinjau di layar. Jumlah, harga, dan total yang sah tetap dihitung server saat penjualan dicatat.
            (function () {
                const form = document.getElementById('form-kasir');
                const wadah = document.getElementById('nota-butir');
                const rupiah = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const angka = (nilai) => { const n = parseFloat(nilai); return Number.isFinite(n) && n > 0 ? n : 0; };
                const tulis = (id, nilai) => { const el = document.getElementById(id); if (el) el.textContent = rupiah.format(nilai); };

                function hitung() {
                    let subtotal = 0;
                    wadah.replaceChildren();

                    form.querySelectorAll('tr[data-harga]').forEach((baris) => {
                        const isian = baris.querySelector('input[type=number]');
                        const qty = isian ? angka(isian.value) : 0;
                        baris.classList.toggle('dipilih', qty > 0);
                        if (qty === 0) return;

                        const harga = parseFloat(baris.dataset.harga);
                        const jumlah = qty * harga;
                        subtotal += jumlah;

                        const atas = document.createElement('div');
                        atas.className = 'kp-nota-baris';
                        atas.innerHTML = '<span class="kp-nama"></span><span class="kp-titik-titik"></span><span class="kp-nilai"></span>';
                        atas.children[0].textContent = baris.dataset.nama;
                        atas.children[2].textContent = rupiah.format(jumlah);

                        const rinci = document.createElement('p');
                        rinci.className = 'kp-nota-rinci';
                        rinci.textContent = qty.toLocaleString('id-ID') + ' × ' + rupiah.format(harga);

                        wadah.append(atas, rinci);
                    });

                    if (subtotal === 0) {
                        const kosong = document.createElement('div');
                        kosong.className = 'kp-nota-kosong';
                        kosong.textContent = 'Isi jumlah barang di tabel untuk mulai';
                        wadah.append(kosong);
                    }

                    const diskon = Math.min(angka(form.querySelector('#diskon')?.value), subtotal);
                    const total = subtotal - diskon;
                    const tunai = angka(form.querySelector('#tunai')?.value);
                    const metode = form.querySelector('#metode').value;

                    tulis('nota-subtotal', subtotal);
                    tulis('nota-diskon', diskon);
                    tulis('nota-total', total);

                    const barisKembali = document.getElementById('nota-kembali-baris');
                    barisKembali.hidden = !(metode === 'tunai' && tunai > 0 && total > 0);
                    tulis('nota-kembali', Math.max(tunai - total, 0));
                }

                form.addEventListener('input', hitung);
                form.addEventListener('change', hitung);
                hitung();
            })();
        </script>
    @endif
@endsection
