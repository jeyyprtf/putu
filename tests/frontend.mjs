// Node 22+. Start PHP on :8000 and headless Chrome with --remote-debugging-port=9334.
import assert from 'node:assert/strict';
const base = process.env.BASE_URL || 'http://127.0.0.1:8000';
const cdp = process.env.CDP_URL || 'http://127.0.0.1:9334';
const tab = await (await fetch(`${cdp}/json/new?about:blank`, { method: 'PUT' })).json();
const socket = new WebSocket(tab.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
let id = 0;
const pending = new Map();
const exceptions = [];
socket.onmessage = (event) => {
    const message = JSON.parse(event.data);
    if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params);
    if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
};
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const key = ++id;
    const timer = setTimeout(() => { pending.delete(key); reject(new Error(`Timeout: ${method}`)); }, 20000);
    pending.set(key, (message) => { clearTimeout(timer); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result); });
    socket.send(JSON.stringify({ id: key, method, params }));
});
const evaluate = async (expression) => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    assert.equal(result.exceptionDetails, undefined, JSON.stringify(result.exceptionDetails));
    return result.result.value;
};
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const navigate = async (page, legacy = false) => {
    const [name, ...query] = page.split('&');
    const path = legacy ? '/index.php?page=' + page : name ? '/app/pages/' + name + '.php' + (query.length ? '?' + query.join('&') : '') : '/index.php';
    await send('Page.navigate', { url: base + path });
    for (let count = 0; count < 100; count++) {
        await wait(100);
        if (await evaluate('document.readyState === "complete" && !!document.title && getComputedStyle(document.body).backgroundColor !== "rgba(0, 0, 0, 0)"')) return;
    }
    throw new Error('Page not ready: ' + page);
};
const visibleCount = (selector) => evaluate(`[...document.querySelectorAll(${JSON.stringify(selector)})].filter(e => !e.hidden).length`);
const click = (selector) => evaluate(`(() => { const element = document.querySelector(${JSON.stringify(selector)}); element.focus(); element.click(); })()`);
const change = (selector, value) => evaluate(`(() => { const e = document.querySelector(${JSON.stringify(selector)}); e.value = ${JSON.stringify(value)}; e.dispatchEvent(new Event('change', {bubbles:true})); })()`);
const chooseCourse = async (course) => {
    await click('#course-picker');
    assert.equal(await evaluate('document.querySelector("#course-drawer").open'), true);
    await click(`[data-course-filter=${JSON.stringify(course)}]`);
    assert.equal(await evaluate('document.querySelector("#course-drawer").open'), false);
    assert.equal(await evaluate('document.activeElement.id'), 'course-picker');
};
const dashboardCounts = () => evaluate('[...document.querySelector("[data-count=calm]").closest("section").querySelectorAll("[data-count]")].map(node => node.textContent)');
try {
    await send('Page.enable'); await send('Runtime.enable');
    await navigate('tugas');
    await evaluate('sessionStorage.clear()'); await navigate('tugas');
    assert.equal(await visibleCount('[data-task-card]'), 6);
    assert.equal(await evaluate('document.querySelector("#task-result").textContent'), '6 tugas');
    assert.equal(await evaluate('document.querySelector("footer")'), null);
    await click('#course-picker');
    assert.equal(await evaluate('document.querySelector("#course-picker").getAttribute("aria-expanded")'), 'true');
    assert.equal(await evaluate('getComputedStyle(document.documentElement).overflow'), 'hidden');
    await click('#course-drawer form button');
    await wait(50);
    assert.equal(await evaluate('document.querySelector("#course-picker").getAttribute("aria-expanded")'), 'false');
    assert.equal(await evaluate('document.activeElement.id'), 'course-picker');
    await click('#course-picker');
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await wait(50);
    assert.equal(await evaluate('document.querySelector("#course-drawer").open'), false, 'Escape dismisses the drawer');
    await click('#course-picker');
    await wait(250);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: 1, y: 200, button: 'left', clickCount: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: 1, y: 200, button: 'left', clickCount: 1 });
    assert.equal(await evaluate('document.querySelector("#course-drawer").open'), false, 'Backdrop dismisses the drawer');
    await click('#status-filter');
    assert.equal(await visibleCount('[data-task-card]'), 5);
    assert.equal(await evaluate('document.querySelector("[data-task-id=stack]").hidden'), false, 'Ongoing tasks are unfinished');
    await click('#status-filter');
    assert.equal(await visibleCount('[data-task-card]'), 1);
    await click('#status-filter');
    assert.equal(await visibleCount('[data-task-card]'), 6);
    await change('[data-task-id="normalisasi"] [data-task-status]', 'done');
    await click('#status-filter');
    assert.equal(await visibleCount('[data-task-card]'), 4);
    await click('#status-filter');
    assert.equal(await visibleCount('[data-task-card]'), 2);
    await chooseCourse('Sistem Operasi');
    assert.equal(await visibleCount('[data-task-card]'), 0);
    assert.equal(await evaluate('document.querySelector("#tasks-empty").hidden'), false);
    await click('[data-reset-filters]');
    assert.equal(await evaluate('document.querySelector("#status-filter").dataset.status'), 'all');
    assert.equal(await evaluate('document.querySelector("[data-course-filter][aria-pressed=true]").dataset.courseFilter'), '');
    assert.equal(await visibleCount('[data-task-card]'), 6);
    await chooseCourse('Basis Data');
    assert.equal(await visibleCount('[data-task-card]'), 2);
    assert.equal(await evaluate('document.querySelector("[data-course-label]").textContent'), 'Basis Data');
    await chooseCourse('');
    const deadlines = () => evaluate('[...document.querySelectorAll("[data-task-card]")].map(card => card.dataset.deadline)');
    const nearestFirst = await deadlines();
    assert.deepEqual(nearestFirst, [...nearestFirst].sort());
    await click('#task-sort');
    assert.deepEqual(await deadlines(), [...nearestFirst].reverse());
    await click('#task-sort');
    assert.deepEqual(await deadlines(), nearestFirst);
    await click('[data-task-id="stack"] summary');
    assert.equal(await evaluate('document.querySelector("[data-task-id=stack] details").open'), true);
    await navigate('dashboard');
    assert.equal(await evaluate('document.querySelector("[data-progress-percent]").textContent'), '33%');
    assert.deepEqual(await dashboardCounts(), ['4', '1', '3']);
    assert.deepEqual(await evaluate('[...document.querySelectorAll("main h2")].map(node => node.textContent)'), ['Progres tugas', 'Total tugas', 'Jadwal hari ini', 'Agenda hari ini', 'Deadline terdekat']);
    assert.equal(await evaluate('document.querySelector("footer")'), null);
    assert.deepEqual(await evaluate('[...document.querySelectorAll("[data-priority-task]:not([hidden])")].map(row => row.dataset.priorityTask)'), ['stack', 'checkout', 'matriks']);
    assert.equal(await evaluate('Number(document.querySelector("[data-today-class-count]").textContent) === document.querySelectorAll("[data-today-class]").length'), true);
    const savedProgress = await evaluate('sessionStorage.getItem(`putu-preview:${document.querySelector("#task-data").dataset.storagePath}:${document.querySelector("#task-data").dataset.today}`)');
    await evaluate('(() => { const data = document.querySelector("#task-data"); sessionStorage.setItem(`putu-preview:${data.dataset.storagePath}:${data.dataset.today}`, JSON.stringify(Object.fromEntries(JSON.parse(data.textContent).map(task => [task.id, "done"])))); })()');
    await navigate('dashboard');
    assert.equal(await evaluate('document.querySelector("[data-progress-percent]").textContent'), '100%');
    assert.deepEqual(await dashboardCounts(), ['0', '0', '0']);
    assert.equal(await visibleCount('[data-priority-task]'), 0);
    assert.equal(await evaluate('document.querySelector("#priorities-empty").hidden'), false);
    await evaluate(`(() => { const data = document.querySelector('#task-data'); sessionStorage.setItem(\`putu-preview:\${data.dataset.storagePath}:\${data.dataset.today}\`, ${JSON.stringify(savedProgress)}); })()`);
    await navigate('dashboard', true);
    assert.equal(await evaluate('document.querySelector("[data-progress-percent]").textContent'), '33%');
    await navigate('tugas&status=done');
    assert.equal(await evaluate('document.querySelector("#status-filter").dataset.status'), 'done');
    assert.equal(await visibleCount('[data-task-card]'), 2);
    await change('[data-task-id="erd"] [data-task-status]', 'todo');
    assert.equal(await evaluate('document.querySelector("[data-task-id=erd] [data-deadline-badge]").textContent'), 'Terlambat');
    assert.equal(await visibleCount('[data-task-card]'), 1);
    await navigate('dashboard');
    assert.deepEqual(await dashboardCounts(), ['5', '2', '3']);
    assert.deepEqual(await evaluate('[...document.querySelectorAll("[data-priority-task]:not([hidden])")].map(row => row.dataset.priorityTask)'), ['erd', 'stack', 'checkout']);
    assert.equal(await evaluate('document.querySelector("[data-priority-task=erd] [data-deadline-badge]").textContent'), 'Terlambat');
    for (const status of ['todo', 'doing', 'unfinished']) {
        await navigate(`tugas&status=${status}`);
        assert.equal(await evaluate('document.querySelector("#status-filter").dataset.status'), 'unfinished');
        assert.equal(await visibleCount('[data-task-card]'), 5);
    }
    await navigate('tugas&status=invalid');
    assert.equal(await visibleCount('[data-task-card]'), 6);
    await navigate('jadwal');
    assert.equal(await visibleCount('[data-schedule-day]'), 1);
    await click('[data-day="6"]');
    assert.equal(await evaluate('document.getElementById("day-6").closest("section").hidden'), false);
    await click('[data-schedule-view="weekly"]');
    assert.equal(await visibleCount('[data-schedule-day]'), 7);
    await navigate('pengumuman');
    assert.deepEqual(await evaluate('[...document.querySelectorAll("[data-news-filter]")].map(button => button.dataset.newsFilter)'), ['Semua', 'Penting']);
    assert.equal(await evaluate('document.querySelector("footer")'), null);
    assert.equal(await evaluate('document.body.innerText.includes("Stay in the loop") || document.body.innerText.includes("Informasi penting punya tempatnya sendiri.")'), false);
    await click('[data-news-filter="Penting"]');
    assert.equal(await visibleCount('[data-news-card]'), 1);
    await click('[data-news-card]:not([hidden]) summary');
    assert.equal(await evaluate('document.querySelector("[data-news-card]:not([hidden]) details").open'), true);
    await click('[data-news-filter="Semua"]');
    assert.equal(await visibleCount('[data-news-card]'), 3);
    await navigate('login');
    await click('[data-password-toggle]');
    assert.equal(await evaluate('document.querySelector("#password").type'), 'text');
    await evaluate('document.querySelector("#email").value="test@example.com"; document.querySelector("#password").value="examplepassword"; document.querySelector("form").requestSubmit()');
    assert.equal(await evaluate('document.querySelector("#auth-feedback").hidden'), false);
    await navigate('register');
    await evaluate('document.querySelector("#password").value="short"; document.querySelector("#password").dispatchEvent(new Event("input",{bubbles:true}))');
    assert.equal(await evaluate('document.querySelector("#password").minLength'), 8);
    await navigate('dashboard');
    await click('header a[aria-label="Buka profil dan pengaturan"]');
    await wait(300);
    assert.equal(await evaluate('document.querySelector("#profile-form").method'), 'post');
    assert.equal(await evaluate('document.querySelector("#profile-name").name'), 'name');
    assert.equal(await evaluate('document.querySelector("#profile-email").name'), 'email');
    assert.equal(await evaluate('document.querySelector("#profile-save").disabled'), true);
    assert.equal(await evaluate('document.querySelector("#preview-title")'), null);
    await change('#profile-name', 'Batal');
    await click('#profile-form [type=reset]');
    assert.equal(await evaluate('document.querySelector("#profile-name").value'), 'Juan');
    await navigate('pengaturan', true);
    assert.equal(await evaluate('document.querySelector("#profile-email").value'), 'juan@example.com');
    for (const page of ['', 'login', 'register', 'gabung', 'dashboard', 'tugas', 'jadwal', 'pengumuman', 'pengaturan', 'not-found']) {
        await navigate(page);
        for (const width of [320, 390, 768, 1024, 1440]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 768 });
            await wait(80);
            assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `${page} overflow at ${width}px`);
            if (['dashboard', 'tugas', 'jadwal', 'pengumuman', 'pengaturan'].includes(page)) {
                assert.equal(await evaluate('getComputedStyle(document.querySelector(".dock")).display !== "none"'), width < 1024, `Mobile dock breakpoint at ${width}px`);
                assert.equal(await evaluate('getComputedStyle(document.querySelector("aside")).display !== "none"'), width >= 1024, `Sidebar breakpoint at ${width}px`);
                if (width < 1024) {
                    assert.equal(await evaluate('document.querySelector(".dock details summary").getBoundingClientRect().height >= 44'), true, 'Mobile menu keeps a 44px touch target');
                }
            }
            if (page === 'tugas') {
                await chooseCourse('Algoritma & Struktur Data');
                assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, 'Long course names fit the toolbar');
                assert.equal(await evaluate('[...document.querySelectorAll("#status-filter, #task-sort, #course-picker")].every(button => button.offsetHeight >= 44 && button.offsetWidth >= 44)'), true, 'Toolbar touch targets stay at least 44px');
                assert.equal(await evaluate('(() => { const row = document.querySelector("#task-controls"); const controls = [...row.querySelectorAll("button, select")]; const top = controls[0].getBoundingClientRect().top; return row.scrollWidth <= row.clientWidth && controls.every(control => Math.abs(control.getBoundingClientRect().top - top) < 1); })()'), true, `All filters fit in one row at ${width}px`);
                await click('#course-picker');
                await wait(250);
                assert.equal(await evaluate('(() => { const panel = document.querySelector("#course-drawer"); const rect = panel.getBoundingClientRect(); return Math.abs(rect.right - innerWidth) < 1 && rect.top === 0 && rect.height === innerHeight && panel.scrollWidth <= panel.clientWidth; })()'), true, `Drawer fits right edge at ${width}px`);
                assert.equal(await evaluate('[...document.querySelectorAll("[data-course-filter]")].every(button => button.offsetHeight >= 44)'), true, 'Course touch targets stay at least 44px');
                await click('#course-drawer form button');
            }
        }
    }
    const appScript = await (await fetch(base + '/public/assets/js/app.js')).text();
    const emptyDashboard = '<script id="task-data" type="application/json" data-today="2026-10-26" data-storage-path="/empty">[]</script><section><span data-count="active"></span><span data-count="priority"></span><span data-count="calm"></span></section><span data-progress-percent></span><progress data-progress max="1"></progress><p id="priorities-empty" hidden></p>';
    await evaluate(`document.querySelector('#task-data')?.remove(); document.body.innerHTML = ${JSON.stringify(emptyDashboard)}`);
    await evaluate(appScript);
    assert.deepEqual(await dashboardCounts(), ['0', '0', '0']);
    assert.equal(await evaluate('document.querySelector("[data-progress-percent]").textContent'), '0%');
    assert.equal(await evaluate('document.querySelector("#priorities-empty").hidden'), false);
    assert.deepEqual(exceptions, [], 'Browser JavaScript errors');
    console.log('PASS: filters, sorting, details, preview progress, schedule, auth, profile form/navigation, and 40 viewport checks.');
} finally {
    await send('Page.close').catch(() => {});
    socket.close();
}
