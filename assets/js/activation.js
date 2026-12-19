/**
 * "Resi pertama" checklist: hide the panel for this user (AWShipping_Activation::ajax_dismiss).
 */
(function () {
    'use strict';

    var cfg = window.awActivation;
    if (!cfg || !cfg.ajax_url) {
        return;
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('.aw-activation-dismiss') : null;
        if (!button) {
            return;
        }
        event.preventDefault();

        var panel = button.closest('.aw-activation');
        if (panel && panel.parentNode) {
            panel.parentNode.removeChild(panel);
        }

        var body = new FormData();
        body.append('action', 'aw_shipping_activation_dismiss');
        body.append('nonce', cfg.nonce);
        body.append('target', 'panel');
        fetch(cfg.ajax_url, { method: 'POST', credentials: 'same-origin', body: body });
    });
})();
