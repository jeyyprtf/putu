// Carousel dan kartu memakai ambang serta arah geser yang sama.
const horizontalSwipeDirection = (dx, dy) => {
    if (Math.abs(dx) < 40 || Math.abs(dx) <= Math.abs(dy)) return 0;
    return Math.sign(dx);
};

(() => {
    const one = (selector) => document.querySelector(selector);
    const all = (selector) => [...document.querySelectorAll(selector)];

    let swipe = null;
    let suppressClickOn = null;

    document.addEventListener('pointermove', (event) => {
        if (swipe?.id !== event.pointerId) return;

        const dx = event.clientX - swipe.x;
        const dy = event.clientY - swipe.y;
        if (!swipe.dragging) {
            if (Math.abs(dx) < 6 || Math.abs(dx) <= Math.abs(dy)) return;
            swipe.dragging = true;
            swipe.card.dataset.swipeDragging = '';
            swipe.card.setPointerCapture(event.pointerId);
            suppressClickOn = swipe.card;
            if (event.pointerType === 'mouse') document.getSelection()?.removeAllRanges();
        }

        if (event.cancelable) event.preventDefault();
        const progress = Math.min(1, Math.max(0, swipe.progress - dx / swipe.width));
        swipe.panel.style.setProperty('--swipe-progress', String(progress));
    });

    function finishSwipe(event) {
        if (swipe?.id !== event.pointerId) return;
        const { card, panel, setOpen, dragging, x, y } = swipe;
        swipe = null;
        if (!dragging) return;

        delete card.dataset.swipeDragging;
        panel.style.removeProperty('--swipe-progress');
        if (event.type === 'pointerup') {
            const direction = horizontalSwipeDirection(event.clientX - x, event.clientY - y);
            if (direction) setOpen(direction < 0);
        }
    }

    document.addEventListener('pointerup', finishSwipe);
    document.addEventListener('pointercancel', finishSwipe);
    document.addEventListener('lostpointercapture', (event) => {
        // Sentuhan bisa memindahkan capture dari elemen anak ke kartu saat mulai digeser.
        if (event.target === swipe?.card) finishSwipe(event);
    });

    for (const card of all('[data-swipe-actions]')) {
        const toggle = card.querySelector('[data-swipe-toggle]');
        const panel = card.querySelector('[data-swipe-panel]');
        const panelBody = panel.querySelector('[data-swipe-panel-body]');
        const isOpen = () => panel.dataset.open === 'true';

        const setOpen = (open) => {
            if (!open && panel.contains(document.activeElement)) toggle.focus({ preventScroll: true });
            panel.dataset.open = String(open);
            panel.toggleAttribute('inert', !open);
            panel.setAttribute('aria-hidden', String(!open));
            toggle.setAttribute('aria-expanded', String(open));
        };

        setOpen(false);
        card.dataset.swipeReady = '';
        toggle.hidden = false;

        toggle.addEventListener('click', (event) => {
            const open = !isOpen();
            setOpen(open);
            if (open && event.detail === 0) {
                panel.querySelector('a[href], button:not([disabled])')?.focus({ preventScroll: true });
            }
        });
        card.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && isOpen()) setOpen(false);
        });

        card.addEventListener('pointerdown', (event) => {
            if (!event.isPrimary || event.button !== 0 || swipe?.dragging) return;
            swipe = null;
            suppressClickOn = null;
            const width = panelBody.offsetWidth;
            if (!width) return;

            // Tunggu arah geser sebelum mengambil pointer. Klik biasa pada isi kartu tetap berfungsi.
            swipe = {
                card, panel, setOpen, width, dragging: false,
                id: event.pointerId,
                x: event.clientX,
                y: event.clientY,
                progress: panel.getBoundingClientRect().width / width,
            };
        });
        card.addEventListener('dragstart', (event) => {
            if (swipe?.card === card) event.preventDefault();
        });
        card.addEventListener('click', (event) => {
            if (suppressClickOn !== card || event.detail === 0) return;
            suppressClickOn = null;
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
    }

    for (const detail of all('details[data-animated-detail]')) {
        const summary = detail.querySelector('summary');
        let animation = null;
        let expanded = detail.open;

        summary.addEventListener('click', (event) => {
            if (event.defaultPrevented || typeof detail.animate !== 'function') return;
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                animation?.cancel();
                animation = null;
                detail.style.removeProperty('overflow');
                return;
            }
            const start = detail.getBoundingClientRect().height;
            expanded = animation ? !expanded : !detail.open;
            event.preventDefault();

            animation?.cancel();
            detail.open = expanded;
            const end = detail.getBoundingClientRect().height;
            detail.open = true;
            detail.style.overflow = 'hidden';

            const motion = detail.animate(
                [{ height: `${start}px` }, { height: `${end}px` }],
                { duration: 240, easing: 'cubic-bezier(.2, .7, .2, 1)' },
            );
            animation = motion;
            motion.onfinish = () => {
                if (animation !== motion) return;
                detail.open = expanded;
                detail.style.removeProperty('overflow');
                animation = null;
            };
        });
    }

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
        button.setAttribute('aria-label', visible ? putuText('Sembunyikan password', "Hide password") : putuText('Tampilkan password', "Show password"));
    });
    one('[data-forgot-password]')?.addEventListener('click', () => {
        authFeedback('Pemulihan password belum tersedia. Hubungi admin kelas kamu.');
    });

    const dayMs = 86_400_000;
    const wibOffsetMs = 7 * 60 * 60 * 1000;
    const wibDate = (now) => new Date(now + wibOffsetMs).toISOString().slice(0, 10);
    const daysUntil = (date, today) => (Date.parse(date) - Date.parse(today)) / dayMs;
    const deadlineTime = (item) => Date.parse(item.dataset.deadlineAt || `${item.dataset.deadline}T23:59:00+07:00`);
    const isDone = (item) => item.dataset.status === 'done';

    const updateBadge = (item, now = Date.now(), today = wibDate(now)) => {
        const badge = item.querySelector('[data-deadline-badge]');
        if (!badge) return;
        const days = daysUntil(item.dataset.deadline, today);
        const done = isDone(item);
        const deadline = deadlineTime(item);
        const hasDeadline = Number.isFinite(deadline);
        const late = !done && hasDeadline && now > deadline;
        const calendarLabel = [putuText('Hari ini', "Today"), putuText('Besok', "Tomorrow")][days] ?? putuText(`${days} hari lagi`, `in ${days} days`);

        badge.hidden = !done && !hasDeadline;
        badge.textContent = done ? putuText('Selesai', "Done") : late ? putuText('Terlambat', "Overdue") : (hasDeadline ? calendarLabel : '-');
        badge.dataset.urgent = String(!done && hasDeadline && !late && days >= 0 && days <= 2);
        badge.dataset.late = String(late);
        badge.dataset.done = String(done);
    };

    // Filter dan urutkan tugas memakai data yang dirender PHP dari database.
    // Progres disimpan ke database melalui form POST (AJAX jika tersedia).
    const taskList = one('#task-list');
    if (taskList) {
        const statusModes = ['all', 'unfinished', 'done'];
        const statusLabels = { all: putuText('Semua', 'All'), unfinished: putuText('Belum', "To do"), done: putuText('Selesai', "Done") };
        const statusNames = { all: putuText('Semua', 'All'), unfinished: putuText('Belum selesai', "Unfinished"), done: putuText('Selesai', "Done") };
        let statusFilter = new URLSearchParams(location.search).get('status');
        if (statusFilter === 'todo' || statusFilter === 'doing') statusFilter = 'unfinished';
        if (!statusModes.includes(statusFilter)) statusFilter = 'all';
        let courseFilter = '';
        let latestFirst = false;
        const cards = all('[data-task-card]');
        const sourceButton = one('#task-source-filter');
        const sourceModes = ['all', 'pribadi', 'kelas'];
        const sourceLabels = {
            all: putuText('Sumber', 'Source'),
            pribadi: putuText('Pribadi', 'Personal'),
            kelas: putuText('Kelas', 'Class'),
        };
        const sourceNames = { ...sourceLabels, all: putuText('Semua sumber', 'All sources') };
        let sourceFilter = 'all';
        const archiveDialog = one('#task-archive-dialog');
        const archiveQueue = [];
        let archiveFormInDialog = null;
        const showArchivePrompt = () => {
            if (!archiveDialog?.showModal || archiveFormInDialog || archiveQueue.length === 0) return;
            const card = archiveQueue.shift();
            archiveFormInDialog = card.querySelector('[data-task-archive-form]');
            one('#task-archive-detail').textContent = card.querySelector('h2')?.textContent.trim() || '';
            archiveDialog.returnValue = '';
            archiveDialog.showModal();
        };
        archiveDialog?.addEventListener('close', () => {
            const form = archiveFormInDialog;
            archiveFormInDialog = null;
            if (archiveDialog.returnValue === 'arsipkan') {
                form?.requestSubmit();
                return;
            }
            showArchivePrompt();
        });

        const applyFilters = () => {
            let visible = 0;
            for (const card of cards) {
                card.hidden = (sourceFilter !== 'all' && sourceFilter !== card.dataset.taskScope)
                    || (statusFilter === 'unfinished' && isDone(card))
                    || (statusFilter === 'done' && !isDone(card))
                    || (courseFilter !== '' && card.dataset.course !== courseFilter);
                if (!card.hidden) visible++;
            }

            if (sourceButton) {
                const next = sourceModes[(sourceModes.indexOf(sourceFilter) + 1) % sourceModes.length];
                sourceButton.dataset.source = sourceFilter;
                sourceButton.querySelector('[data-source-label]').textContent = sourceLabels[sourceFilter];
                const label = putuText(
                    `Sumber tugas: ${sourceNames[sourceFilter]}. Ganti ke ${sourceNames[next]}.`,
                    `Assignment source: ${sourceNames[sourceFilter]}. Switch to ${sourceNames[next]}.`,
                );
                sourceButton.setAttribute('aria-label', label);
                sourceButton.title = label;
            }

            const button = one('#status-filter');
            if (button) {
                button.dataset.status = statusFilter;
                button.querySelector('[data-status-label]').textContent = statusLabels[statusFilter];
                const next = statusModes[(statusModes.indexOf(statusFilter) + 1) % statusModes.length];
                const label = putuText(`Status: ${statusNames[statusFilter]}. Ganti ke ${statusNames[next]}.`, `Status: ${statusNames[statusFilter]}. Switch to ${statusNames[next]}.`);
                button.setAttribute('aria-label', label);
                button.title = label;
            }

            for (const option of all('[data-course-filter]')) option.setAttribute('aria-pressed', String(option.dataset.courseFilter === courseFilter));

            const coursePicker = one('#course-picker');
            if (coursePicker) {
                coursePicker.querySelector('[data-course-label]').textContent = courseFilter || putuText('Matkul', "Course");
                coursePicker.dataset.active = String(courseFilter !== '');
                const label = putuText(`Mata kuliah: ${courseFilter || 'Semua'}. Pilih mata kuliah.`, `Course: ${courseFilter || 'All'}. Choose course.`);
                coursePicker.setAttribute('aria-label', label);
                coursePicker.title = label;
            }

            const count = one('#task-result [data-task-count]');
            if (count) count.textContent = String(visible);
            if (one('#tasks-empty')) {
                one('#tasks-empty').hidden = cards.length === 0 || visible !== 0;
            }
        };

        // Simpan langsung saat dropdown berubah, tanpa mengganti halaman.
        // Form POST biasa tetap tersedia sebagai fallback tanpa JavaScript/fetch.
        if (typeof fetch === 'function' && typeof FormData === 'function') {
            for (const card of cards) {
                const form = card.querySelector('[data-task-status-form]');
                const select = form?.querySelector('[data-task-status]');
                const save = form?.querySelector('[data-task-save]');
                const feedback = form?.querySelector('[data-task-save-feedback]');
                if (!form || !select || !save || !feedback) continue;
                save.hidden = true;
                if (select.disabled) continue;
                let saving = false;
                const report = (message, state) => {
                    feedback.textContent = message;
                    feedback.dataset.state = state;
                    feedback.hidden = false;
                    const live = one('#task-feedback');
                    if (live) live.textContent = `${card.querySelector('h2')?.textContent.trim() || 'Tugas'}: ${message}`;
                };
                const persist = async () => {
                    if (saving) return;
                    const previous = card.dataset.status;
                    const requested = select.value;
                    if (previous === requested) return;
                    const body = new FormData(form);
                    saving = true;
                    select.disabled = true;
                    form.setAttribute('aria-busy', 'true');
                    report('Menyimpan…', 'pending');
                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            body,
                            credentials: 'same-origin',
                            headers: { Accept: 'application/json' },
                        });
                        if (!response.headers.get('Content-Type')?.includes('application/json')) {
                            throw new Error(putuText('Sesi atau respons server tidak valid. Muat ulang halaman lalu coba lagi.', "Invalid session or response. Reload this page and try again."));
                        }
                        const result = await response.json();
                        if (!response.ok || result.ok !== true) {
                            throw new Error(result.message || putuText('Status gagal disimpan. Coba lagi.', "Could not save status. Try again."));
                        }
                        if (result.status !== requested || result.id_tugas !== card.dataset.taskId
                            || (result.sumber ?? 'kelas') !== (card.dataset.taskScope ?? 'kelas')) {
                            throw new Error(putuText('Respons status tidak sesuai. Muat ulang halaman untuk memeriksa progres.', "Unexpected status response. Reload to check progress."));
                        }
                        card.dataset.status = result.status;
                        select.value = result.status;
                        updateBadge(card);
                        applyFilters();
                        const active = cards.filter((item) => !isDone(item)).length;
                        for (const counter of all('[data-sidebar-task-count]')) counter.textContent = String(active);
                        feedback.hidden = true;
                        feedback.textContent = '';
                        delete feedback.dataset.state;
                        const live = one('#task-feedback');
                        if (live) live.textContent = '';

                        const archiveForm = card.querySelector('[data-task-archive-form]');
                        if (archiveForm) {
                            archiveForm.hidden = !isDone(card);
                            if (isDone(card)) {
                                archiveQueue.push(card);
                                showArchivePrompt();
                            }
                        }
                    } catch (error) {
                        select.value = previous;
                        report(error instanceof TypeError
                            ? 'Koneksi bermasalah. Status belum terkonfirmasi; coba lagi atau muat ulang.'
                            : (error.message || putuText('Status gagal disimpan. Coba lagi.', "Could not save status. Try again.")), 'error');
                    } finally {
                        saving = false;
                        select.disabled = false;
                        form.removeAttribute('aria-busy');
                    }
                };
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    void persist();
                });
                select.addEventListener('change', () => void persist());
            }
        }

        sourceButton?.addEventListener('click', () => {
            sourceFilter = sourceModes[(sourceModes.indexOf(sourceFilter) + 1) % sourceModes.length];
            applyFilters();
        });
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
            cards.sort((a, b) => {
                const timeA = deadlineTime(a);
                const timeB = deadlineTime(b);
                // Tugas tanpa deadline selalu di bawah dalam kedua urutan.
                if (!Number.isFinite(timeA)) return Number.isFinite(timeB) ? 1 : 0;
                if (!Number.isFinite(timeB)) return -1;
                return (latestFirst ? -1 : 1) * (timeA - timeB);
            });
            const list = one('#task-list');
            list?.append(...cards);
            list?.dispatchEvent(new Event('putu:sort'));
            const button = one('#task-sort');
            if (button) {
                button.querySelector('[data-sort-label]').textContent = latestFirst ? putuText('Terlama', "Latest") : putuText('Terdekat', "Earliest");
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
            sourceFilter = 'all';
            latestFirst = false;
            sortTasks();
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

        const counts = { all: tasks.length, active: 0, priority: 0, calm: 0, todo: 0, doing: 0, done: 0 };
        for (const task of tasks) {
            counts[statuses[task.id]]++;
            if (statuses[task.id] !== 'done') {
                counts.active++;
                if (daysUntil(task.deadline, today) <= 2) counts.priority++;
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

    const deadlineItems = all('[data-task-card], [data-priority-task][data-status]');
    if (deadlineItems.length > 0) {
        let timer;
        const refreshBadges = () => {
            clearTimeout(timer);
            const now = Date.now();
            const today = wibDate(now);
            // Perbarui saat deadline terlewati atau tanggal WIB berganti.
            let next = Date.parse(today) - wibOffsetMs + dayMs;
            for (const item of deadlineItems) {
                updateBadge(item, now, today);
                const deadline = deadlineTime(item);
                if (deadline >= now) next = Math.min(next, deadline + 1);
            }
            timer = setTimeout(refreshBadges, next - now);
        };
        refreshBadges();
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshBadges();
        });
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
            one('#schedule-feedback').textContent = view === 'daily' ? `Jadwal ${one(`[data-day="${selectedDay}"]`).getAttribute('aria-label')}` : putuText('Jadwal satu minggu', "Weekly schedule");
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
        if (result) result.textContent = putuText(`${visible} pengumuman`, `${visible} announcements`);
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
    const transfer = document.getElementById('anggota-transfer');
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
        if (transfer) transfer.open = false;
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
                    result.textContent = shown + putuText(' anggota', ' members');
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
            statusSalinKode.textContent = putuText('Tersalin!', "Copied!");

            setTimeout(() => {
                statusSalinKode.textContent = '';
            }, 3000);
        } catch (error) {
            statusSalinKode.textContent = putuText('Gagal menyalin. Salin kode secara manual.', "Copy failed. Copy the code manually.");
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

        finishDrag(-horizontalSwipeDirection(dx, dy));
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
    const dateFormat = new Intl.DateTimeFormat(document.documentElement.lang === 'en' ? 'en-GB' : 'id-ID', {
        weekday: 'long', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
    });
    const showPickerValue = (input) => {
        const picker = input.closest('.putu-picker');
        if (!picker) return;
        picker.querySelector('.putu-picker-value').textContent = input.type === 'date'
            ? (input.value ? dateFormat.format(new Date(input.value + 'T00:00:00Z')) : putuText('Pilih tanggal', "Choose date"))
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
        if (!fragment) throw new Error(putuText('Form tidak tersedia', "Form unavailable"));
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

(() => {
    const layout = document.querySelector(".settings-layout");
    if (layout) {
        const url = new URL(location.href);
        const legacy = {"#paket":"paket", "#detail-paket":"paket", "#gaya-pai":"pai", "#telegram-title":"notifikasi"};
        if (url.searchParams.size === 0 || (url.searchParams.size === 1 && url.searchParams.has("page"))) {
            if (legacy[url.hash]) {
                url.searchParams.set("panel", legacy[url.hash]);
                location.replace(url);
                return;
            }
        }
        const mobileHelp = layout.querySelector("#mobile-help");
        const helpButton = layout.querySelector(".mobile-help-trigger");
        function setHelpOpen(open) {
            mobileHelp.inert = !open;
            helpButton.setAttribute("aria-expanded", String(open));
        }
        helpButton.addEventListener("click", () => setHelpOpen(mobileHelp.inert));
        document.addEventListener("pointerdown", event => {
            if (!mobileHelp.inert && !mobileHelp.contains(event.target) && !helpButton.contains(event.target)) setHelpOpen(false);
        });
        document.addEventListener("focusin", event => {
            if (!mobileHelp.inert && !mobileHelp.contains(event.target) && event.target !== helpButton) setHelpOpen(false);
        });
        document.addEventListener("keydown", event => {
            if (event.key === "Escape" && !mobileHelp.inert) {
                setHelpOpen(false);
                helpButton.focus();
            }
        });
        mobileHelp.addEventListener("click", event => {
            if (event.target.closest("a")) setHelpOpen(false);
        });
        const close = layout.querySelector("[data-settings-close]");
        try {
            const previous = new URL(sessionStorage.getItem("putu-workspace"));
            if (close && previous.origin === location.origin) close.href = previous.href;
        } catch {}
    } else if (document.querySelector(".more-trigger")) {
        try { sessionStorage.setItem("putu-workspace", location.href); } catch {}
    }
    document.addEventListener("keydown", event => {
        const help = document.querySelector(".settings-help[open]");
        if (event.key !== "Escape" || !help) return;
        event.preventDefault();
        help.open = false;
        help.querySelector("summary").focus();
    });
    const menu = document.getElementById("workspace-more");
    menu?.addEventListener("toggle", event => {
        if (event.newState === "closed") menu.querySelector(".settings-help").open = false;
    });

    function openOnHover(trigger, panel, isOpen, setOpen) {
        let timer;
        let openedByHover = false;
        const cancel = () => clearTimeout(timer);

        trigger.addEventListener("pointerenter", (event) => {
            if (event.pointerType !== "mouse") return;
            cancel();
            if (!isOpen()) {
                setOpen(true);
                openedByHover = true;
            }
        });
        panel.addEventListener("pointerenter", cancel);
        for (const element of [trigger, panel]) {
            element.addEventListener("pointerleave", (event) => {
                if (event.pointerType !== "mouse" || !openedByHover) return;
                if (trigger.contains(event.relatedTarget) || panel.contains(event.relatedTarget)) return;

                cancel();
                timer = setTimeout(() => {
                    const focused = document.activeElement;
                    if (trigger.matches(":hover") || panel.matches(":hover") ||
                        trigger.contains(focused) || panel.contains(focused)) return;
                    openedByHover = false;
                    if (isOpen()) setOpen(false);
                }, 200);
            });
        }

        trigger.addEventListener("click", (event) => {
            if (event.detail > 0 && openedByHover && isOpen()) {
                // Klik pada menu yang sudah terbuka menjaganya tetap terbuka.
                event.preventDefault();
                cancel();
            }
            openedByHover = false;
        });
    }

    const more = document.querySelector(".more-trigger");
    if (more && typeof menu?.showPopover === "function") {
        openOnHover(more, menu, () => menu.matches(":popover-open"), (open) => {
            if (open) menu.showPopover();
            else menu.hidePopover();
        });
    }
    for (const help of document.querySelectorAll("#workspace-more .settings-help")) {
        openOnHover(help.querySelector("summary"), help.querySelector(".help-links"),
            () => help.open, (open) => { help.open = open; });
    }
})();

(() => {
    const guide = document.getElementById('putu-guide');
    const main = document.getElementById('konten');
    if (!guide || !main) return;

    const intro = document.getElementById('putu-guide-intro');
    const views = [...guide.querySelectorAll('[data-guide-view]')];
    const steps = [...guide.querySelectorAll('[data-guide-step]')];
    const progress = guide.querySelector('[data-guide-progress]');
    const meter = guide.querySelector('[data-guide-meter]');
    const previous = guide.querySelector('[data-guide-previous]');
    const next = guide.querySelector('[data-guide-next]');
    const finish = guide.querySelector('[data-guide-action="finish"]');
    const exercise = guide.querySelector('[data-guide-exercise]');
    const exampleCard = guide.querySelector('[data-guide-card]');
    const status = guide.querySelector('[data-guide-sample-status]');
    const archive = guide.querySelector('[data-guide-action="archive"]');
    const reset = guide.querySelector('[data-guide-action="reset"]');
    const feedback = guide.querySelector('[data-guide-exercise-feedback]');
    const key = guide.dataset.guideKey;
    const layout = document.createElement('div');
    layout.className = 'putu-guide-layout';
    let highlighted = null;
    let archived = false;

    function remember() {
        try { localStorage.setItem(key, 'seen'); } catch {}
    }

    function setHighlight(selector) {
        highlighted?.classList.remove('putu-guide-highlight');
        highlighted = selector
            ? [...main.querySelectorAll(selector)].find((element) => {
                const { width, height } = element.getBoundingClientRect();
                return width > 0 && height > 0;
            })
            : null;
        highlighted?.classList.add('putu-guide-highlight');
    }

    function show(view) {
        for (const section of views) section.hidden = section.dataset.guideView !== view;
        if (!layout.isConnected) {
            main.before(layout);
            layout.append(guide, main);
        }
        guide.hidden = false;
    }

    function clearStepUrl() {
        const current = new URL(location.href);
        if (!current.searchParams.has('panduan')) return;
        current.searchParams.delete('panduan');
        history.replaceState(history.state, '', current);
    }

    function close() {
        setHighlight(null);
        guide.hidden = true;
        if (layout.isConnected) {
            const restoreFocus = guide.contains(document.activeElement);
            layout.before(main, guide);
            layout.remove();
            if (restoreFocus) {
                const heading = main.querySelector('h1');
                if (heading) {
                    if (!heading.hasAttribute('tabindex')) heading.tabIndex = -1;
                    heading.focus({ preventScroll: true });
                }
            }
        }
    }

    function updateExercise() {
        archive.disabled = status.value !== 'done' || archived;
        exampleCard.hidden = archived;
        reset.hidden = !archived;
        feedback.textContent = archived ? exercise.dataset.guideArchived
            : status.value === 'done' ? exercise.dataset.guideReady : exercise.dataset.guideInitial;
    }

    function showCurrentStep() {
        const current = new URL(location.href);
        const step = steps.find((item) => item.dataset.guideStep === current.searchParams.get('panduan'));
        const matchesPage = (url) => url && new URL(url, document.baseURI).pathname === current.pathname;
        const secondary = step && matchesPage(step.dataset.guideSecondaryUrl);
        if (!step || (!secondary && !matchesPage(step.dataset.guideUrl))) {
            close();
            return false;
        }

        const index = steps.indexOf(step);
        for (const item of steps) item.hidden = item !== step;
        for (const item of step.querySelectorAll('[data-guide-primary]')) item.hidden = Boolean(secondary);
        for (const item of step.querySelectorAll('[data-guide-secondary]')) item.hidden = !secondary;
        exercise.hidden = secondary || !step.hasAttribute('data-guide-practice');
        progress.textContent = step.dataset.guideProgressLabel;
        meter.value = index + 1;
        previous.hidden = index === 0;
        next.hidden = index === steps.length - 1;
        finish.hidden = !next.hidden;
        if (!previous.hidden) previous.href = steps[index - 1].dataset.guideUrl;
        if (!next.hidden) next.href = steps[index + 1].dataset.guideUrl;

        remember();
        show('steps');
        setHighlight(secondary ? step.dataset.guideSecondaryTarget : step.dataset.guideTarget);
        step.querySelector('h3').focus({ preventScroll: true });
        return true;
    }

    function openTopics() {
        remember();
        clearStepUrl();
        setHighlight(null);
        show('topics');
        guide.querySelector('[data-guide-view="topics"] h3').focus({ preventScroll: true });
        guide.scrollIntoView({ block: 'nearest' });
    }

    function samePage(target) {
        const current = new URL(location.href);
        if (target.origin !== current.origin || target.pathname !== current.pathname) return false;

        const search = (url) => {
            const params = new URLSearchParams(url.search);
            params.delete('panduan');
            params.sort();
            return params.toString();
        };
        return search(target) === search(current);
    }

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey ||
            event.shiftKey || event.altKey) return;
        const guideLink = event.target.closest('[data-guide-link]');
        if (guideLink) {
            event.preventDefault();
            guideLink.closest('[popover]')?.hidePopover?.();
            openTopics();
            return;
        }
        const link = event.target.closest('a[data-guide-jump][href]');
        if (!link) return;
        remember();
        if (intro?.open) intro.close();

        const destination = new URL(link.href);
        if (!samePage(destination)) return;
        event.preventDefault();
        if (destination.href !== location.href) history.pushState(history.state, '', destination);
        showCurrentStep();
    });

    guide.addEventListener('click', (event) => {
        switch (event.target.closest('[data-guide-action]')?.dataset.guideAction) {
            case 'close':
            case 'finish': clearStepUrl(); close(); break;
            case 'topics': openTopics(); break;
            case 'archive':
                if (!archive.disabled) {
                    const toggle = exampleCard.querySelector('[data-swipe-toggle][aria-expanded="true"]');
                    toggle?.click();
                    archived = true;
                    updateExercise();
                    reset.focus({ preventScroll: true });
                }
                break;
            case 'reset':
                status.value = 'todo';
                archived = false;
                updateExercise();
                status.focus({ preventScroll: true });
                break;
        }
    });
    status.addEventListener('change', updateExercise);
    intro?.addEventListener('close', remember);
    window.addEventListener('popstate', showCurrentStep);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) showCurrentStep();
    });

    if (!showCurrentStep() && intro?.showModal) {
        let seen = false;
        try { seen = localStorage.getItem(key) === 'seen'; } catch {}
        if (!seen) intro.showModal();
    }
})();

(() => {
    const header = document.querySelector("[data-settings-scroll-header]");
    if (header) {
        const update = () => header.toggleAttribute("data-scrolled", scrollY > 2);
        addEventListener("scroll", update, { passive: true });
        addEventListener("pageshow", update);
        update();
    }

    const scope = document.querySelector("[data-pin-scope]");
    const list = scope?.querySelector("#task-list, #news-list");
    if (!list) return;
    const cards = [...list.querySelectorAll("[data-pin-key]")];
    let sorted = cards;
    const placePins = () => {
        const firstCard = list.querySelector("[data-pin-key]");
        if (!firstCard) return;
        const marker = document.createComment("");
        firstCard.before(marker);
        marker.after(...sorted.filter(card => pins.has(card.dataset.pinKey)), ...sorted.filter(card => !pins.has(card.dataset.pinKey)));
        marker.remove();
    };
    const storageKey = "putu-pins:" + scope.dataset.pinScope;
    let pins = new Set();
    try {
        const stored = JSON.parse(localStorage.getItem(storageKey));
        if (Array.isArray(stored)) pins = new Set(stored.filter(key => typeof key === "string"));
    } catch {}

    list.addEventListener("putu:sort", () => {
        sorted = [...list.querySelectorAll("[data-pin-key]")];
        placePins();
    });
    for (const card of cards) {
        const button = card.querySelector("[data-pin-toggle]");
        const key = card.dataset.pinKey;
        const update = () => {
            const pinned = pins.has(key);
            card.toggleAttribute("data-pinned", pinned);
            button.setAttribute("aria-pressed", String(pinned));
            button.querySelector("span").textContent = pinned ? putuText("Lepas sematan", "Unpin") : putuText("Sematkan", "Pin");
        };
        button.hidden = false;
        update();
        button.addEventListener("click", () => {
            if (pins.has(key)) pins.delete(key);
            else pins.add(key);
            try { localStorage.setItem(storageKey, JSON.stringify([...pins])); } catch {}
            update();
            placePins();
            button.focus({ preventScroll: true });
        });
    }
    placePins();
})();

(() => {
    const report = document.getElementById('bug-report');
    if (!report?.showModal) return;
    document.addEventListener('click', event => {
        const link = event.target.closest?.('[data-bug-report]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        document.getElementById('workspace-more')?.hidePopover?.();
        report.showModal();
    });
    report.querySelector('[data-bug-form]').addEventListener('submit', event => {
        event.preventDefault();
        const fields = new FormData(event.currentTarget);
        const steps = fields.get('steps').trim();
        const details = fields.get('details').trim();
        if (!steps || !details) {
            const field = event.currentTarget.elements[steps ? 'details' : 'steps'];
            field.setCustomValidity(putuText('Isi bagian ini.', 'Fill in this field.'));
            field.addEventListener('input', () => field.setCustomValidity(''), { once: true });
            field.reportValidity();
            return;
        }
        const body = [
            putuText('Jenis masalah', 'Issue type') + ': ' + fields.get('category'),
            '', putuText('Langkah', 'Steps'), steps,
            '', putuText('Hasil dan harapan', 'Actual and expected result'), details,
        ].join('\n');
        location.href = 'mailto:business@juanrouter.com?subject=PUTU%20bug&body=' + encodeURIComponent(body);
    });
})();

(() => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const numbers = [...document.querySelectorAll('[data-dashboard] [data-count], [data-dashboard] [data-progress-percent]')];
    const values = numbers.map(node => node.textContent.trim());
    if (!numbers.length) return;
    const start = performance.now();
    function count(now) {
        const progress = Math.min(1, (now - start) / 420);
        for (const [index, node] of numbers.entries()) {
            const value = values[index];
            if (/^\d+%?$/.test(value)) {
                node.textContent = progress === 1 ? value : Math.round(parseInt(value, 10) * (1 - (1 - progress) ** 3)) + (value.endsWith('%') ? '%' : '');
            }
        }
        if (progress < 1) requestAnimationFrame(count);
    }
    count(start);
})();

document.querySelector('.support-index')?.addEventListener('click', event => {
    const anchor = event.target.closest('a[href^="#section-"]');
    if (!anchor) return;
    const destination = document.getElementById(anchor.hash.slice(1));
    if (destination instanceof HTMLDetailsElement) destination.open = true;
});
