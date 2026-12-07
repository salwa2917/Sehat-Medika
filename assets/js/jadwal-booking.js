document.addEventListener('DOMContentLoaded', function () {
    const selectDokter = document.getElementById('selectDokter');
    const selectJadwal = document.getElementById('selectJadwal');
    if (!selectDokter || !selectJadwal) return;

    const inputTanggal = document.getElementById('inputTanggal');
    const inputJam = document.getElementById('inputJam');
    const selectStatus = document.getElementById('selectStatus');
    const btnSubmit = document.getElementById('btnSimpanBooking');

    const infoJadwal = document.getElementById('infoJadwalDipilih');
    const infoHariTanggal = document.getElementById('infoHariTanggal');
    const infoRentangJam = document.getElementById('infoRentangJam');
    const infoSisaKuota = document.getElementById('infoSisaKuota');

    const namaHariMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    const placeholderOption = selectJadwal.querySelector('option[value=""]') || selectJadwal.options[0];
    const allJadwalOptions = Array.from(selectJadwal.querySelectorAll('option')).filter(function (opt) {
        return opt !== placeholderOption;
    });

    const initialJadwalId = selectJadwal.value;
    let isInitialLoad = true;

    let terpakaiMap = {};
    const rawTerpakai = selectJadwal.getAttribute('data-terpakai');
    if (rawTerpakai) {
        try {
            terpakaiMap = JSON.parse(rawTerpakai) || {};
        } catch (e) {
            terpakaiMap = {};
        }
    }

    function updateDetailJadwal() {
        const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
        const jadwalId = optAktif ? (optAktif.value || '') : '';
        const hariJadwal = optAktif ? (optAktif.getAttribute('data-hari') || '') : '';
        const jamMulai = optAktif ? (optAktif.getAttribute('data-jam-mulai') || '') : '';
        const jamSelesai = optAktif ? (optAktif.getAttribute('data-jam-selesai') || '') : '';
        const kuotaMaks = optAktif ? Number(optAktif.getAttribute('data-kuota') || 0) : 0;
        const tglVal = inputTanggal ? inputTanggal.value : '';
        const statusVal = selectStatus ? selectStatus.value : '';

        if (inputJam) {
            if (jamMulai && jamSelesai) {
                inputJam.min = jamMulai;
                inputJam.max = jamSelesai;
                if (!inputJam.value) {
                    inputJam.value = jamMulai;
                }
            } else {
                inputJam.removeAttribute('min');
                inputJam.removeAttribute('max');
            }
        }

        if (infoRentangJam) {
            infoRentangJam.textContent = (jamMulai && jamSelesai)
                ? `Jam praktik jadwal: ${jamMulai} - ${jamSelesai} WIB.`
                : '';
        }

        let hariDipilih = '';
        if (infoHariTanggal) {
            if (tglVal) {
                const parts = tglVal.split('-');
                if (parts.length === 3) {
                    const dateObj = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                    hariDipilih = namaHariMap[dateObj.getDay()] || '';
                }

                if (hariJadwal && hariDipilih && hariJadwal !== hariDipilih) {
                    infoHariTanggal.className = 'form-text text-danger';
                    infoHariTanggal.textContent = `Tanggal ini hari ${hariDipilih}, sedangkan jadwal praktik hari ${hariJadwal}.`;
                } else if (hariDipilih) {
                    infoHariTanggal.className = 'form-text text-muted';
                    infoHariTanggal.textContent = `Hari pada tanggal terpilih: ${hariDipilih}.`;
                } else {
                    infoHariTanggal.textContent = '';
                }
            } else {
                infoHariTanggal.className = 'form-text text-muted';
                infoHariTanggal.textContent = '';
            }
        }

        if (infoSisaKuota) {
            if (!jadwalId || !tglVal || kuotaMaks <= 0) {
                infoSisaKuota.className = 'form-text text-muted';
                infoSisaKuota.textContent = '';
                if (btnSubmit) btnSubmit.disabled = false;
                return;
            }

            const terpakai = Number((terpakaiMap[jadwalId] && terpakaiMap[jadwalId][tglVal]) || 0);

            if (selectStatus) {
                const mengambilSlot = !['ditolak', 'dibatalkan'].includes(statusVal);
                const sisaJikaDipakai = Math.max(0, kuotaMaks - terpakai - (mengambilSlot ? 1 : 0));

                if (mengambilSlot && terpakai >= kuotaMaks) {
                    infoSisaKuota.className = 'form-text text-danger fw-semibold';
                    infoSisaKuota.textContent = `Kuota penuh pada ${tglVal} untuk data lain (${terpakai} / ${kuotaMaks} terpakai).`;
                    if (btnSubmit) btnSubmit.disabled = true;
                } else {
                    infoSisaKuota.className = 'form-text text-success fw-semibold';
                    infoSisaKuota.textContent = `Sisa kuota pada ${tglVal} (setelah data ini): ${sisaJikaDipakai} dari ${kuotaMaks} pasien.`;
                    if (btnSubmit) btnSubmit.disabled = false;
                }
            } else {
                const sisa = Math.max(0, kuotaMaks - terpakai);
                if (sisa <= 0) {
                    infoSisaKuota.className = 'form-text text-danger fw-semibold';
                    infoSisaKuota.textContent = `Kuota penuh pada ${tglVal} (Terpakai ${terpakai} / ${kuotaMaks} pasien).`;
                    if (btnSubmit) btnSubmit.disabled = true;
                } else {
                    infoSisaKuota.className = 'form-text text-success fw-semibold';
                    infoSisaKuota.textContent = `Sisa kuota pada ${tglVal}: ${sisa} dari ${kuotaMaks} pasien (Terpakai ${terpakai}).`;
                    if (btnSubmit) btnSubmit.disabled = false;
                }
            }
        }
    }

    function syncJadwalDenganDokter(resetJikaTidakCocok) {
        const dokterDipilih = selectDokter.value;
        const kandidatJadwal = resetJikaTidakCocok ? '' : (selectJadwal.value || initialJadwalId);
        let matchCount = 0;
        let jadwalTerpilihCocok = false;

        selectJadwal.innerHTML = '';
        if (placeholderOption) {
            selectJadwal.appendChild(placeholderOption);
        }

        allJadwalOptions.forEach(function (opt) {
            const optDokter = opt.getAttribute('data-dokter-id') || '';
            const isTidakTersedia = opt.hasAttribute('data-tidak-tersedia');
            const cocok = (dokterDipilih === '' || optDokter === dokterDipilih);

            if (!cocok) {
                opt.selected = false;
                return;
            }

            opt.hidden = false;
            opt.disabled = isTidakTersedia;
            selectJadwal.appendChild(opt);

            if (!isTidakTersedia) {
                matchCount++;
            }
            if (!isTidakTersedia && kandidatJadwal !== '' && opt.value === kandidatJadwal) {
                opt.selected = true;
                jadwalTerpilihCocok = true;
            } else {
                opt.selected = false;
            }
        });

        if (!jadwalTerpilihCocok) {
            selectJadwal.value = '';
            if (resetJikaTidakCocok && inputJam) {
                inputJam.value = '';
            }
        }

        if (infoJadwal) {
            const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
            if (optAktif && optAktif.value !== '') {
                const hari = optAktif.getAttribute('data-hari') || '-';
                const mulai = optAktif.getAttribute('data-jam-mulai') || '';
                const selesai = optAktif.getAttribute('data-jam-selesai') || '';
                const kuota = optAktif.getAttribute('data-kuota') || '0';
                infoJadwal.textContent = `Jadwal: ${hari}, ${mulai} - ${selesai} WIB (Kuota: ${kuota})`;
            } else if (dokterDipilih) {
                infoJadwal.textContent = matchCount > 0
                    ? `Menampilkan ${matchCount} jadwal tersedia untuk dokter terpilih.`
                    : 'Dokter ini belum memiliki jadwal tersedia.';
            } else {
                infoJadwal.textContent = 'Pilih dokter terlebih dahulu untuk menyaring jadwal praktik.';
            }
        }

        updateDetailJadwal();
    }

    selectDokter.addEventListener('change', function () {
        syncJadwalDenganDokter(true);
    });

    selectJadwal.addEventListener('change', function () {
        const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
        if (optAktif && optAktif.value !== '') {
            const dokterJadwal = optAktif.getAttribute('data-dokter-id') || '';
            if (dokterJadwal && selectDokter.value !== dokterJadwal) {
                selectDokter.value = dokterJadwal;
                syncJadwalDenganDokter(false);
                return;
            }
        }
        syncJadwalDenganDokter(false);
    });

    if (inputTanggal) {
        inputTanggal.addEventListener('change', updateDetailJadwal);
    }

    if (selectStatus) {
        selectStatus.addEventListener('change', updateDetailJadwal);
    }

    syncJadwalDenganDokter(false);
    isInitialLoad = false;
});