(() => {
    const dialog = document.querySelector('#plus-dialog');
    const opener = document.querySelector('#plus-open');
    if (!dialog || !opener) return;

    const options = dialog.querySelector('#plus-options');
    const confirm = dialog.querySelector('#plus-confirm');
    let selected;
    function showOptions() {
        options.hidden = false;
        if (confirm) confirm.hidden = true;
    }

    opener.addEventListener('click', () => {
        showOptions();
        dialog.showModal();
    });
    if (!confirm) return;

    options.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-months]');
        if (!button) return;
        selected = button;
        confirm.elements.months.value = button.dataset.months;
        const total = confirm.querySelector('#plus-total');
        total.textContent = button.dataset.amount + ' untuk ' + button.dataset.months + ' bulan';
        options.hidden = true;
        confirm.hidden = false;
        total.focus();
    });
    confirm.querySelector('#plus-back').addEventListener('click', () => {
        showOptions();
        selected?.focus();
    });
})();
