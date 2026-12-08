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
    let lockedTanggal = inputTanggal ? inputTanggal.value : '';
    let lockedJam = inputJam ? inputJam.value : '';

    if (!document.getElementById('style-lock-jadwal-booking')) {
        const style = document.createElement('style');
        style.id = 'style-lock-jadwal-booking';
        style.textContent = `
            #inputTanggal,
            #inputJam {
                background-color: #f1f5f9 !important;
                color: #475569 !important;
                cursor: not-allowed !important;
                pointer-events: none !important;
                user-select: none !important;
            }
            #inputTanggal::-webkit-calendar-picker-indicator,
            #inputJam::-webkit-calendar-picker-indicator {
                opacity: 0.45;
                pointer-events: none !important;
            }
        `;
        document.head.appendChild(style);
    }

    function kunciInput(el, getLockedValue) {
        if (!el) return;
        el.readOnly = true;
        el.setAttribute('readonly', 'readonly');
        el.setAttribute('tabindex', '-1');

        ['keydown', 'keypress', 'keyup', 'paste', 'drop', 'mousedown', 'click', 'wheel'].forEach(function (evtName) {
            el.addEventListener(evtName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            });
        });

        el.addEventListener('focus', function () {
            el.blur();
        });

        el.addEventListener('input', function () {
            el.value = getLockedValue();
        });
    }

    kunciInput(inputTanggal, function () { return lockedTanggal; });
    kunciInput(inputJam, function () { return lockedJam; });

    let terpakaiMap = {};
    const rawTerpakai = selectJadwal.getAttribute('data-terpakai');
    if (rawTerpakai) {
        try {
            terpakaiMap = JSON.parse(rawTerpakai) || {};
        } catch (e) {
            terpakaiMap = {};
        }
    }

    function getNamaHariDariTanggal(tglStr) {
        if (!tglStr) return '';
        const parts = tglStr.split('-');
        if (parts.length !== 3) return '';
        const dateObj = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        return namaHariMap[dateObj.getDay()] || '';
    }

    function hitungTanggalSesuaiJadwal(hariJadwal, jamMulai) {
        if (!hariJadwal) return '';
        const targetDayIndex = namaHariMap.findIndex(function (h) {
            return h.toLowerCase() === hariJadwal.trim().toLowerCase();
        });
        if (targetDayIndex === -1) return '';

        const now = new Date();
        const todayIndex = now.getDay();
        let diffDays = (targetDayIndex - todayIndex + 7) % 7;

        if (diffDays === 0 && jamMulai) {
            const jamParts = jamMulai.split(':');
            if (jamParts.length >= 2) {
                const jadwalHariIni = new Date(
                    now.getFullYear(),
                    now.getMonth(),
                    now.getDate(),
                    Number(jamParts[0]),
                    Number(jamParts[1]),
                    0
                );
                if (now > jadwalHariIni) {
                    diffDays = 7;
                }
            }
        }

        const targetDate = new Date(
            now.getFullYear(),
            now.getMonth(),
            now.getDate() + diffDays
        );

        const yyyy = targetDate.getFullYear();
        const mm = String(targetDate.getMonth() + 1).padStart(2, '0');
        const dd = String(targetDate.getDate()).padStart(2, '0');

        return `${yyyy}-${mm}-${dd}`;
    }

    function updateDetailJadwal() {
        const optDokterAktif = selectDokter.options[selectDokter.selectedIndex];
        const dokterTidakTersedia = optDokterAktif && optDokterAktif.hasAttribute('data-tidak-tersedia');

        const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
        const jadwalId = optAktif ? (optAktif.value || '') : '';
        const jadwalTidakTersedia = optAktif && optAktif.hasAttribute('data-tidak-tersedia');
        const hariJadwal = optAktif ? (optAktif.getAttribute('data-hari') || '') : '';
        const jamMulai = optAktif ? (optAktif.getAttribute('data-jam-mulai') || '') : '';
        const jamSelesai = optAktif ? (optAktif.getAttribute('data-jam-selesai') || '') : '';
        const kuotaMaks = optAktif ? Number(optAktif.getAttribute('data-kuota') || 0) : 0;
        const statusVal = selectStatus ? selectStatus.value : '';

        if (dokterTidakTersedia || jadwalTidakTersedia) {
            if (btnSubmit) btnSubmit.disabled = true;
            return;
        }

        if (inputTanggal) {
            if (jadwalId && hariJadwal) {
                const hariSaatIni = getNamaHariDariTanggal(inputTanggal.value);
                if (!(isInitialLoad && inputTanggal.value && hariSaatIni === hariJadwal)) {
                    lockedTanggal = hitungTanggalSesuaiJadwal(hariJadwal, jamMulai);
                    inputTanggal.value = lockedTanggal;
                } else {
                    lockedTanggal = inputTanggal.value;
                }
            } else {
                lockedTanggal = '';
                inputTanggal.value = '';
            }
        }

        if (inputJam) {
            if (jadwalId && jamMulai) {
                inputJam.min = jamMulai;
                if (jamSelesai) {
                    inputJam.max = jamSelesai;
                } else {
                    inputJam.removeAttribute('max');
                }

                const jamSaatIni = (inputJam.value || '').substring(0, 5);
                const dalamRentang = jamSaatIni >= jamMulai && (!jamSelesai || jamSaatIni <= jamSelesai);

                if (!(isInitialLoad && jamSaatIni && dalamRentang)) {
                    lockedJam = jamMulai.substring(0, 5);
                    inputJam.value = lockedJam;
                } else {
                    lockedJam = jamSaatIni;
                    inputJam.value = lockedJam;
                }
            } else {
                lockedJam = '';
                inputJam.value = '';
                inputJam.removeAttribute('min');
                inputJam.removeAttribute('max');
            }
        }

        const tglVal = inputTanggal ? inputTanggal.value : '';

        if (infoRentangJam) {
            infoRentangJam.textContent = (jamMulai && jamSelesai)
                ? `Jam praktik jadwal: ${jamMulai} - ${jamSelesai} WIB.`
                : '';
        }

        if (infoHariTanggal) {
            if (tglVal) {
                const hariDipilih = getNamaHariDariTanggal(tglVal);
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
        const optDokterAktif = selectDokter.options[selectDokter.selectedIndex];
        const dokterTidakTersedia = optDokterAktif && optDokterAktif.hasAttribute('data-tidak-tersedia');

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

        if (!jadwalTerpilihCocok || dokterTidakTersedia) {
            selectJadwal.value = '';
            if (resetJikaTidakCocok || dokterTidakTersedia) {
                if (inputTanggal) {
                    lockedTanggal = '';
                    inputTanggal.value = '';
                }
                if (inputJam) {
                    lockedJam = '';
                    inputJam.value = '';
                }
            }
        }

        if (infoJadwal) {
            const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
            if (dokterTidakTersedia) {
                infoJadwal.className = 'form-text text-danger fw-semibold';
                infoJadwal.textContent = 'Dokter ini sudah dibooking dan saat ini berstatus Tidak Tersedia.';
            } else if (optAktif && optAktif.value !== '') {
                infoJadwal.className = 'form-text text-muted';
                const hari = optAktif.getAttribute('data-hari') || '-';
                const mulai = optAktif.getAttribute('data-jam-mulai') || '';
                const selesai = optAktif.getAttribute('data-jam-selesai') || '';
                const kuota = optAktif.getAttribute('data-kuota') || '0';
                infoJadwal.textContent = `Jadwal: ${hari}, ${mulai} - ${selesai} WIB (Kuota: ${kuota})`;
            } else if (dokterDipilih) {
                infoJadwal.className = 'form-text text-muted';
                infoJadwal.textContent = matchCount > 0
                    ? `Menampilkan ${matchCount} jadwal tersedia untuk dokter terpilih.`
                    : 'Dokter ini sedang tidak tersedia untuk dibooking.';
            } else {
                infoJadwal.className = 'form-text text-muted';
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

    if (selectStatus) {
        selectStatus.addEventListener('change', updateDetailJadwal);
    }

    syncJadwalDenganDokter(false);
    isInitialLoad = false;
});