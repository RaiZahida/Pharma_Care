// Ask for a reason before a sale is voided.
(function () {
    const dialog = document.getElementById('void-dialog'), reason = document.getElementById('void-reason');
    let target = null;
    document.querySelectorAll('form.void').forEach(form => form.addEventListener('submit', ev => {
        ev.preventDefault();
        target = form;
        document.getElementById('void-title').textContent = 'Void ' + form.dataset.or + ' (' + form.dataset.total + ')?';
        reason.value = '';
        dialog.showModal();
        reason.focus();
    }));
    document.getElementById('void-cancel').addEventListener('click', () => dialog.close());
    dialog.querySelector('form').addEventListener('submit', ev => {
        if (!reason.value.trim()) { ev.preventDefault(); reason.value = ''; reason.reportValidity(); return; }
        target.elements.reason.value = reason.value.trim();
        target.submit();
    });
})();
