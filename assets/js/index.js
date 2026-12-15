document.addEventListener("DOMContentLoaded", function () {
    // loader page
    const pageLoader = document.getElementById("pageLoader");

    window.addEventListener("load", function () {
        if (pageLoader) {
            setTimeout(() => {
                pageLoader.classList.add("loaded");
            }, 400);
        }
    });

    // navbar scroll
    const navbar = document.getElementById("mainNavbar");

    function handleNavbar() {
        if (!navbar) return;
        if (window.scrollY > 30) {
            navbar.classList.add("scrolled");
        } else {
            navbar.classList.remove("scrolled");
        }
    }

    window.addEventListener("scroll", handleNavbar);
    handleNavbar();

    // navbar active
    const sections = document.querySelectorAll("section[id]");
    const navLinks = document.querySelectorAll(".nav-link");

    function updateActiveNavigation() {
        let currentSection = "";

        sections.forEach((section) => {
            const sectionTop = section.offsetTop - 150;

            if (window.scrollY >= sectionTop) {
                currentSection = section.getAttribute("id");
            }
        });

        navLinks.forEach((link) => {
            link.classList.remove("active");

            if (link.getAttribute("href") === "#" + currentSection) {
                link.classList.add("active");
            }
        });
    }

    window.addEventListener("scroll", updateActiveNavigation);

    // close navbar(mobile)
    const navbarContent = document.getElementById("navbarContent");

    navLinks.forEach((link) => {
        link.addEventListener("click", function () {
            if (navbarContent && navbarContent.classList.contains("show")) {
                bootstrap.Collapse.getOrCreateInstance(navbarContent).hide();
            }
        });
    });

    // scroll reveal animation
    const revealElements = document.querySelectorAll(".reveal");

    const observer = new IntersectionObserver(
        (entries, obs) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add("show");
                    obs.unobserve(entry.target);
                }
            });
        },
        {
            threshold: 0.12,
        },
    );

    revealElements.forEach((element) => {
        observer.observe(element);
    });

    // 3D TILT EFFECT
    const tiltCards = document.querySelectorAll(".tilt-card");

    tiltCards.forEach((card) => {
        card.addEventListener("mousemove", function (event) {
            if (window.innerWidth < 768) return;

            const rect = card.getBoundingClientRect();

            const x = event.clientX - rect.left;
            const y = event.clientY - rect.top;

            const centerX = rect.width / 2;
            const centerY = rect.height / 2;

            const rotateY = ((x - centerX) / centerX) * 5;
            const rotateX = ((centerY - y) / centerY) * 5;

            card.style.transform = `perspective(1000px) rotateX(${rotateX}deg) rotateY(${rotateY}deg)`;
        });

        card.addEventListener("mouseleave", function () {
            card.style.transform = "perspective(1000px) rotateX(0deg) rotateY(0deg)";
        });
    });

    // DOCTOR DETAIL MODAL
    const doctorModal = document.getElementById("doctorDetailModal");

    if (doctorModal) {
        doctorModal.addEventListener("show.bs.modal", function (event) {
            const trigger = event.relatedTarget;
            if (!trigger) return;

            const nama = trigger.getAttribute("data-nama") || "Dokter";
            const spesialisasi =
                trigger.getAttribute("data-spesialisasi") || "Dokter Umum";
            const foto = trigger.getAttribute("data-foto") || "";
            const deskripsi = trigger.getAttribute("data-deskripsi") || "";
            const jadwalRaw = trigger.getAttribute("data-jadwal") || "[]";

            const elNama = document.getElementById("modalDoctorNama");
            const elSpesialisasi = document.getElementById("modalDoctorSpesialisasi");
            const elFoto = document.getElementById("modalDoctorFoto");
            const elDeskripsi = document.getElementById("modalDoctorDeskripsi");
            const elJadwalList = document.getElementById("modalDoctorJadwalList");

            if (elNama) elNama.textContent = nama;
            if (elSpesialisasi) elSpesialisasi.textContent = spesialisasi;
            if (elFoto) {
                elFoto.src = foto;
                elFoto.alt = nama;
            }
            if (elDeskripsi) elDeskripsi.textContent = deskripsi;

            if (elJadwalList) {
                elJadwalList.innerHTML = "";
                let jadwalArr = [];

                try {
                    jadwalArr = JSON.parse(jadwalRaw);
                } catch (e) {
                    jadwalArr = [];
                }

                if (Array.isArray(jadwalArr) && jadwalArr.length > 0) {
                    jadwalArr.forEach(function (item) {
                        const li = document.createElement("li");
                        li.className = "d-flex align-items-center gap-2 py-1";
                        li.innerHTML =
                            '<i class="bi bi-clock text-success"></i><span></span>';
                        li.querySelector("span").textContent = item;
                        elJadwalList.appendChild(li);
                    });
                } else {
                    const li = document.createElement("li");
                    li.className = "text-muted";
                    li.textContent = "Jadwal praktik belum tersedia saat ini.";
                    elJadwalList.appendChild(li);
                }
            }
        });
    }

    // APPOINTMENT DATE MINIMUM
    const visitDate = document.getElementById("visitDate");

    if (visitDate) {
        const today = new Date();
        const localDate = new Date(
            today.getTime() - today.getTimezoneOffset() * 60000,
        )
            .toISOString()
            .split("T")[0];

        visitDate.min = localDate;
    }

    // TOAST NOTIFICATION
    const toast = document.getElementById("customToast");
    const toastMessage = document.getElementById("toastMessage");

    let toastTimeout;

    function showToast(message) {
        if (!toast || !toastMessage) return;
        toastMessage.textContent = message;
        toast.classList.add("show");

        clearTimeout(toastTimeout);

        toastTimeout = setTimeout(() => {
            toast.classList.remove("show");
        }, 3500);
    }

    // APPOINTMENT FORM DEMO
    const appointmentForm = document.getElementById("appointmentForm");

    if (appointmentForm) {
        appointmentForm.addEventListener("submit", function (event) {
            event.preventDefault();

            if (!appointmentForm.checkValidity()) {
                appointmentForm.reportValidity();
                return;
            }

            if (visitDate) {
                const selectedDate = new Date(visitDate.value + "T00:00:00");

                const today = new Date();
                today.setHours(0, 0, 0, 0);

                if (selectedDate < today) {
                    showToast("Tanggal kunjungan tidak boleh sebelum hari ini.");
                    return;
                }
            }

            showToast(
                "Formulir berhasil diperiksa. Fitur penyimpanan akan dihubungkan ke database.",
            );

            appointmentForm.reset();
        });
    }

    // CURRENT YEAR
    const yearEl = document.getElementById("currentYear");
    if (yearEl) {
        yearEl.textContent = new Date().getFullYear();
    }
});
