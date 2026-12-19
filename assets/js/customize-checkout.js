/**
 * AgenWebsite Shipping — Customize Checkout (frontend)
 *
 * Makes the Phone field label read as required (drops the "(optional)" marker and
 * adds a required asterisk).
 *
 * No document-ready / jQuery / AJAX event wait: the fix runs immediately and a
 * MutationObserver strips the marker the instant the phone field node appears in
 * the DOM (initial parse or an AJAX checkout re-render), so it never lingers.
 */
(function () {
    'use strict';

    var FIELD_IDS = ['billing_phone_field', 'shipping_phone_field'];

    function fixLabel(field) {
        if (!field) {
            return;
        }

        var label = field.querySelector('label');
        if (!label) {
            return;
        }

        // Remove the "(optional)" marker WooCommerce renders for non-required fields.
        var optional = label.querySelector('.optional');
        if (optional) {
            optional.parentNode.removeChild(optional);
        }

        // Fallback: strip a literal "(optional)" / "(opsional)" left in a text node.
        var i;
        for (i = 0; i < label.childNodes.length; i++) {
            var node = label.childNodes[i];
            if (node.nodeType === 3 && /\((optional|opsional)\)/i.test(node.nodeValue)) {
                node.nodeValue = node.nodeValue.replace(/\((optional|opsional)\)/gi, '');
            }
        }

        // Add the required asterisk once.
        if (!label.querySelector('.required')) {
            var abbr = document.createElement('abbr');
            abbr.className = 'required';
            abbr.title = 'required';
            abbr.textContent = '*';
            label.appendChild(document.createTextNode(' '));
            label.appendChild(abbr);
        }
    }

    function fixAll() {
        for (var i = 0; i < FIELD_IDS.length; i++) {
            fixLabel(document.getElementById(FIELD_IDS[i]));
        }
    }

    // Fix any field already present the moment this script runs.
    fixAll();

    // Catch fields inserted/re-rendered later and fix them immediately — no wait for
    // DOMContentLoaded or the WooCommerce updated_checkout AJAX event.
    if (typeof MutationObserver !== 'undefined') {
        var observer = new MutationObserver(fixAll);
        observer.observe(document.documentElement, { childList: true, subtree: true });
    }
})();
