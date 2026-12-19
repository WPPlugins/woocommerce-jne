/**
 * One-click PRO trial: confirm modal + AJAX start.
 * Every string is set with textContent, never innerHTML.
 *
 * The popup has three layers inside one box:
 * - intro:   offer, highlights and the confirm button;
 * - loading: covers the whole box with a spinner while the trial is being created
 *            (and a check mark on success, while the page reloads);
 * - result:  replaces the intro with a clear error (icon, title, message) when it fails.
 */
(function () {
    'use strict';

    var cfg = window.awProTrial;
    if (!cfg || !cfg.ajax_url) {
        return;
    }
    var t = cfg.i18n || {};
    var modal = null;
    var context = '';
    var busy = false;

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }
        return node;
    }

    function button(className, text) {
        var node = el('button', className, text);
        node.type = 'button';
        return node;
    }

    function build() {
        var overlay = el('div', 'aw-pro-trial-modal');
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'aw-pro-trial-title');

        var box = el('div', 'aw-pro-trial-modal-box');

        // ── intro ──
        var intro = el('div', 'aw-pro-trial-intro');
        var title = el('h3', '', t.title);
        title.id = 'aw-pro-trial-title';
        intro.appendChild(title);
        intro.appendChild(el('p', 'aw-pro-trial-includes', t.includes));
        // Feature highlights (from the landing page), one <li> each.
        if (t.highlights && t.highlights.length) {
            var highlights = el('ul', 'aw-pro-trial-highlights');
            for (var h = 0; h < t.highlights.length; h++) {
                highlights.appendChild(el('li', '', String(t.highlights[h])));
            }
            intro.appendChild(highlights);
        }
        if (cfg.features_url && t.features) {
            var features = el('a', 'aw-pro-trial-features-link', t.features);
            features.href = cfg.features_url;
            features.target = '_blank';
            features.rel = 'noopener noreferrer';
            var featuresRow = el('p', 'aw-pro-trial-features');
            featuresRow.appendChild(features);
            intro.appendChild(featuresRow);
        }
        intro.appendChild(el('p', 'aw-pro-trial-body', t.body));
        var actions = el('div', 'aw-pro-trial-actions');
        var confirm = button('aw-pro-trial-btn aw-pro-trial-confirm', t.confirm);
        var cancel = button('aw-pro-trial-cancel', t.cancel);
        actions.appendChild(confirm);
        actions.appendChild(cancel);
        intro.appendChild(actions);

        // ── result (error) ──
        var result = el('div', 'aw-pro-trial-result');
        result.setAttribute('role', 'alert');
        result.appendChild(el('div', 'aw-pro-trial-result-icon', '!'));
        result.appendChild(el('h3', 'aw-pro-trial-result-title', t.error_title || t.error));
        result.appendChild(el('p', 'aw-pro-trial-result-message'));
        var resultActions = el('div', 'aw-pro-trial-actions aw-pro-trial-result-actions');
        var retry = button('aw-pro-trial-btn aw-pro-trial-retry', t.retry || t.confirm);
        var closeBtn = button('aw-pro-trial-cancel aw-pro-trial-close', t.close);
        resultActions.appendChild(retry);
        resultActions.appendChild(closeBtn);
        result.appendChild(resultActions);

        // ── loading / success overlay ──
        var loading = el('div', 'aw-pro-trial-loading');
        loading.setAttribute('aria-live', 'polite');
        loading.appendChild(el('span', 'aw-pro-trial-spinner'));
        loading.appendChild(el('span', 'aw-pro-trial-done-icon', '\u2713'));
        loading.appendChild(el('strong', 'aw-pro-trial-loading-text'));
        loading.appendChild(el('span', 'aw-pro-trial-loading-hint', t.working_hint || ''));

        box.appendChild(intro);
        box.appendChild(result);
        box.appendChild(loading);
        overlay.appendChild(box);
        document.body.appendChild(overlay);

        overlay.addEventListener('click', function (event) {
            if (event.target === overlay && !busy) {
                close();
            }
        });
        cancel.addEventListener('click', function () {
            if (!busy) {
                close();
            }
        });
        closeBtn.addEventListener('click', close);
        confirm.addEventListener('click', start);
        retry.addEventListener('click', start);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal && modal.classList.contains('is-open') && !busy) {
                close();
            }
        });

        return overlay;
    }

    function part(selector) {
        return modal.querySelector(selector);
    }

    /** '' (intro), 'busy', 'done' or 'failed'. */
    function setView(view) {
        var box = part('.aw-pro-trial-modal-box');
        box.classList.remove('is-busy', 'is-done', 'is-failed');
        if (view) {
            box.classList.add('is-' + view);
        }
    }

    function open(ctx) {
        if (!modal) {
            modal = build();
        }
        context = ctx || '';
        setView('');
        // utm_content says which button opened the popup, e.g. trial-popup-settings-banner.
        var link = part('.aw-pro-trial-features-link');
        if (link && window.URL) {
            try {
                var url = new URL(cfg.features_url);
                url.searchParams.set('utm_content', 'trial-popup' + (context ? '-' + context : ''));
                link.href = url.toString();
            } catch (e) {}
        }
        var confirm = part('.aw-pro-trial-confirm');
        confirm.disabled = false;
        modal.classList.add('is-open');
        confirm.focus();
    }

    function close() {
        if (modal) {
            modal.classList.remove('is-open');
        }
    }

    function hideButtons() {
        var nodes = document.querySelectorAll('.aw-pro-trial-cta');
        for (var i = 0; i < nodes.length; i++) {
            nodes[i].style.display = 'none';
        }
    }

    /**
     * @param {string}  message Message from the server (or the generic one).
     * @param {boolean} final   True when retrying cannot help (already trialed, has PRO...).
     */
    function fail(message, final) {
        busy = false;
        part('.aw-pro-trial-result-message').textContent = message || t.error;
        part('.aw-pro-trial-retry').style.display = final ? 'none' : '';
        part('.aw-pro-trial-confirm').disabled = false;
        setView('failed');
        if (final) {
            hideButtons();
        }
        part(final ? '.aw-pro-trial-close' : '.aw-pro-trial-retry').focus();
    }

    function start() {
        if (busy) {
            return;
        }
        busy = true;
        part('.aw-pro-trial-confirm').disabled = true;
        part('.aw-pro-trial-loading-text').textContent = t.working;
        part('.aw-pro-trial-loading-hint').style.display = '';
        setView('busy');

        var data = new FormData();
        data.append('action', 'aw_pro_trial_start');
        data.append('nonce', cfg.nonce);
        data.append('context', context);

        fetch(cfg.ajax_url, { method: 'POST', credentials: 'same-origin', body: data })
            .then(function (response) {
                return response.json().catch(function () {
                    return null;
                });
            })
            .then(function (json) {
                if (json && json.success) {
                    part('.aw-pro-trial-loading-text').textContent = t.success;
                    part('.aw-pro-trial-loading-hint').style.display = 'none';
                    setView('done');
                    var target = json.data && json.data.redirect;
                    if (target && target.indexOf(window.location.origin + '/') === 0) {
                        window.location.href = target;
                    } else {
                        window.location.reload();
                    }
                    return;
                }
                var payload = (json && json.data) || {};
                fail(payload.message, !!payload.hide);
            })
            .catch(function () {
                fail(t.error, false);
            });
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest ? event.target.closest('.aw-pro-trial-open') : null;
        if (!trigger) {
            return;
        }
        event.preventDefault();
        open(trigger.getAttribute('data-aw-trial-context'));
    });
})();
