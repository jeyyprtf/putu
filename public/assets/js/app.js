(() => {
    const one = (selector) => document.querySelector(selector);
    const all = (selector) => [...document.querySelectorAll(selector)];

    const authFeedback = (message) => {
        const feedback = one('#auth-feedback');
        if (feedback) {
            feedback.textContent = message;
            feedback.hidden = false;
        }
    };
    one('[data-password-toggle]')?.addEventListener('click', (event) => {
        const button = event.currentTarget;
        const input = one('#password');
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
    });
    one('[data-forgot-password]')?.addEventListener('click', () => {
        authFeedback('Pemulihan password belum tersedia. Hubungi admin kelas kamu.');
    });

    // Filter dan urutan daftar tugas. Sumber kebenaran ada di atribut kartu
    // (data-status, data-deadline, data-course) yang dirender PHP dari database.
    // Tidak ada penyimpanan di browser: status diubah lewat form POST.
    const taskList = one('#task-list');
    if (taskList) {
        const today = taskList.dataset.today;
        const daysLeft = (card) => Math.round((Date.parse(`${card.dataset.deadline}T00:00:00Z`) - Date.parse(`${today}T00:00:00Z`)) / 86400000);
        const isDone = (card) => card.dataset.status === 'done';
        const deadlineLabel = (card) => {
            const days = daysLeft(card);
            if (isDone(card)) return 'Selesai';
            if (days < 0) return 'Terlambat';
            if (days === 0) return 'Hari ini';
            if (days === 1) return 'Besok';
            return `${days} hari lagi`;
        };

        const statusModes = ['all', 'unfinished', 'done'];
        const statusLabels = { all: 'Semua', unfinished: 'Belum', done: 'Selesai' };
        const statusNames = { all: 'Semua', unfinished: 'Belum selesai', done: 'Selesai' };
        let statusFilter = new URLSearchParams(location.search).get('status');
        if (statusFilter === 'todo' || statusFilter === 'doing') statusFilter = 'unfinished';
        if (!statusModes.includes(statusFilter)) statusFilter = 'all';
        let courseFilter = '';
        let latestFirst = false;
        const cards = all('[data-task-card]');

        const applyFilters = () => {
            let visible = 0;
            for (const card of cards) {
                card.hidden = (statusFilter === 'unfinished' && isDone(card))
                    || (statusFilter === 'done' && !isDone(card))
                    || (courseFilter !== '' && card.dataset.course !== courseFilter);
                if (!card.hidden) visible++;
            }

            const button = one('#status-filter');
            if (button) {
                button.dataset.status = statusFilter;
                button.querySelector('[data-status-label]').textContent = statusLabels[statusFilter];
                const next = statusModes[(statusModes.indexOf(statusFilter) + 1) % statusModes.length];
                const label = `Status: ${statusNames[statusFilter]}. Ganti ke ${statusNames[next]}.`;
                button.setAttribute('aria-label', label);
                button.title = label;
            }

            for (const option of all('[data-course-filter]')) option.setAttribute('aria-pressed', String(option.dataset.courseFilter === courseFilter));

            const coursePicker = one('#course-picker');
            if (coursePicker) {
                coursePicker.querySelector('[data-course-label]').textContent = courseFilter || 'Matkul';
                coursePicker.dataset.active = String(courseFilter !== '');
                const label = `Mata kuliah: ${courseFilter || 'Semua'}. Pilih mata kuliah.`;
                coursePicker.setAttribute('aria-label', label);
                coursePicker.title = label;
            }

            const count = one('#task-result [data-task-count]');
            if (count) count.textContent = String(visible);
            if (one('#tasks-empty')) {
                one('#tasks-empty').hidden = cards.length === 0 || visible !== 0;
            }
        };

        // Label badge dihitung ulang di browser supaya tetap akurat walau
        // halaman dibuka lama. Data aslinya tetap dari PHP.
        for (const card of cards) {
            const badge = card.querySelector('[data-deadline-badge]');
            if (!badge) continue;
            badge.textContent = deadlineLabel(card);
            badge.dataset.urgent = String(daysLeft(card) >= 0 && daysLeft(card) <= 2);
            badge.dataset.late = String(daysLeft(card) < 0);
            badge.dataset.done = String(isDone(card));
        }

        one('#status-filter')?.addEventListener('click', () => {
            statusFilter = statusModes[(statusModes.indexOf(statusFilter) + 1) % statusModes.length];
            applyFilters();
        });

        for (const button of all('[data-course-filter]')) button.addEventListener('click', () => {
            courseFilter = button.dataset.courseFilter;
            applyFilters();
            one('#course-drawer').close();
        });

        const courseDrawer = one('#course-drawer');
        one('#course-picker')?.addEventListener('click', () => {
            courseDrawer.showModal();
            one('#course-picker').setAttribute('aria-expanded', 'true');
        });
        courseDrawer?.addEventListener('close', () => one('#course-picker').setAttribute('aria-expanded', 'false'));
        courseDrawer?.addEventListener('click', (event) => {
            if (event.target === courseDrawer && event.clientX < courseDrawer.getBoundingClientRect().left) courseDrawer.close();
        });

        const sortTasks = () => {
            cards.sort((a, b) => (latestFirst ? -1 : 1) * a.dataset.deadline.localeCompare(b.dataset.deadline));
            one('#task-list')?.append(...cards);
            const button = one('#task-sort');
            if (button) {
                button.querySelector('[data-sort-label]').textContent = latestFirst ? 'Terlama' : 'Terdekat';
                button.querySelector('svg').classList.toggle('rotate-180', latestFirst);
                const label = `Urutan: Deadline ${latestFirst ? 'terlama' : 'terdekat'}. Ganti ke deadline ${latestFirst ? 'terdekat' : 'terlama'}.`;
                button.setAttribute('aria-label', label);
                button.title = label;
            }
        };
        one('#task-sort')?.addEventListener('click', () => {
            latestFirst = !latestFirst;
            sortTasks();
        });
        one('[data-reset-filters]')?.addEventListener('click', () => {
            statusFilter = 'all';
            courseFilter = '';
            applyFilters();
        });

        sortTasks();
        applyFilters();
    }

    // Dashboard: hitungan dan badge deadline disegarkan dari #task-data.
    // Hanya membaca; perubahan status disimpan halaman tugas lewat POST.
    const data = one('#task-data');
    if (data) {
        const tasks = JSON.parse(data.textContent);
        const today = data.dataset.today;
        const statuses = Object.fromEntries(tasks.map((task) => [task.id, task.status]));
        const daysLeft = (task) => Math.round((Date.parse(`${task.deadline}T00:00:00Z`) - Date.parse(`${today}T00:00:00Z`)) / 86400000);
        const deadlineLabel = (task) => {
            const days = daysLeft(task);
            if (statuses[task.id] === 'done') return 'Selesai';
            if (days < 0) return 'Terlambat';
            if (days === 0) return 'Hari ini';
            if (days === 1) return 'Besok';
            return `${days} hari lagi`;
        };

        const counts = { all: tasks.length, active: 0, priority: 0, calm: 0, todo: 0, doing: 0, done: 0 };
        for (const task of tasks) {
            counts[statuses[task.id]]++;
            if (statuses[task.id] !== 'done') {
                counts.active++;
                if (daysLeft(task) <= 2) counts.priority++;
            }
            const row = all('[data-priority-task]').find((item) => item.dataset.priorityTask === String(task.id));
            const badge = row?.querySelector('[data-deadline-badge]');
            if (badge) {
                badge.textContent = deadlineLabel(task);
                badge.dataset.urgent = String(daysLeft(task) >= 0 && daysLeft(task) <= 2);
                badge.dataset.late = String(daysLeft(task) < 0);
                badge.dataset.done = String(statuses[task.id] === 'done');
            }
        }
        counts.calm = counts.active - counts.priority;

        for (const node of all('[data-count]')) node.textContent = String(counts[node.dataset.count]);
        const percent = tasks.length ? Math.round(counts.done / tasks.length * 100) : 0;
        if (one('[data-progress-percent]')) one('[data-progress-percent]').textContent = `${percent}%`;
        if (one('[data-progress]')) {
            one('[data-progress]').value = counts.done;
            one('[data-progress]').textContent = `${percent}%`;
        }
        let shown = 0;
        for (const row of all('[data-priority-task]')) {
            row.hidden = statuses[row.dataset.priorityTask] === 'done' || shown >= 3;
            if (!row.hidden) shown++;
        }
        if (one('#priorities-empty')) one('#priorities-empty').hidden = counts.active !== 0;
    }

    const schedule = one('#schedule-list');
    if (schedule) {
        let view = 'daily';
        let selectedDay = schedule.dataset.today;
        const updateSchedule = () => {
            schedule.classList.toggle('xl:grid-cols-1', view === 'weekly');
            for (const section of all('[data-schedule-day]')) section.hidden = view === 'daily' && section.dataset.scheduleDay !== selectedDay;
            for (const button of all('[data-schedule-view]')) button.setAttribute('aria-pressed', String(button.dataset.scheduleView === view));
            for (const button of all('[data-day]')) button.setAttribute('aria-pressed', String(button.dataset.day === selectedDay));
            schedule.dataset.selectedDate = one(`[data-schedule-day="${selectedDay}"]`)?.dataset.scheduleDate || '';
            one('#day-picker').hidden = view !== 'daily';
            one('#schedule-feedback').textContent = view === 'daily' ? `Jadwal ${one(`[data-day="${selectedDay}"]`).getAttribute('aria-label')}` : 'Jadwal satu minggu';
        };
        for (const button of all('[data-schedule-view]')) button.addEventListener('click', () => { view = button.dataset.scheduleView; updateSchedule(); });
        for (const button of all('[data-day]')) button.addEventListener('click', () => { selectedDay = button.dataset.day; updateSchedule(); });
        updateSchedule();
    }

    const filterNews = (category) => {
        const cards = all('[data-news-card]');
        let visible = 0;

        for (const card of cards) {
            card.hidden = category === 'Penting' && card.dataset.important !== 'true';
            if (!card.hidden) visible++;
        }

        for (const button of all('[data-news-filter]')) {
            button.setAttribute('aria-pressed', String(button.dataset.newsFilter === category));
        }

        const empty = one('#news-empty');
        if (empty) empty.hidden = empty.dataset.hasNews !== 'true' || visible !== 0;

        const result = one('#news-result');
        if (result) result.textContent = `${visible} pengumuman`;
    };
    for (const button of all('[data-news-filter]')) button.addEventListener('click', () => filterNews(button.dataset.newsFilter));
    one('[data-news-reset]')?.addEventListener('click', () => filterNews('Semua'));
})();


const toast = document.getElementById('toast');

if (toast) {
    const isError = toast.getAttribute('role') === 'alert';

    // Pesan error diberi waktu lebih lama.
    const duration = isError ? 6000 : 1500;

    setTimeout(() => {
        toast.classList.remove('animate-toast-in');
        toast.classList.add('animate-toast-out');

        setTimeout(() => {
            toast.remove();
        }, 250);
    }, duration);
}

(() => {
const select = document.getElementById('jenis');

const buttons = [
    ...document.querySelectorAll('[data-jenis]')
];

if (!select) return;

const update = () => {
    buttons.forEach((button) => {
        const active =
            button.dataset.jenis === select.value;


            button.setAttribute(
            'aria-pressed',
            String(active)
        );
        button.classList.toggle(
            'border-lime-300',
            active
        );
        button.classList.toggle(
            'bg-lime-300/10',
            active
        );
        button.classList.toggle(
            'text-lime-200',
            active
        );
        button.classList.toggle(
            'border-stone-700',
            !active
        );

        button.classList.toggle(
            'text-stone-400',
            !active
        );
    });
};


buttons.forEach((button) => {
    button.addEventListener('click', () => {
        select.value = button.dataset.jenis;
        update();
    });
});

select.addEventListener('change', update);

update();
})();

// ------------------------------------------------ Logout confirmation

(() => {
    const dialog = document.getElementById('logout-confirm');
    const cancel = document.querySelector('[data-logout-cancel]');
    const accept = document.querySelector('[data-logout-accept]');

    if (!dialog || !cancel || !accept) return;

    let pendingForm = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (
            !(form instanceof HTMLFormElement) ||
            !form.matches('[data-logout-confirm]')
        ) {
            return;
        }

        event.preventDefault();

        if (dialog.open) return;

        pendingForm = form;
        dialog.showModal();
    });

    cancel.addEventListener('click', () => {
        dialog.close();
    });

    accept.addEventListener('click', () => {
        if (!pendingForm) return;

        const form = pendingForm;
        pendingForm = null;

        accept.disabled = true;

        // Mengirim form POST asli beserta token CSRF.
        // Tidak memicu event submit kedua kali.
        HTMLFormElement.prototype.submit.call(form);
    });

    dialog.addEventListener('close', () => {
        pendingForm = null;
        accept.disabled = false;
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
})();

(() => {
    const dialog = document.getElementById('anggota-dialog');
    const daftar = document.getElementById('member-list');
    if (!dialog || !daftar) return;
    const target = document.getElementById('anggota-target');
    const nama = document.getElementById('anggota-dialog-nama');
    const role = document.getElementById('anggota-role');
    const edit = document.getElementById('anggota-edit');
    const konfirmasi = document.getElementById('anggota-konfirmasi');
    const namaKonfirmasi = document.getElementById('anggota-konfirmasi-nama');
    const mintaKeluar = document.getElementById('anggota-minta-keluar');
    const batal = document.getElementById('anggota-batal');

    daftar.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-kelola-anggota]');
        if (!tombol) return;

        target.value = tombol.dataset.id;
        nama.textContent = tombol.dataset.nama;
        namaKonfirmasi.textContent = tombol.dataset.nama;
        role.value = tombol.dataset.role;

        edit.hidden = false;
        konfirmasi.hidden = true;
        dialog.showModal();
        role.focus();
    });

    mintaKeluar.addEventListener('click', () => {
        edit.hidden = true;
        konfirmasi.hidden = false;
        batal.focus();
    });

    batal.addEventListener('click', () => dialog.close());
})();

(() => {
                const search = document.getElementById('member-search');
                const result = document.getElementById('member-result');
                const tabs = [...document.querySelectorAll('[data-member-filter]')];
                const cards = [...document.querySelectorAll('[data-member]')];
                const empty = document.getElementById('members-empty');
                const reset = document.querySelector('[data-member-reset]');
                if (!search || !cards.length) return;

                let jabatan = 'Semua';

                const apply = () => {
                    const q = search.value.trim().toLowerCase();
                    let shown = 0;

                    cards.forEach((card) => {
                        const cocokJabatan = jabatan === 'Semua' || card.dataset.memberRole === jabatan;
                        const cocokKata = q === '' || card.dataset.memberSearch.includes(q);
                        const tampil = cocokJabatan && cocokKata;
                        card.classList.toggle('hidden', !tampil);
                        if (tampil) shown++;
                    });

                    empty.classList.toggle('hidden', shown !== 0);
                    result.textContent = shown + ' anggota';
                };

                search.addEventListener('input', apply);

                tabs.forEach((tab) => {
                    tab.addEventListener('click', () => {
                        jabatan = tab.dataset.memberFilter;
                        tabs.forEach((t) => t.setAttribute('aria-pressed', String(t === tab)));
                        apply();
                    });
                });

                reset.addEventListener('click', () => {
                    search.value = '';
                    jabatan = 'Semua';
                    tabs.forEach((t) => t.setAttribute('aria-pressed', String(t.dataset.memberFilter === 'Semua')));
                    apply();
                });
            })();

(() => {
            const dialog = document.getElementById('dialog-keluar-kelas');
            const buka = document.getElementById('buka-keluar-kelas');
            const batal = document.getElementById('batal-keluar-kelas');

            if (!dialog || !buka || !batal) return;

            buka.addEventListener('click', () => {
                dialog.showModal();
            });

            batal.addEventListener('click', () => {
                dialog.close();
            });
        })();

const tombolSalinKode = document.getElementById('copy-kode-gabung');
    const statusSalinKode = document.getElementById('copy-kode-status');

    tombolSalinKode?.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(tombolSalinKode.dataset.kode);
            statusSalinKode.textContent = 'Tersalin!';

            setTimeout(() => {
                statusSalinKode.textContent = '';
            }, 3000);
        } catch (error) {
            statusSalinKode.textContent = 'Gagal menyalin. Salin kode secara manual.';
        }
    });

document.querySelectorAll('#hero-carousel, #feature-carousel').forEach((carousel) => {
    const stage = carousel.querySelector('.putu-stage');
    const slides = [...carousel.querySelectorAll('.putu-slide')];
    const dots = [...carousel.querySelectorAll('.putu-dot')];
    const caption = carousel.querySelector('.putu-descriptor');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const total = slides.length;

    if (!stage || !total) return;

    const autoplayDelay = 4000;
    const dragThreshold = 40;

    let activeIndex = 0;
    let timer = null;
    let pointerId = null;
    let startX = 0;
    let startY = 0;
    let deltaX = 0;
    let isDragging = false;

    // Mengatur posisi setiap slide.
    function showSlide(index) {
        activeIndex = ((index % total) + total) % total;

        const positions = {
            [(activeIndex - 1 + total) % total]: 'prev',
            [(activeIndex + 1) % total]: 'next',
            [activeIndex]: 'active',
        };

        slides.forEach((slide, i) => {
            const isActive = i === activeIndex;

            slide.dataset.position = positions[i] ?? 'hidden';
            slide.setAttribute('aria-hidden', String(!isActive));
            dots[i]?.setAttribute('aria-current', String(isActive));
        });

        if (caption) caption.textContent = slides[activeIndex].dataset.label;
    }

    // Menghentikan autoplay.
    function stopAutoplay() {
        clearInterval(timer);
        timer = null;
    }

    // Menjalankan kembali autoplay.
    function restartAutoplay() {
        stopAutoplay();

        if (
            total < 2 ||
            reducedMotion.matches ||
            document.hidden ||
            isDragging ||
            carousel.querySelector(':focus-visible')
        ) {
            return;
        }

        timer = setInterval(() => {
            showSlide(activeIndex + 1);
        }, autoplayDelay);
    }

    function navigate(direction) {
        showSlide(activeIndex + direction);
        restartAutoplay();
    }

    // Menyelesaikan atau membatalkan drag.
    function finishDrag(direction = 0) {
        if (!isDragging) return;

        const capturedPointer = pointerId;

        isDragging = false;
        pointerId = null;

        stage.classList.remove('is-dragging');

        if (direction !== 0) {
            navigate(direction);
        }

        stage.style.setProperty('--drag-x', '0px');

        if (
            capturedPointer !== null &&
            stage.hasPointerCapture(capturedPointer)
        ) {
            stage.releasePointerCapture(capturedPointer);
        }

        deltaX = 0;
        restartAutoplay();
    }

    carousel.querySelectorAll('[data-slide-step]').forEach((button) => {
        button.addEventListener('click', () => navigate(Number(button.dataset.slideStep)));
    });

    dots.forEach((dot, index) => {
        dot.addEventListener('click', () => navigate(index - activeIndex));
    });

    // Mulai drag menggunakan mouse atau sentuhan.
    stage.addEventListener('pointerdown', (event) => {
        if (
            !event.isPrimary ||
            event.button !== 0 ||
            event.target.closest('a, button') ||
            isDragging ||
            total < 2
        ) {
            return;
        }

        pointerId = event.pointerId;
        startX = event.clientX;
        startY = event.clientY;
        deltaX = 0;
        isDragging = true;

        stopAutoplay();

        stage.classList.add('is-dragging');
        stage.setPointerCapture(pointerId);

        if (event.pointerType === 'mouse') {
            event.preventDefault();
        }
    });

    // Menggeser slide secara real-time.
    stage.addEventListener('pointermove', (event) => {
        if (!isDragging || event.pointerId !== pointerId) {
            return;
        }

        deltaX = event.clientX - startX;

        const deltaY = event.clientY - startY;

        // Tetap mengizinkan scroll vertikal pada mobile.
        if (
            event.pointerType === 'touch' &&
            Math.abs(deltaY) > Math.abs(deltaX)
        ) {
            stage.style.setProperty('--drag-x', '0px');
            return;
        }

        // Membatasi jarak tarikan agar slide tidak keluar terlalu jauh.
        const maxDrag = stage.clientWidth * 0.75;
        const offset = Math.max(
            -maxDrag,
            Math.min(maxDrag, deltaX)
        );

        stage.style.setProperty('--drag-x', `${offset}px`);
    });

    // Pindah slide ketika mouse atau sentuhan dilepas.
    stage.addEventListener('pointerup', (event) => {
        if (!isDragging || event.pointerId !== pointerId) {
            return;
        }

        const dx = event.clientX - startX;
        const dy = event.clientY - startY;

        const shouldChange =
            Math.abs(dx) >= dragThreshold &&
            Math.abs(dx) > Math.abs(dy);

        const direction = shouldChange
            ? (dx < 0 ? 1 : -1)
            : 0;

        finishDrag(direction);
    });

    // Menangani drag yang dibatalkan browser.
    stage.addEventListener('pointercancel', (event) => {
        if (event.pointerId === pointerId) {
            finishDrag();
        }
    });

    stage.addEventListener('lostpointercapture', (event) => {
        if (event.pointerId === pointerId) {
            finishDrag();
        }
    });

    // Mencegah drag gambar bawaan browser.
    stage.addEventListener('dragstart', (event) => {
        event.preventDefault();
    });

    // Fokus keyboard menahan slide sampai pengguna keluar dari carousel.
    carousel.addEventListener('focusin', restartAutoplay);
    carousel.addEventListener('focusout', () => queueMicrotask(restartAutoplay));

    // Navigasi menggunakan keyboard.
    stage.addEventListener('keydown', (event) => {
        if (isDragging || event.target !== stage) return;

        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            navigate(-1);
        }

        if (event.key === 'ArrowRight') {
            event.preventDefault();
            navigate(1);
        }
    });

    // Menghemat proses saat tab browser tidak aktif.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && isDragging) {
            finishDrag();
        }

        restartAutoplay();
    });

    reducedMotion.addEventListener('change', restartAutoplay);

    showSlide(0);
    restartAutoplay();
});

(() => {
    const syncPertemuan = (form) => {
        const mode = form.querySelector('[data-jenis-pertemuan] input:checked')?.value;
        const ruangan = form.elements.id_ruangan;
        const tautan = form.querySelector('[data-tautan-pertemuan]');
        ruangan.disabled = mode !== 'luring';
        ruangan.required = mode === 'luring';
        tautan.hidden = mode !== 'daring';
        tautan.querySelector('input').disabled = tautan.hidden;
    };

    const syncDosen = (select) => {
        const nama = select.form.querySelector('[data-nama-dosen-baru]');
        nama.hidden = select.value !== 'baru';
        const input = nama.querySelector('input');
        input.disabled = nama.hidden;
        input.required = !nama.hidden;
    };

    const syncForm = (root) => {
        root.querySelectorAll('[data-jenis-pertemuan]').forEach(fields => syncPertemuan(fields.form));
        root.querySelectorAll('[data-pilihan-dosen]').forEach(syncDosen);
    };

    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-jenis-pertemuan] input')) syncPertemuan(event.target.form);
        if (event.target.matches('[data-pilihan-dosen]')) syncDosen(event.target);
    });
    syncForm(document);

    const dialog = document.getElementById('putu-form-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const headers = { 'X-PUTU-Dialog': '1' };
    const dateFormat = new Intl.DateTimeFormat('id-ID', {
        weekday: 'long', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
    });
    const showPickerValue = (input) => {
        const picker = input.closest('.putu-picker');
        if (!picker) return;
        picker.querySelector('.putu-picker-value').textContent = input.type === 'date'
            ? (input.value ? dateFormat.format(new Date(input.value + 'T00:00:00Z')) : 'Pilih tanggal')
            : (input.value || '--:--');
        picker.setAttribute('data-ready', '');
    };
    let opening = false;
    let submitting = false;

    const loadFragment = async (url, options = {}) => {
        const response = await fetch(url, { headers, ...options });
        const locationHeader = response.headers.get('X-PUTU-Location');
        if (locationHeader || response.redirected) {
            window.location.assign(locationHeader || response.url);
            return false;
        }
        const content = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fragment = content.querySelector('[data-dialog-fragment]');
        if (!fragment) throw new Error('Form tidak tersedia');
        dialog.replaceChildren(fragment);
        syncForm(dialog);
        dialog.querySelectorAll('.putu-picker input').forEach(showPickerValue);
        if (!dialog.open) dialog.showModal();
        dialog.querySelector('h2')?.focus({ preventScroll: true });
        return true;
    };

    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[data-putu-dialog]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey ||
            event.shiftKey || event.altKey) return;

        event.preventDefault();
        if (opening || submitting || dialog.open) return;
        opening = true;
        const url = new URL(link.href);
        const schedule = document.getElementById('schedule-list');
        if (link.hasAttribute('data-schedule-add') && schedule?.dataset.selectedDate) {
            url.searchParams.set('tanggal', schedule.dataset.selectedDate);
        }
        try {
            await loadFragment(url.href);
        } catch {
            window.location.assign(url.href);
        } finally {
            opening = false;
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-dialog-cancel]') && !submitting) {
            event.preventDefault();
            dialog.close();
        }
    });

    dialog.addEventListener('cancel', (event) => {
        if (submitting) event.preventDefault();
    });

    dialog.addEventListener('input', (event) => showPickerValue(event.target));

    dialog.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.matches('form[data-dialog-post]')) return;
        event.preventDefault();
        if (submitting) return;
        submitting = true;
        const button = event.submitter;
        if (button) button.disabled = true;
        try {
            await loadFragment(form.action, { method: 'POST', body: new FormData(form) });
        } catch {
            const alert = dialog.querySelector('[data-dialog-network-error]');
            if (alert) alert.hidden = false;
        } finally {
            submitting = false;
            if (button) button.disabled = false;
        }
    });
})();

document.addEventListener('change', (event) => {
    if (!event.target.matches('[data-change-kind]')) return;
    const fields = event.target.form.querySelector('[data-change-fields]');
    fields.disabled = fields.hidden = event.target.value === 'ditiadakan';
});

document.querySelectorAll('dialog[data-auto-dialog]').forEach((dialog) => {
    if (typeof dialog.showModal === 'function') dialog.showModal();
});
const autoOpenForm = document.querySelector('[data-dialog-auto-open]');
if (autoOpenForm) {
    const url = new URL(window.location.href);
    url.searchParams.delete('buka');
    history.replaceState(history.state, '', url.href);
    autoOpenForm.click();
}
