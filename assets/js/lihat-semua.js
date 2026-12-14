document.addEventListener('DOMContentLoaded', function () {
    const btnToggle = document.getElementById('btnLihatSemuaJanji') || document.querySelector('[data-toggle-rows]');
    if (!btnToggle) return;

    const targetSelector = btnToggle.getAttribute('data-target-rows') || '.janji-extra-row';
    const subJudulId = btnToggle.getAttribute('data-subjudul-id') || 'subJanjiTerbaru';
    const subJudul = document.getElementById(subJudulId);
    const extraRows = document.querySelectorAll(targetSelector);

    if (extraRows.length === 0) {
        btnToggle.classList.add('d-none');
        return;
    }

    const limitAwal = parseInt(btnToggle.getAttribute('data-limit-awal') || '5', 10);
    const labelRingkas = btnToggle.getAttribute('data-label-ringkas') || 'Tampilkan Ringkas <i class="bi bi-chevron-up"></i>';
    const labelSemua = btnToggle.getAttribute('data-label-semua') || 'Lihat Semua <i class="bi bi-arrow-right"></i>';
    const teksSemua = btnToggle.getAttribute('data-teks-semua') || 'Menampilkan semua ({total}) data';
    const teksRingkas = btnToggle.getAttribute('data-teks-ringkas') || 'Menampilkan ' + limitAwal + ' dari {total} data';

    btnToggle.addEventListener('click', function (e) {
        e.preventDefault();

        const isExpanded = btnToggle.getAttribute('data-expanded') === '1';
        const nextExpanded = !isExpanded;
        const totalData = btnToggle.getAttribute('data-total') || (subJudul ? (subJudul.getAttribute('data-total') || '') : '');

        extraRows.forEach(function (row) {
            row.classList.toggle('d-none', !nextExpanded);
        });

        btnToggle.setAttribute('data-expanded', nextExpanded ? '1' : '0');

        if (nextExpanded) {
            btnToggle.innerHTML = labelRingkas;
            if (subJudul && totalData !== '') {
                subJudul.textContent = teksSemua.replace('{total}', totalData);
            }
        } else {
            btnToggle.innerHTML = labelSemua;
            if (subJudul && totalData !== '') {
                subJudul.textContent = teksRingkas.replace('{total}', totalData);
            }
        }
    });
});