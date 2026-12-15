document.addEventListener("DOMContentLoaded", function () {
    const selectPasien = document.getElementById("selectPasien");
    const selectDokter = document.getElementById("selectDokter");
    const selectJadwal = document.getElementById("selectJadwal");
    if (!selectDokter || !selectJadwal) return;

    const inputTanggal = document.getElementById("inputTanggal");
    const inputJam = document.getElementById("inputJam");
    const selectStatus = document.getElementById("selectStatus");
    const btnSubmit = document.getElementById("btnSimpanBooking");
    const formBooking = selectDokter.closest("form");

    const infoJadwal = document.getElementById("infoJadwalDipilih");
    const infoHariTanggal = document.getElementById("infoHariTanggal");
    const infoRentangJam = document.getElementById("infoRentangJam");
    const infoSisaKuota = document.getElementById("infoSisaKuota");

    const namaHariMap = [
        "Minggu",
        "Senin",
        "Selasa",
        "Rabu",
        "Kamis",
        "Jumat",
        "Sabtu",
    ];

    const placeholderOption =
        selectJadwal.querySelector('option[value=""]') || selectJadwal.options[0];
    const allJadwalOptions = Array.from(
        selectJadwal.querySelectorAll("option"),
    ).filter(function (opt) {
        return opt !== placeholderOption;
    });

    // input tanggal & jam aktif dan dapat diubah oleh pengguna
    if (inputTanggal) {
        inputTanggal.readOnly = false;
        inputTanggal.removeAttribute("readonly");
        inputTanggal.removeAttribute("tabindex");
    }
    if (inputJam) {
        inputJam.readOnly = false;
        inputJam.removeAttribute("readonly");
        inputJam.removeAttribute("tabindex");
        inputJam.step = "60";
    }

    // Peta booking aktif per pasien (khusus halaman admin yang memiliki #selectPasien)
    let bookedDokterPerPasien = {};
    if (selectPasien) {
        const rawBooked = selectPasien.getAttribute("data-booked-dokter");
        if (rawBooked) {
            try {
                bookedDokterPerPasien = JSON.parse(rawBooked) || {};
            } catch (e) {
                bookedDokterPerPasien = {};
            }
        }
    }

    function terapkanStatusDokterPerPasien() {
        if (!selectPasien) return;

        const pasienId = String(selectPasien.value || "");
        const daftarDokterBooked =
            pasienId !== "" && Array.isArray(bookedDokterPerPasien[pasienId])
                ? bookedDokterPerPasien[pasienId].map(String)
                : [];

        Array.from(selectDokter.options).forEach(function (opt) {
            if (opt.value === "") return;
            const globalTidakTersedia =
                opt.getAttribute("data-global-tidak-tersedia") === "1";
            const bookedPasienIni = daftarDokterBooked.includes(String(opt.value));

            if (globalTidakTersedia || bookedPasienIni) {
                opt.setAttribute("data-tidak-tersedia", "1");
            } else {
                opt.removeAttribute("data-tidak-tersedia");
            }
        });

        allJadwalOptions.forEach(function (opt) {
            const dokterIdOpt = String(opt.getAttribute("data-dokter-id") || "");
            const globalTidakTersedia =
                opt.getAttribute("data-global-tidak-tersedia") === "1";
            const bookedPasienIni = daftarDokterBooked.includes(dokterIdOpt);

            if (globalTidakTersedia || bookedPasienIni) {
                opt.setAttribute("data-tidak-tersedia", "1");
            } else {
                opt.removeAttribute("data-tidak-tersedia");
            }
        });
    }

    terapkanStatusDokterPerPasien();

    const initialJadwalId = selectJadwal.value;
    let isInitialLoad = true;
    let lastJadwalTerpilih = initialJadwalId;

    let lastValidDokter = "";
    const initOptDokter = selectDokter.options[selectDokter.selectedIndex];
    if (
        initOptDokter &&
        initOptDokter.value !== "" &&
        !initOptDokter.hasAttribute("data-tidak-tersedia")
    ) {
        lastValidDokter = initOptDokter.value;
    }

    let lastValidJadwal = "";
    const initOptJadwal = selectJadwal.options[selectJadwal.selectedIndex];
    if (
        initOptJadwal &&
        initOptJadwal.value !== "" &&
        !initOptJadwal.hasAttribute("data-tidak-tersedia")
    ) {
        lastValidJadwal = initOptJadwal.value;
    }

    function tampilkanNotifPeringatan(judul, pesan) {
        if (typeof Swal !== "undefined") {
            Swal.fire({
                icon: "warning",
                title: judul,
                text: pesan,
                confirmButtonText: "Mengerti",
                confirmButtonColor: "#0d6efd",
            });
        } else {
            alert(judul + "\n\n" + pesan);
        }
    }

    let terpakaiMap = {};
    const rawTerpakai = selectJadwal.getAttribute("data-terpakai");
    if (rawTerpakai) {
        try {
            terpakaiMap = JSON.parse(rawTerpakai) || {};
        } catch (e) {
            terpakaiMap = {};
        }
    }

    function cariDokterDariOpsiJadwal(optJadwal) {
        if (!optJadwal || !optJadwal.value) return "";

        const attrDokterId = optJadwal.getAttribute("data-dokter-id") || "";
        if (attrDokterId) return String(attrDokterId);

        const teksJadwal = (optJadwal.textContent || "").trim();
        const namaDokterJadwal = teksJadwal.split(/[•—]/)[0].trim().toLowerCase();
        if (!namaDokterJadwal) return "";

        const matchOpt = Array.from(selectDokter.options).find(function (optDk) {
            return (
                optDk.value !== "" &&
                optDk.textContent.toLowerCase().includes(namaDokterJadwal)
            );
        });

        return matchOpt ? String(matchOpt.value) : "";
    }

    function setDokterMengikutiJadwal(optJadwal) {
        const dokterIdTarget = cariDokterDariOpsiJadwal(optJadwal);
        if (!dokterIdTarget) return;

        const optDokterTarget = Array.from(selectDokter.options).find(
            function (opt) {
                return String(opt.value) === dokterIdTarget;
            },
        );

        if (optDokterTarget) {
            if (!optJadwal.hasAttribute("data-tidak-tersedia")) {
                optDokterTarget.removeAttribute("data-tidak-tersedia");
            }
            optDokterTarget.selected = true;
            selectDokter.value = dokterIdTarget;
            lastValidDokter = dokterIdTarget;
        }
    }

    function getNamaHariDariTanggal(tglStr) {
        if (!tglStr) return "";
        const parts = tglStr.split("-");
        if (parts.length !== 3) return "";
        const dateObj = new Date(
            Number(parts[0]),
            Number(parts[1]) - 1,
            Number(parts[2]),
        );
        if (Number.isNaN(dateObj.getTime())) return "";
        return namaHariMap[dateObj.getDay()] || "";
    }

    function formatTanggalIndo(tglStr) {
        if (!tglStr) return "";
        const parts = tglStr.split("-");
        if (parts.length !== 3) return tglStr;
        return `${parts[2]}-${parts[1]}-${parts[0]}`;
    }

    function hitungTanggalSesuaiJadwal(hariJadwal, jamBatas) {
        if (!hariJadwal) return "";
        const targetDayIndex = namaHariMap.findIndex(function (h) {
            return h.toLowerCase() === hariJadwal.trim().toLowerCase();
        });
        if (targetDayIndex === -1) return "";

        const now = new Date();
        const todayIndex = now.getDay();
        let diffDays = (targetDayIndex - todayIndex + 7) % 7;

        if (diffDays === 0 && jamBatas) {
            const jamParts = jamBatas.split(":");
            if (jamParts.length >= 2) {
                const batasHariIni = new Date(
                    now.getFullYear(),
                    now.getMonth(),
                    now.getDate(),
                    Number(jamParts[0]),
                    Number(jamParts[1]),
                    0,
                );
                if (now > batasHariIni) {
                    diffDays = 7;
                }
            }
        }

        const targetDate = new Date(
            now.getFullYear(),
            now.getMonth(),
            now.getDate() + diffDays,
        );

        const yyyy = targetDate.getFullYear();
        const mm = String(targetDate.getMonth() + 1).padStart(2, "0");
        const dd = String(targetDate.getDate()).padStart(2, "0");

        return `${yyyy}-${mm}-${dd}`;
    }

    function validasiTanggalDanJam(terapkanDefaultBaru) {
        const optDokterAktif = selectDokter.options[selectDokter.selectedIndex];
        const dokterTidakTersedia =
            optDokterAktif && optDokterAktif.hasAttribute("data-tidak-tersedia");

        const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
        const jadwalId = optAktif ? optAktif.value || "" : "";
        const jadwalTidakTersedia =
            optAktif && optAktif.hasAttribute("data-tidak-tersedia");
        const hariJadwal = optAktif ? optAktif.getAttribute("data-hari") || "" : "";
        const jamMulai = optAktif
            ? optAktif.getAttribute("data-jam-mulai") || ""
            : "";
        const jamSelesai = optAktif
            ? optAktif.getAttribute("data-jam-selesai") || ""
            : "";
        const kuotaMaks = optAktif
            ? Number(optAktif.getAttribute("data-kuota") || 0)
            : 0;
        const statusVal = selectStatus ? selectStatus.value : "";

        if (dokterTidakTersedia || jadwalTidakTersedia) {
            if (btnSubmit) btnSubmit.disabled = true;
            return false;
        }

        let tanggalValid = true;
        let jamValid = true;
        let kuotaValid = true;

        // 1. Atur & Validasi Tanggal Kunjungan
        if (inputTanggal) {
            if (jadwalId && hariJadwal) {
                const tanggalTerdekat = hitungTanggalSesuaiJadwal(
                    hariJadwal,
                    jamSelesai || jamMulai,
                );
                const hariSaatIni = getNamaHariDariTanggal(inputTanggal.value);

                // Jika sedang edit dan tanggal lama memang sudah jatuh pada hari jadwal yang sama, jadikan acuan min agar kelipatan 7 hari tetap selaras
                let minTanggalKalender = tanggalTerdekat;
                if (
                    selectStatus &&
                    inputTanggal.value &&
                    hariSaatIni === hariJadwal &&
                    inputTanggal.value < tanggalTerdekat
                ) {
                    minTanggalKalender = inputTanggal.value;
                }

                inputTanggal.min = minTanggalKalender;
                inputTanggal.step = "7";

                if (terapkanDefaultBaru) {
                    const sudahCocokHari =
                        inputTanggal.value &&
                        hariSaatIni === hariJadwal &&
                        inputTanggal.value >= minTanggalKalender;
                    if (!sudahCocokHari) {
                        inputTanggal.value = tanggalTerdekat;
                    }
                }

                const tglSekarang = inputTanggal.value;
                const hariDipilih = getNamaHariDariTanggal(tglSekarang);

                if (!tglSekarang) {
                    tanggalValid = false;
                    if (infoHariTanggal) {
                        infoHariTanggal.className = "form-text text-danger";
                        infoHariTanggal.textContent = `Silakan pilih tanggal kunjungan pada hari ${hariJadwal}.`;
                    }
                } else if (minTanggalKalender && tglSekarang < minTanggalKalender) {
                    tanggalValid = false;
                    if (infoHariTanggal) {
                        infoHariTanggal.className = "form-text text-danger fw-semibold";
                        infoHariTanggal.textContent = `Tanggal minimal yang tersedia adalah ${formatTanggalIndo(minTanggalKalender)} (${hariJadwal}).`;
                    }
                } else if (hariDipilih !== hariJadwal) {
                    tanggalValid = false;
                    if (infoHariTanggal) {
                        infoHariTanggal.className = "form-text text-danger fw-semibold";
                        infoHariTanggal.textContent = `Tanggal ${formatTanggalIndo(tglSekarang)} adalah hari ${hariDipilih}. Pilih tanggal yang jatuh pada hari ${hariJadwal}.`;
                    }
                } else {
                    if (infoHariTanggal) {
                        infoHariTanggal.className = "form-text text-muted";
                        infoHariTanggal.textContent = `Hari pada tanggal terpilih: ${hariDipilih} (dapat diubah ke tanggal hari ${hariJadwal} lainnya).`;
                    }
                }
            } else {
                inputTanggal.removeAttribute("min");
                inputTanggal.removeAttribute("step");
                if (terapkanDefaultBaru) {
                    inputTanggal.value = "";
                }
                if (infoHariTanggal) {
                    infoHariTanggal.className = "form-text text-muted";
                    infoHariTanggal.textContent =
                        "Pilih jadwal praktik terlebih dahulu untuk menentukan hari kunjungan.";
                }
            }
        }

        // 2. Atur & Validasi Jam Kunjungan
        if (inputJam) {
            if (jadwalId && jamMulai) {
                inputJam.min = jamMulai;
                if (jamSelesai) {
                    inputJam.max = jamSelesai;
                } else {
                    inputJam.removeAttribute("max");
                }

                const jamSaatIni = (inputJam.value || "").substring(0, 5);
                const dalamRentang =
                    jamSaatIni !== "" &&
                    jamSaatIni >= jamMulai &&
                    (!jamSelesai || jamSaatIni <= jamSelesai);

                if (terapkanDefaultBaru && !dalamRentang) {
                    inputJam.value = jamMulai.substring(0, 5);
                }

                const jamFinal = (inputJam.value || "").substring(0, 5);
                if (!jamFinal) {
                    jamValid = false;
                    if (infoRentangJam) {
                        infoRentangJam.className = "form-text text-danger";
                        infoRentangJam.textContent = `Silakan isi jam kunjungan antara ${jamMulai} - ${jamSelesai} WIB.`;
                    }
                } else if (
                    jamFinal < jamMulai ||
                    (jamSelesai && jamFinal > jamSelesai)
                ) {
                    jamValid = false;
                    if (infoRentangJam) {
                        infoRentangJam.className = "form-text text-danger fw-semibold";
                        infoRentangJam.textContent = `Jam ${jamFinal} WIB di luar jadwal. Pilih jam antara ${jamMulai} - ${jamSelesai} WIB.`;
                    }
                } else {
                    if (infoRentangJam) {
                        infoRentangJam.className = "form-text text-muted";
                        infoRentangJam.textContent = `Jam praktik jadwal: ${jamMulai} - ${jamSelesai} WIB (dapat diubah dalam rentang ini).`;
                    }
                }
            } else {
                inputJam.removeAttribute("min");
                inputJam.removeAttribute("max");
                if (terapkanDefaultBaru) {
                    inputJam.value = "";
                }
                if (infoRentangJam) {
                    infoRentangJam.className = "form-text text-muted";
                    infoRentangJam.textContent =
                        "Pilih jadwal praktik terlebih dahulu untuk melihat rentang jam.";
                }
            }
        }

        // 3. Cek Sisa Kuota pada Tanggal yang Dipilih
        const tglVal = inputTanggal ? inputTanggal.value : "";
        if (infoSisaKuota) {
            if (!jadwalId || !tglVal || !tanggalValid || kuotaMaks <= 0) {
                infoSisaKuota.className = "form-text text-muted";
                infoSisaKuota.textContent = "";
            } else {
                const terpakai = Number(
                    (terpakaiMap[jadwalId] && terpakaiMap[jadwalId][tglVal]) || 0,
                );

                if (selectStatus) {
                    const mengambilSlot = ![
                        "ditolak",
                        "dibatalkan",
                        "tidak_hadir",
                    ].includes(statusVal);
                    const sisaJikaDipakai = Math.max(
                        0,
                        kuotaMaks - terpakai - (mengambilSlot ? 1 : 0),
                    );

                    if (mengambilSlot && terpakai >= kuotaMaks) {
                        kuotaValid = false;
                        infoSisaKuota.className = "form-text text-danger fw-semibold";
                        infoSisaKuota.textContent = `Kuota penuh pada ${formatTanggalIndo(tglVal)} (${terpakai} / ${kuotaMaks} terpakai). Silakan pilih tanggal ${hariJadwal} berikutnya.`;
                    } else {
                        infoSisaKuota.className = "form-text text-success fw-semibold";
                        infoSisaKuota.textContent = `Sisa kuota pada ${formatTanggalIndo(tglVal)}: ${sisaJikaDipakai} dari ${kuotaMaks} pasien.`;
                    }
                } else {
                    const sisa = Math.max(0, kuotaMaks - terpakai);
                    if (sisa <= 0) {
                        kuotaValid = false;
                        infoSisaKuota.className = "form-text text-danger fw-semibold";
                        infoSisaKuota.textContent = `Kuota penuh pada ${formatTanggalIndo(tglVal)} (${terpakai} / ${kuotaMaks} pasien). Silakan pilih tanggal ${hariJadwal} berikutnya.`;
                    } else {
                        infoSisaKuota.className = "form-text text-success fw-semibold";
                        infoSisaKuota.textContent = `Sisa kuota pada ${formatTanggalIndo(tglVal)}: ${sisa} dari ${kuotaMaks} pasien.`;
                    }
                }
            }
        }

        const semuaValid = tanggalValid && jamValid && kuotaValid;
        if (btnSubmit) {
            btnSubmit.disabled = !semuaValid;
        }
        return semuaValid;
    }

    function syncJadwalDenganDokter(resetJikaTidakCocok) {
        terapkanStatusDokterPerPasien();

        const optJadwalSebelumSync =
            selectJadwal.options[selectJadwal.selectedIndex];
        if (
            !resetJikaTidakCocok &&
            optJadwalSebelumSync &&
            optJadwalSebelumSync.value !== ""
        ) {
            setDokterMengikutiJadwal(optJadwalSebelumSync);
        }

        const dokterDipilih = selectDokter.value;
        const optDokterAktif = selectDokter.options[selectDokter.selectedIndex];
        const dokterTidakTersedia =
            optDokterAktif && optDokterAktif.hasAttribute("data-tidak-tersedia");

        const kandidatJadwal = resetJikaTidakCocok
            ? ""
            : selectJadwal.value || initialJadwalId;
        let matchCount = 0;
        let jadwalTerpilihCocok = false;
        let opsiTersediaTunggal = null;

        selectJadwal.innerHTML = "";
        if (placeholderOption) {
            selectJadwal.appendChild(placeholderOption);
        }

        allJadwalOptions.forEach(function (opt) {
            const optDokter = opt.getAttribute("data-dokter-id") || "";
            const isTidakTersedia = opt.hasAttribute("data-tidak-tersedia");
            const cocok = dokterDipilih === "" || optDokter === dokterDipilih;

            if (!cocok) {
                opt.selected = false;
                return;
            }

            opt.hidden = false;
            opt.disabled = false;
            selectJadwal.appendChild(opt);

            if (!isTidakTersedia) {
                matchCount++;
                opsiTersediaTunggal = opt;
            }
            if (
                !isTidakTersedia &&
                kandidatJadwal !== "" &&
                opt.value === kandidatJadwal
            ) {
                opt.selected = true;
                jadwalTerpilihCocok = true;
            } else {
                opt.selected = false;
            }
        });

        if (
            !jadwalTerpilihCocok &&
            resetJikaTidakCocok &&
            dokterDipilih !== "" &&
            matchCount === 1 &&
            opsiTersediaTunggal
        ) {
            opsiTersediaTunggal.selected = true;
            jadwalTerpilihCocok = true;
        }

        if (!jadwalTerpilihCocok || dokterTidakTersedia) {
            selectJadwal.value = "";
            lastValidJadwal = "";
        } else {
            lastValidJadwal = selectJadwal.value;
        }

        const jadwalSekarang = selectJadwal.value;
        const jadwalBerubah = jadwalSekarang !== lastJadwalTerpilih;
        lastJadwalTerpilih = jadwalSekarang;

        if (infoJadwal) {
            const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
            if (dokterTidakTersedia) {
                infoJadwal.className = "form-text text-danger fw-semibold";
                infoJadwal.textContent =
                    "Dokter ini sudah dibooking dan saat ini berstatus Tidak Tersedia.";
            } else if (optAktif && optAktif.value !== "") {
                infoJadwal.className = "form-text text-muted";
                const hari = optAktif.getAttribute("data-hari") || "-";
                const mulai = optAktif.getAttribute("data-jam-mulai") || "";
                const selesai = optAktif.getAttribute("data-jam-selesai") || "";
                const kuota = optAktif.getAttribute("data-kuota") || "0";
                infoJadwal.textContent = `Jadwal: ${hari}, ${mulai} - ${selesai} WIB (Kuota: ${kuota})`;
            } else if (dokterDipilih) {
                infoJadwal.className = "form-text text-muted";
                infoJadwal.textContent =
                    matchCount > 0
                        ? `Menampilkan ${matchCount} jadwal tersedia untuk dokter terpilih.`
                        : "Dokter ini sedang tidak tersedia untuk dibooking.";
            } else {
                infoJadwal.className = "form-text text-muted";
                infoJadwal.textContent =
                    "Pilih dokter terlebih dahulu untuk menyaring jadwal praktik.";
            }
        }

        // Terapkan default tanggal/jam hanya saat jadwal baru dipilih atau pertama kali dimuat
        validasiTanggalDanJam(
            isInitialLoad || jadwalBerubah || resetJikaTidakCocok,
        );
    }

    if (selectPasien) {
        selectPasien.addEventListener("change", function () {
            terapkanStatusDokterPerPasien();

            const optDokter = selectDokter.options[selectDokter.selectedIndex];
            if (
                optDokter &&
                optDokter.value !== "" &&
                optDokter.hasAttribute("data-tidak-tersedia")
            ) {
                const namaDokter = (optDokter.textContent || "")
                    .replace(/\[Tidak Tersedia\]/gi, "")
                    .trim();

                tampilkanNotifPeringatan(
                    "Dokter Sudah Dibooking",
                    `Maaf, ${namaDokter} sudah dibooking untuk pasien yang dipilih dan saat ini berstatus Tidak Tersedia. Silakan pilih dokter lain.`,
                );

                selectDokter.value = "";
                lastValidDokter = "";
                selectJadwal.value = "";
                lastValidJadwal = "";
                syncJadwalDenganDokter(true);
            }
        });
    }

    selectDokter.addEventListener("change", function () {
        const optDokter = selectDokter.options[selectDokter.selectedIndex];
        if (optDokter && optDokter.hasAttribute("data-tidak-tersedia")) {
            const namaDokter = (optDokter.textContent || "")
                .replace(/\[Tidak Tersedia\]/gi, "")
                .trim();

            const pesanNotif = selectPasien
                ? `Maaf, ${namaDokter} sudah dibooking untuk pasien ini dan saat ini berstatus Tidak Tersedia. Silakan pilih dokter lain.`
                : `Maaf, ${namaDokter} sudah Anda booking dan saat ini masih aktif. Selesaikan atau batalkan booking sebelumnya untuk memilih dokter ini lagi.`;

            tampilkanNotifPeringatan("Dokter Sudah Dibooking", pesanNotif);

            selectDokter.value = lastValidDokter;
            syncJadwalDenganDokter(lastValidDokter === "");
            return;
        }

        lastValidDokter = selectDokter.value;
        syncJadwalDenganDokter(true);
    });

    selectJadwal.addEventListener("change", function () {
        const optAktif = selectJadwal.options[selectJadwal.selectedIndex];
        if (optAktif && optAktif.hasAttribute("data-tidak-tersedia")) {
            const namaDokter = (optAktif.textContent || "")
                .split(/[•—]/)[0]
                .replace(/\[Tidak Tersedia\]/gi, "")
                .trim();

            const pesanNotif = selectPasien
                ? `Maaf, ${namaDokter} pada jadwal praktik tersebut sudah dibooking untuk pasien ini. Silakan pilih jadwal lain.`
                : `Maaf, ${namaDokter} pada jadwal praktik tersebut sudah Anda booking dan saat ini masih aktif. Silakan pilih dokter/jadwal lain.`;

            tampilkanNotifPeringatan("Dokter Sudah Dibooking", pesanNotif);

            selectJadwal.value = lastValidJadwal;
            syncJadwalDenganDokter(false);
            return;
        }

        lastValidJadwal = selectJadwal.value;
        if (optAktif && optAktif.value !== "") {
            setDokterMengikutiJadwal(optAktif);
        }
        syncJadwalDenganDokter(false);
    });

    if (inputTanggal) {
        ["change", "input"].forEach(function (evtName) {
            inputTanggal.addEventListener(evtName, function () {
                validasiTanggalDanJam(false);
            });
        });
    }

    if (inputJam) {
        ["change", "input"].forEach(function (evtName) {
            inputJam.addEventListener(evtName, function () {
                validasiTanggalDanJam(false);
            });
        });
    }

    if (selectStatus) {
        selectStatus.addEventListener("change", function () {
            validasiTanggalDanJam(false);
        });
    }

    if (formBooking) {
        formBooking.addEventListener("submit", function (e) {
            if (!validasiTanggalDanJam(false)) {
                e.preventDefault();
                const pesanTgl = infoHariTanggal ? infoHariTanggal.textContent : "";
                const pesanJam = infoRentangJam ? infoRentangJam.textContent : "";
                tampilkanNotifPeringatan(
                    "Tanggal atau Jam Tidak Sesuai",
                    `${pesanTgl}\n${pesanJam}`.trim(),
                );
            }
        });
    }

    syncJadwalDenganDokter(false);
    isInitialLoad = false;
});