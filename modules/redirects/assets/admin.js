/**
 * Redirect Manager · Admin JS
 *
 * De momento solo pequeñas mejoras UX:
 *  - Autofocus en source al crear
 *  - Warning si source/target son idénticos antes de submit
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var source = document.getElementById('rdm-source');
        var target = document.getElementById('rdm-target');
        if (!source) return;

        // Autofocus si el campo está vacío
        if (!source.value) source.focus();

        // Validación cliente: source != target
        var form = source.closest('form');
        if (!form) return;
        form.addEventListener('submit', function (e) {
            if (source.value.trim() && target.value.trim() && source.value.trim() === target.value.trim()) {
                e.preventDefault();
                alert('Source y target no pueden ser iguales (crearía un bucle infinito).');
                target.focus();
            }
        });
    });
})();

/* Log 404: «Comprobar si sigue dando 404». */
document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.rdm-check') : null;
    if (!b) return;
    var out = b.parentNode.querySelector('.rdm-check-out');
    var fd  = new FormData();
    fd.append('action', 'seos_rdm_404_status');
    fd.append('_ajax_nonce', b.getAttribute('data-nonce'));
    fd.append('url', b.getAttribute('data-url'));
    b.disabled = true;
    out.className = 'rdm-check-out';
    out.textContent = '…';
    fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (r) {
            out.textContent = r && r.data ? r.data.txt : 'Error';
            out.className = 'rdm-check-out ' + (r && r.data && r.data.ok ? 'is-ok' : 'is-bad');
        })
        .catch(function () { out.textContent = 'Error'; })
        .then(function () { b.disabled = false; });
});
