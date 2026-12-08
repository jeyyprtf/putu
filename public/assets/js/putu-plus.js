(() => {
    const dialog = document.querySelector('#plus-dialog');
    const opener = document.querySelector('#plus-open');
    if (!dialog || !opener) return;

    const options = dialog.querySelector('#plus-options');
    const confirm = dialog.querySelector('#plus-confirm');
    const next = dialog.querySelector('#plus-continue');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

    function showOptions() {
        options.hidden = false;
        if (confirm) confirm.hidden = true;
    }

    function closeDialog() {
        if (dialog.hasAttribute('data-closing')) return;
        if (reducedMotion.matches) {
            dialog.close();
            return;
        }

        dialog.setAttribute('data-closing', '');
        const transition = dialog.getAnimations().find(animation => animation.animationName === 'plus-exit');
        if (transition) {
            transition.finished.catch(() => {}).then(() => dialog.close());
        } else {
            dialog.close();
        }
    }

    opener.addEventListener('click', () => {
        if (dialog.open) return;
        showOptions();
        dialog.querySelector('[name="plus-period"][value="6"]').checked = true;
        dialog.showModal();
        dialog.querySelector('#plus-title').focus();
    });

    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeDialog();
    });
    dialog.querySelector('form[method="dialog"]').addEventListener('submit', event => {
        event.preventDefault();
        closeDialog();
    });
    dialog.addEventListener('close', () => {
        dialog.removeAttribute('data-closing');
        opener.focus({ preventScroll: true });
    });

    if (!confirm || !next) return;

    next.addEventListener('click', () => {
        const selected = options.querySelector('[name="plus-period"]:checked');
        if (!selected) return;
        confirm.elements.months.value = selected.value;
        const total = confirm.querySelector('#plus-total');
        total.textContent = selected.dataset.amount + ' untuk ' + selected.value + ' bulan';
        options.hidden = true;
        confirm.hidden = false;
        total.focus();
    });
    confirm.querySelector('#plus-back').addEventListener('click', () => {
        showOptions();
        next.focus();
    });
    const history = document.querySelector('#midtrans-history');
    if (!history) return;

    const message = history.querySelector('#midtrans-message');
    const checkoutMessage = confirm.querySelector('#plus-checkout-message');

    async function request(data) {
        const response = await fetch(confirm.action, { method: 'POST', body: data });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !result.id) {
            throw new Error(result.message || 'Sesi pembayaran tidak tersedia. Muat ulang halaman.');
        }
        return result;
    }

    async function getStatus(id) {
        const data = new FormData(confirm);
        data.set('aksi', 'midtrans_status');
        data.set('order_id', id);
        return request(data);
    }

    async function reconcile(id, retry = false) {
        for (let attempt = 0; attempt < (retry ? 3 : 1); attempt++) {
            if (attempt) await new Promise(resolve => setTimeout(resolve, 1500));
            const order = await getStatus(id);
            if (order.status === 'paid') {
                message.textContent = 'Pembayaran terverifikasi. Putu Plus aktif!';
                if (!reducedMotion.matches) {
                    await message.animate([{ opacity: 0.45 }, { opacity: 1 }], 350).finished;
                }
                const target = new URL(history.dataset.success, location.href);
                if (target.pathname === location.pathname && target.search === location.search) {
                    location.hash = target.hash;
                    location.reload();
                } else {
                    location.assign(target);
                }
                return;
            }
            if (!['creating', 'pending'].includes(order.status) || !retry || attempt === 2) {
                message.textContent = order.label;
                const target = new URL(history.dataset.finish, location.href);
                if (target.pathname === location.pathname && target.search === location.search) location.reload();
                else location.assign(target);
                return;
            }
        }
    }

    function showHistory() {
        history.closest('details').open = true;
        message.focus();
    }

    function pay(order) {
        if (!window.snap?.pay) throw new Error('Snap belum dimuat. Muat ulang halaman.');
        if (!order.token) throw new Error(order.label);
        if (dialog.open) dialog.close();
        let handled = false;
        const done = (retry, text) => {
            if (handled) return;
            handled = true;
            showHistory();
            message.textContent = text;
            reconcile(order.id, retry).catch(error => { message.textContent = error.message; });
        };
        window.snap.pay(order.token, {
            onSuccess: () => done(true, 'Memverifikasi pembayaran…'),
            onPending: () => done(false, 'Memeriksa pembayaran…'),
            onError: () => done(false, 'Pembayaran belum selesai. Memeriksa status…'),
            onClose: () => done(false, 'Popup ditutup. Memeriksa status…'),
        });
    }

    confirm.addEventListener('submit', async event => {
        event.preventDefault();
        const button = event.submitter || confirm.querySelector('[type="submit"]');
        if (button.disabled) return;
        button.disabled = true;
        checkoutMessage.hidden = false;
        checkoutMessage.textContent = 'Menyiapkan pembayaran…';
        try {
            pay(await request(new FormData(confirm)));
            checkoutMessage.hidden = true;
        } catch (error) {
            checkoutMessage.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    history.addEventListener('click', async event => {
        const button = event.target.closest('[data-pay-order], [data-check-order]');
        if (!button || button.disabled) return;
        button.disabled = true;
        message.textContent = 'Memeriksa pembayaran…';
        try {
            if (button.dataset.payOrder) {
                const order = await getStatus(button.dataset.payOrder);
                if (order.token) pay(order);
                else await reconcile(order.id);
            } else {
                await reconcile(button.dataset.checkOrder);
            }
        } catch (error) {
            message.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    if (/^PUTU-SB-[a-f0-9]{32}$/.test(history.dataset.returnOrder)) {
        message.textContent = 'Memverifikasi pembayaran…';
        reconcile(history.dataset.returnOrder, true).catch(error => { message.textContent = error.message; });
    }
})();
