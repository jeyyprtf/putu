(() => {
    const dialog = document.querySelector('#plus-dialog');
    const opener = document.querySelector('#plus-open');

    const options = dialog?.querySelector('#plus-options');
    const confirm = dialog?.querySelector('#plus-confirm');
    const next = dialog?.querySelector('#plus-continue');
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

    if (dialog && opener) {
        opener.addEventListener('click', () => {
            if (dialog.open) return;
            showOptions();
            dialog.querySelector('[name="plus-period"][value="6"]').checked = true;
            dialog.showModal();
            dialog.querySelector('#plus-title').focus();
        });

        const entry = new URL(location.href);
        if (entry.searchParams.get('upgrade') === '1') {
            entry.searchParams.delete('upgrade');
            window.history.replaceState(window.history.state, '', entry);
            opener.click();
        }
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
    }

    if (confirm && next) {
        next.addEventListener('click', () => {
            const selected = options.querySelector('[name="plus-period"]:checked');
            if (!selected) return;
            confirm.elements.months.value = selected.value;
            const total = confirm.querySelector('#plus-total');
            total.textContent = selected.dataset.amount + putuText(' untuk ', ' for ') + selected.value + putuText(' bulan', ' months');
            options.hidden = true;
            confirm.hidden = false;
            total.focus();
        });
        confirm.querySelector('#plus-back').addEventListener('click', () => {
            showOptions();
            next.focus();
        });
    }

    const history = document.querySelector('#midtrans-history');
    if (!history) return;

    const message = history.querySelector('#midtrans-message');
    const currentActions = history.querySelector('#midtrans-current-actions');
    const currentCheck = history.querySelector('#midtrans-current-check');
    const currentSwitch = currentActions.querySelector('[data-switch-order]');
    const currentCancel = currentActions.querySelector('[data-cancel-order]');
    const statusForm = history.querySelector('#midtrans-status-form');
    const checkoutMessage = confirm?.querySelector('#plus-checkout-message');

    async function request(data) {
        const response = await fetch(statusForm.action, { method: 'POST', body: data });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !result.id) {
            throw new Error(result.message || putuText('Sesi pembayaran tidak tersedia. Muat ulang halaman.', "Payment session unavailable. Reload this page."));
        }
        return result;
    }

    async function orderAction(id, action = 'midtrans_status') {
        const data = new FormData(statusForm);
        data.set('order_id', id);
        data.set('aksi', action);
        return request(data);
    }

    let inFlightOrder;
    let cancelling = false;

    function refreshPage(url) {
        const target = new URL(url, location.href);
        if (target.pathname === location.pathname && target.search === location.search) {
            location.hash = target.hash;
            location.reload();
        } else {
            location.replace(target);
        }
    }

    async function reconcile(id, waitForSettlement = false) {
        if (inFlightOrder || cancelling) return;
        inFlightOrder = id;
        currentCheck.dataset.checkOrder = id;
        currentSwitch.dataset.switchOrder = id;
        currentCancel.dataset.cancelOrder = id;
        currentCheck.disabled = true;
        const delays = waitForSettlement ? [0, 1500, 3000, 5000, 8000] : [0];
        try {
            for (const delay of delays) {
                if (delay) await new Promise(resolve => setTimeout(resolve, delay));
                if (cancelling) return;
                let order;
                try {
                    order = await orderAction(id);
                } catch (error) {
                    currentActions.hidden = pendingOrder === id;
                    message.textContent = error.message;
                    continue;
                }
                if (cancelling) return;
                if (order.status === 'paid') {
                    currentActions.hidden = true;
                    message.textContent = putuText('Pembayaran terverifikasi. Memuat masa aktif Plus…', "Payment verified. Loading your Plus subscription…");
                    refreshPage(history.dataset.success);
                    return;
                }
                if (!['creating', 'pending'].includes(order.status)) {
                    currentActions.hidden = true;
                    if (history.dataset.returnOrder || pendingOrder === id) refreshPage(history.dataset.finish);
                    else message.textContent = order.label;
                    return;
                }
                const expiry = order.deadline
                    ? `${order.deadline_label} ${order.deadline}.`
                    : putuText('Lihat batas waktu di Snap.', "View the deadline in Snap.");
                const rowDeadline = history.querySelector(`[data-deadline-order="${id}"]`);
                if (rowDeadline) rowDeadline.textContent = expiry;
                currentActions.hidden = pendingOrder === id;
                currentCancel.hidden = currentSwitch.hidden = order.status === 'creating';
                message.textContent = rowDeadline ? putuText('Menunggu konfirmasi Midtrans.', "Awaiting confirmation from Midtrans.") : putuText('Menunggu konfirmasi Midtrans.', 'Awaiting confirmation from Midtrans.') + ' ' + expiry;
            }
        } finally {
            inFlightOrder = undefined;
            currentCheck.disabled = false;
        }
    }

    function showHistory() {
        message.scrollIntoView({ block: 'nearest' });
        message.focus();
    }

    function pay(order) {
        if (!window.snap?.pay) throw new Error(putuText('Snap belum dimuat. Muat ulang halaman.', "Snap has not loaded. Reload the page."));
        if (!order.token) throw new Error(order.label);
        if (dialog?.open) dialog.close();
        let handled = false;
        const done = (text) => {
            if (handled) return;
            handled = true;
            showHistory();
            message.textContent = text;
            reconcile(order.id, true);
        };
        window.snap.pay(order.token, {
            onSuccess: () => done(putuText('Memverifikasi pembayaran…', "Verifying payment…")),
            onPending: () => done(putuText('Memeriksa pembayaran…', "Checking payment…")),
            onError: () => done(putuText('Pembayaran belum selesai. Memeriksa status…', "Payment incomplete. Checking status…")),
            onClose: () => done(putuText('Popup ditutup. Memeriksa status…', "Popup closed. Checking status…")),
        });
    }

    confirm?.addEventListener('submit', async event => {
        event.preventDefault();
        const button = event.submitter || confirm.querySelector('[type="submit"]');
        if (button.disabled) return;
        button.disabled = true;
        checkoutMessage.hidden = false;
        checkoutMessage.textContent = putuText('Menyiapkan pembayaran…', "Preparing payment…");
        try {
            const order = await request(new FormData(confirm));
            if (order.status === 'paid') refreshPage(history.dataset.success);
            else pay(order);
            checkoutMessage.hidden = true;
        } catch (error) {
            checkoutMessage.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    history.addEventListener('click', async event => {
        const button = event.target.closest('[data-pay-order], [data-check-order], [data-cancel-order], [data-switch-order]');
        if (!button || button.disabled || cancelling) return;
        const cancelId = button.dataset.cancelOrder || button.dataset.switchOrder;
        if (cancelId) {
            const switchMethod = Boolean(button.dataset.switchOrder);
            const prompt = switchMethod
                ? putuText('Batalkan pembayaran ini dan pilih metode lain?', "Cancel this payment and choose another method?")
                : putuText('Batalkan transaksi ini? Kode pembayaran lama tidak dapat digunakan lagi.', "Cancel this transaction? The existing payment code will stop working.");
            if (!window.confirm(prompt)) return;
            cancelling = true;
            button.disabled = true;
            message.textContent = putuText('Membatalkan transaksi…', "Canceling transaction…");
            try {
                const order = await orderAction(cancelId, 'midtrans_cancel');
                if (order.status === 'paid') {
                    refreshPage(history.dataset.success);
                } else if (['cancelled', 'expired'].includes(order.status)) {
                    const target = new URL(history.dataset.finish, location.href);
                    target.searchParams.set('paket', switchMethod ? 'ganti-metode' : 'batal');
                    if (switchMethod) target.searchParams.set('periode', order.months);
                    refreshPage(target);
                } else {
                    message.textContent = order.label;
                }
            } catch (error) {
                message.textContent = error.message;
            } finally {
                cancelling = false;
                button.disabled = false;
            }
            return;
        }
        button.disabled = true;
        message.textContent = putuText('Memeriksa pembayaran…', "Checking payment…");
        try {
            if (button.dataset.payOrder) {
                const order = await orderAction(button.dataset.payOrder);
                if (order.token) pay(order);
                else if (order.status === 'paid') refreshPage(history.dataset.success);
                else message.textContent = order.label;
            } else {
                await reconcile(button.dataset.checkOrder);
            }
        } catch (error) {
            message.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    const returnOrder = history.dataset.returnOrder;
    const pendingOrder = history.querySelector('[data-deadline-order]')?.dataset.deadlineOrder;
    const restartMonths = history.dataset.restartMonths;
    if (opener && confirm && ['1', '6'].includes(restartMonths)) {
        opener.click();
        options.querySelector(`[name="plus-period"][value="${restartMonths}"]`).checked = true;
    }
    if (/^PUTU-SB-[a-f0-9]{32}$/.test(returnOrder)) {
        message.textContent = putuText('Memverifikasi pembayaran…', "Verifying payment…");
        reconcile(returnOrder, true);
    } else if (pendingOrder) {
        reconcile(pendingOrder);
    }
})();
