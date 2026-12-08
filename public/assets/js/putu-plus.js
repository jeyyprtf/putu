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
})();
