document.addEventListener('DOMContentLoaded', function () {
    // --- BAGIAN 1: ALERGI OBAT (PEMERIKSAAN AWAL: CREATE & EDIT) ---
    const btnToggleAlergi = document.getElementById('btnToggleAlergi');
    const wadahAlergi = document.getElementById('wadahAlergiObat');
    const daftarAlergi = document.getElementById('daftarBarisAlergi');

    function buatBarisAlergi() {
        const div = document.createElement('div');
        div.className = 'detail-item alergi-row-item';
        div.innerHTML = `
            <div class="row g-2 align-items-center">
                <div class="col-md-4">
                    <label class="form-label">Nama Obat</label>
                    <input
                        type="text"
                        name="alergi_nama[]"
                        class="form-control"
                        placeholder="Contoh: Paracetamol"
                    >
                </div>
                <div class="col-md-4">
                    <label class="form-label">Reaksi</label>
                    <input
                        type="text"
                        name="alergi_reaksi[]"
                        class="form-control"
                        placeholder="Contoh: Gatal, bengkak"
                    >
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tingkat</label>
                    <input
                        type="text"
                        name="alergi_tingkat[]"
                        class="form-control"
                        placeholder="Ringan / Sedang / Berat"
                    >
                </div>
                <div class="col-md-1 text-end">
                    <button type="button" class="action-btn delete-btn border-0 btn-hapus-alergi mt-md-4" title="Hapus alergi">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
                <div class="col-12">
                    <label class="form-label">Catatan Alergi</label>
                    <input
                        type="text"
                        name="alergi_catatan[]"
                        class="form-control"
                        placeholder="Catatan tambahan alergi obat (opsional)"
                    >
                </div>
            </div>
        `;
        return div;
    }

    if (btnToggleAlergi && wadahAlergi && daftarAlergi) {
        btnToggleAlergi.addEventListener('click', function () {
            wadahAlergi.classList.remove('d-none');
            daftarAlergi.appendChild(buatBarisAlergi());
            btnToggleAlergi.innerHTML = '<i class="bi bi-plus-circle"></i> Tambah Alergi Obat';
        });

        daftarAlergi.addEventListener('click', function (e) {
            const btnHapus = e.target.closest('.btn-hapus-alergi');
            if (!btnHapus) return;

            const row = btnHapus.closest('.alergi-row-item');
            if (row) {
                row.remove();
            }

            if (daftarAlergi.querySelectorAll('.alergi-row-item').length === 0) {
                wadahAlergi.classList.add('d-none');
                btnToggleAlergi.innerHTML = '<i class="bi bi-plus-circle"></i> Ada Alergi Obat?';
            }
        });
    }

    // --- BAGIAN 2: RESEP OBAT (PEMERIKSAAN DOKTER) ---
    const containerObat = document.getElementById('daftarItemObat');
    const btnTambahObat = document.getElementById('btnTambahObat');

    function buatBarisObat() {
        const div = document.createElement('div');
        div.className = 'detail-item resep-row-item';
        div.innerHTML = `
            <div class="row g-2 align-items-center">
                <div class="col-md-6">
                    <input
                        type="text"
                        name="nama_obat[]"
                        list="daftarObatDatalist"
                        class="form-control"
                        placeholder="Ketik nama obat (opsional)..."
                    >
                </div>
                <div class="col-md-5">
                    <input
                        type="text"
                        name="aturan_pakai[]"
                        class="form-control"
                        placeholder="Aturan pakai (misal: 3x1 sesudah makan)"
                    >
                </div>
                <div class="col-md-1 text-end">
                    <button type="button" class="action-btn delete-btn border-0 btn-hapus-obat" title="Hapus baris obat">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
            </div>
        `;
        return div;
    }

    if (btnTambahObat && containerObat) {
        btnTambahObat.addEventListener('click', function () {
            containerObat.appendChild(buatBarisObat());
        });

        containerObat.addEventListener('click', function (e) {
            const btnHapus = e.target.closest('.btn-hapus-obat');
            if (!btnHapus) return;

            const rows = containerObat.querySelectorAll('.resep-row-item');
            const row = btnHapus.closest('.resep-row-item');
            if (!row) return;

            if (rows.length > 1) {
                row.remove();
            } else {
                row.querySelectorAll('input').forEach(inp => inp.value = '');
            }
        });
    }
});