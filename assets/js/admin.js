/* global wp, ASES */
(function () {
    'use strict';

    var D = window.ASES || {};
    var root = document.getElementById('ases-app');

    /* i18n: strings are English; translations come from PHP (ASES_I18n::js_strings()). */
    var I18N = D.i18n || {};
    function __(s) { return Object.prototype.hasOwnProperty.call(I18N, s) && I18N[s] ? I18N[s] : s; }
    function _x(s, ctx) { var k = ctx + '\u0004' + s; return Object.prototype.hasOwnProperty.call(I18N, k) && I18N[k] ? I18N[k] : s; }
    function __f(s) {
        var a = arguments, i = 1;
        return __(s).replace(/%%|%(?:(\d+)\$)?[sd]/g, function (m, p) { return m === '%%' ? '%' : String(p ? a[+p] : a[i++]); });
    }
    function _n(one, many, n) { return __f(n === 1 ? one : many, n); }
    if (!root || !window.wp || !wp.apiFetch) { return; }

    /* =================================================================
       Helpers
       ================================================================= */

    var state = {
        settings: D.settings,
        dashDays: 7,
        chartType: 'line',
        logs: { page: 1, per_page: 20, status: '', search: '', date_from: '', date_to: '', connection: '', selected: {} },
        supp: { page: 1, search: '' },
        accountConn: '',
        prefill: null
    };

    function api(path, opts) {
        opts = opts || {};
        var o = { path: '/' + D.restNs + path, method: opts.method || 'GET' };
        if (opts.data) { o.data = opts.data; }
        return wp.apiFetch(o);
    }

    function esc(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function $(sel, ctx) { return (ctx || document).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
    function on(el, ev, sel, fn) {
        el.addEventListener(ev, function (e) {
            var t = e.target.closest(sel);
            if (t && el.contains(t)) { fn(e, t); }
        });
    }
    function num(n) { try { return Number(n || 0).toLocaleString(LOCALE); } catch (e) { return String(n || 0); } }
    function errMsg(e) {
        if (!e) { return __('Unknown error'); }
        var msg = e.message || 'Error';
        if (e.data && e.data.fields) {
            msg += ' ' + Object.keys(e.data.fields).map(function (k) { return e.data.fields[k]; }).join(' ');
        }
        return msg;
    }

    var LOCALE = D.locale || 'en-US';
    function intl(d, o) {
        try { return new Intl.DateTimeFormat(LOCALE, o).format(d); } catch (e) { return d.toDateString(); }
    }

    function parseDate(s) {
        if (!s) { return null; }
        var m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):?(\d{2})?)?/);
        if (!m) { return null; }
        return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0));
    }
    function fmtDate(s, withTime) {
        var d = parseDate(s);
        if (!d) { return ''; }
        var out = intl(d, { day: 'numeric', month: 'short', year: 'numeric' });
        if (withTime !== false) {
            out += ', ' + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
        }
        return out;
    }
    function shortDay(s) {
        var d = parseDate(s);
        return d ? intl(d, { day: 'numeric', month: 'short' }) : '';
    }

    function copy(text) {
        var done = function () { toast(__('Copied to clipboard')); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            var ta = document.createElement('textarea');
            ta.value = text; document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } catch (e) { /* noop */ }
            ta.remove();
        }
    }

    function lsGet(k, d) { try { return localStorage.getItem(k) || d; } catch (e) { return d; } }
    function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* noop */ } }

    /* Icons (stroke, 24 viewBox) */
    var ICONS = {
        dashboard: '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        settings: '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        send: '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        logs: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>',
        bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        book: '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        server: '<rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><path d="M6 6h.01"/><path d="M6 18h.01"/>',
        user: '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        sliders: '<path d="M4 21v-7"/><path d="M4 10V3"/><path d="M12 21v-9"/><path d="M12 8V3"/><path d="M20 21v-5"/><path d="M20 12V3"/><path d="M1 14h6"/><path d="M9 8h6"/><path d="M17 16h6"/>',
        key: '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
        shield: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        globe: '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        tool: '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        check: '<path d="M20 6 9 17l-5-5"/>',
        x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        refresh: '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        trash: '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
        eye: '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        moon: '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        plug: '<path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 8V2"/><path d="M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8Z"/>',
        zap: '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
        ban: '<circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/>',
        chev: '<path d="m9 18 6-6-6-6"/>',
        ext: '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        resend: '<path d="M3 2v6h6"/><path d="M3 13a9 9 0 1 0 3-7.7L3 8"/>',
        layers: '<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>',
        route: '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
        cloud: '<path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/>',
        message: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        back: '<path d="m15 18-6-6 6-6"/>',
        paperclip: '<path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/>'
    };
    function icon(name) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
    }

    var STATUS = {
        pending: _x('Pending', 'status'), sent: _x('Sent', 'status'), failed: _x('Failed', 'status'), fallback: _x('Sent (fallback)', 'status'),
        simulated: _x('Simulated', 'status'), suppressed: _x('Suppressed', 'status'), delivered: _x('Delivered', 'status'), bounced: _x('Bounced', 'status'), complaint: _x('Complaint', 'status')
    };
    function badge(status) {
        return '<span class="ases-badge ases-badge--' + esc(status) + '">' + esc(STATUS[status] || status) + '</span>';
    }

    /* Toasts */
    var toastsEl = document.createElement('div');
    toastsEl.className = 'ases-toasts ases-root';
    document.body.appendChild(toastsEl);
    function toast(msg, type) {
        var t = document.createElement('div');
        t.className = 'ases-toast ases-toast--' + (type || 'success');
        t.innerHTML = icon(type === 'error' ? 'alert' : (type === 'info' ? 'info' : 'check')) + '<div>' + esc(msg) + '</div>';
        toastsEl.appendChild(t);
        setTimeout(function () { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; }, 3800);
        setTimeout(function () { t.remove(); }, 4200);
    }

    /* Modal */
    function modal(opts) {
        var el = document.createElement('div');
        el.className = 'ases-modal ases-root';
        el.innerHTML =
            '<div class="ases-modal__dialog ' + (opts.size === 'sm' ? 'ases-modal__dialog--sm' : '') + '" role="dialog" aria-modal="true">' +
            '<div class="ases-modal__head"><h3>' + opts.title + '</h3><button type="button" class="ases-icon-btn" data-close aria-label="' + __('Close') + '">' + icon('x') + '</button></div>' +
            '<div class="ases-modal__body">' + (opts.body || '') + '</div>' +
            (opts.foot ? '<div class="ases-modal__foot ' + (opts.footClass || '') + '">' + opts.foot + '</div>' : '') +
            '</div>';
        document.body.appendChild(el);
        var prevFocus = document.activeElement;
        function close() {
            document.removeEventListener('keydown', onKey);
            el.remove();
            if (prevFocus && prevFocus.focus) { prevFocus.focus(); }
            if (opts.onClose) { opts.onClose(); }
        }
        function onKey(e) { if (e.key === 'Escape') { close(); } }
        document.addEventListener('keydown', onKey);
        el.addEventListener('mousedown', function (e) { if (e.target === el) { close(); } });
        on(el, 'click', '[data-close]', close);
        var api_ = { el: el, close: close };
        if (opts.onMount) { opts.onMount(api_); }
        var f = $('[autofocus]', el) || $('[data-close]', el);
        if (f) { f.focus(); }
        return api_;
    }

    function confirmBox(title, text, okLabel, danger) {
        return new Promise(function (resolve) {
            var answered = false;
            modal({
                title: esc(title), size: 'sm',
                body: '<p class="ases-mb0">' + esc(text) + '</p>',
                foot: '<button class="ases-btn" data-close>' + __('Cancel') + '</button><button class="ases-btn ' + (danger ? 'ases-btn--danger' : 'ases-btn--primary') + '" data-ok autofocus>' + esc(okLabel || __('Confirm')) + '</button>',
                onMount: function (m) {
                    $('[data-ok]', m.el).addEventListener('click', function () { answered = true; m.close(); resolve(true); });
                },
                onClose: function () { if (!answered) { resolve(false); } }
            });
        });
    }

    function busy(btn, on_) {
        if (!btn) { return; }
        btn.classList.toggle('is-loading', !!on_);
        btn.disabled = !!on_;
    }

    /* Form helpers */
    function field(o) {
        var id = 'f_' + o.k + '_' + Math.random().toString(36).slice(2, 7);
        var input;
        var v = o.value == null ? '' : o.value;
        if (o.type === 'select') {
            input = '<select class="ases-input" id="' + id + '" data-k="' + o.k + '"' + (o.disabled ? ' disabled' : '') + '>' +
                o.options.map(function (op) {
                    return '<option value="' + esc(op[0]) + '"' + (String(op[0]) === String(v) ? ' selected' : '') + '>' + esc(op[1]) + '</option>';
                }).join('') + '</select>';
        } else if (o.type === 'textarea') {
            input = '<textarea class="ases-input' + (o.mono ? ' is-mono' : '') + '" id="' + id + '" data-k="' + o.k + '" placeholder="' + esc(o.placeholder || '') + '" rows="' + (o.rows || 3) + '">' + esc(v) + '</textarea>';
        } else {
            input = '<input class="ases-input' + (o.mono ? ' is-mono' : '') + '" id="' + id + '" data-k="' + o.k + '" type="' + (o.type || 'text') + '" value="' + esc(v) + '" placeholder="' + esc(o.placeholder || '') + '"' +
                (o.readonly ? ' readonly' : '') + (o.disabled ? ' disabled' : '') + (o.autocomplete ? ' autocomplete="' + o.autocomplete + '"' : '') + '>';
            if (o.addon) {
                input = '<div class="ases-input-group">' + input + o.addon + '</div>';
            }
        }
        return '<div class="ases-field' + (o.full ? ' is-full' : '') + '" data-field="' + o.k + '">' +
            '<label for="' + id + '">' + esc(o.label) + (o.optional ? ' <span class="ases-optional">' + __('(optional)') + '</span>' : '') + '</label>' +
            input + (o.help ? '<p class="ases-help">' + o.help + '</p>' : '') + '</div>';
    }

    function toggle(o) {
        return '<div class="ases-switch-row"><div><strong>' + esc(o.label) + '</strong>' + (o.help ? '<span class="ases-help">' + o.help + '</span>' : '') + '</div>' +
            '<label class="ases-switch"><input type="checkbox" data-k="' + o.k + '"' + (o.value ? ' checked' : '') + ' aria-label="' + esc(o.label) + '"><i></i></label></div>';
    }

    function radioCards(k, value, items) {
        return '<div class="ases-radio-cards" data-radio="' + k + '">' + items.map(function (it) {
            return '<label class="ases-radio-card' + (it[0] === value ? ' is-checked' : '') + '"><input type="radio" name="' + k + '" data-k="' + k + '" value="' + esc(it[0]) + '"' + (it[0] === value ? ' checked' : '') + '><strong>' + esc(it[1]) + '</strong><span>' + esc(it[2]) + '</span></label>';
        }).join('') + '</div>';
    }

    function collect(scope) {
        var out = {};
        $$('[data-k]', scope).forEach(function (el) {
            var k = el.getAttribute('data-k');
            if (el.type === 'checkbox') { out[k] = el.checked; } else if (el.type === 'radio') { if (el.checked) { out[k] = el.value; } } else { out[k] = el.value; }
        });
        return out;
    }

    function showErrors(scope, e) {
        $$('.ases-field.has-error', scope).forEach(function (f) {
            f.classList.remove('has-error');
            var p = $('.ases-error', f); if (p) { p.remove(); }
        });
        if (e && e.data && e.data.fields) {
            Object.keys(e.data.fields).forEach(function (k) {
                var f = $('[data-field="' + k + '"]', scope);
                if (f) {
                    f.classList.add('has-error');
                    f.insertAdjacentHTML('beforeend', '<p class="ases-error">' + esc(e.data.fields[k]) + '</p>');
                }
            });
        }
    }

    function bindRadioCards(scope) {
        on(scope, 'change', '.ases-radio-cards input', function (e, input) {
            $$('.ases-radio-card', input.closest('.ases-radio-cards')).forEach(function (c) {
                c.classList.toggle('is-checked', $('input', c).checked);
            });
        });
    }

    function saveSection(section, data, btn, scope) {
        busy(btn, true);
        return api('/settings/' + section, { method: 'POST', data: data }).then(function (s) {
            state.settings = s;
            busy(btn, false);
            if (scope) { showErrors(scope, null); }
            toast(__('Settings saved'));
            renderTopbar();
            return s;
        }).catch(function (e) {
            busy(btn, false);
            if (scope) { showErrors(scope, e); }
            toast(errMsg(e), 'error');
            throw e;
        });
    }

    function transcript(lines) {
        if (!lines || !lines.length) { return ''; }
        return '<pre class="ases-terminal">' + lines.map(function (l) {
            var cls = /^CLIENT/.test(l) ? 'c' : (/^SERVER -> CLIENT: [23]\d\d/.test(l) ? 's' : (/SERVER -> CLIENT: [45]\d\d|error|failed/i.test(l) ? 'e' : ''));
            return '<span class="' + cls + '">' + esc(l) + '</span>';
        }).join('\n') + '</pre>';
    }

    function alertBox(type, html) {
        var ic = { success: 'check', danger: 'alert', warning: 'alert', info: 'info' }[type] || 'info';
        return '<div class="ases-alert ases-alert--' + type + '">' + icon(ic) + '<div class="ases-alert__body">' + html + '</div></div>';
    }

    function codebox(code) {
        return '<div class="ases-codebox"><pre>' + esc(code) + '</pre><button type="button" class="ases-btn ases-btn--xs" data-copy="' + esc(code) + '">' + icon('copy') + ' ' + __('Copy') + '</button></div>';
    }
    on(document.body, 'click', '[data-copy]', function (e, b) { e.preventDefault(); copy(b.getAttribute('data-copy')); });

    /* =================================================================
       Shell / router
       ================================================================= */

    var NAV = [
        ['', __('Dashboard'), 'dashboard'],
        ['settings', __('Settings'), 'settings'],
        ['test', __('Send test'), 'send'],
        ['logs', __('Logs'), 'logs'],
        ['alerts', __('Alerts'), 'bell'],
        ['docs', __('Documentation'), 'book']
    ];

    root.innerHTML = '<div class="ases-topbar"></div><main class="ases-main" id="ases-view"></main>';
    var view = $('#ases-view', root);

    function theme() { return lsGet('ases_theme', 'system'); }
    function applyTheme() {
        var m = theme();
        var dark = m === 'dark' || (m === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.setAttribute('data-ases-theme', dark ? 'dark' : 'light');
    }
    if (window.matchMedia) {
        var mq = window.matchMedia('(prefers-color-scheme: dark)');
        if (mq.addEventListener) { mq.addEventListener('change', applyTheme); }
    }

    function conns() { return state.settings.connections || []; }
    function connById(id) { return conns().filter(function (c) { return c.id === id; })[0] || null; }
    function connTitle(id) {
        if (!id) { return ''; }
        if (id === 'php_mail') { return 'PHP mail()'; }
        var c = connById(id);
        return c ? c.title : id;
    }
    function allSenders() {
        var out = [];
        conns().forEach(function (c) {
            [c.sender_email].concat(c.senders || []).forEach(function (e) { if (e && out.indexOf(e) < 0) { out.push(e); } });
        });
        return out;
    }

    function connectionPill() {
        var s = state.settings, g = s.general;
        if (!conns().length) { return '<span class="ases-status-pill is-bad">' + __('No connections') + '</span>'; }
        if (!s.meta.configured) { return '<span class="ases-status-pill is-bad">' + __('Incomplete connection') + '</span>'; }
        if (!g.enabled) { return '<span class="ases-status-pill is-warn">' + __('Disabled') + '</span>'; }
        if (g.simulate) { return '<span class="ases-status-pill is-warn">' + __('Simulation') + '</span>'; }
        var bad = conns().filter(function (c) { return c.health && c.health.status === 'error'; }).length;
        if (bad) { return '<span class="ases-status-pill is-warn">' + esc(_n('%d connection with errors', '%d connections with errors', bad)) + '</span>'; }
        return '<span class="ases-status-pill is-ok">' + esc(_n('SES active · %d connection', 'SES active · %d connections', conns().length)) + '</span>';
    }

    function renderTopbar() {
        var r = currentRoute();
        var top = $('.ases-topbar', root);
        var dark = document.documentElement.getAttribute('data-ases-theme') === 'dark';
        top.innerHTML = '<div class="ases-topbar__inner">' +
            '<a class="ases-brand" href="#/"><img src="' + esc(D.logo) + '" alt="">KoraSMTP for Amazon SES <small>v' + esc(D.version) + '</small></a>' +
            '<nav class="ases-nav" aria-label="KoraSMTP for Amazon SES">' + NAV.map(function (n) {
                var active = r.name === n[0];
                return '<a href="#/' + n[0] + '" class="' + (active ? 'is-active' : '') + '"' + (active ? ' aria-current="page"' : '') + '>' + icon(n[2]) + esc(n[1]) + '</a>';
            }).join('') + '</nav>' +
            '<div class="ases-topbar__right">' + connectionPill() +
            '<button type="button" class="ases-icon-btn" data-theme-toggle title="' + __('Toggle theme') + '" aria-label="' + __('Toggle theme') + '">' + icon(dark ? 'sun' : 'moon') + '</button></div>' +
            '</div>';
    }
    on(root, 'click', '[data-theme-toggle]', function () {
        var dark = document.documentElement.getAttribute('data-ases-theme') === 'dark';
        lsSet('ases_theme', dark ? 'light' : 'dark');
        applyTheme();
        renderTopbar();
    });

    function currentRoute() {
        var h = (location.hash || '#/').replace(/^#\/?/, '');
        var qi = h.indexOf('?');
        var path = qi >= 0 ? h.slice(0, qi) : h;
        var query = {};
        if (qi >= 0) {
            h.slice(qi + 1).split('&').forEach(function (p) {
                var kv = p.split('=');
                if (kv[0]) { query[decodeURIComponent(kv[0])] = decodeURIComponent(kv[1] || ''); }
            });
        }
        var parts = path.split('/');
        return { name: parts[0] || '', sub: parts[1] || '', arg: parts[2] || '', query: query };
    }

    var VIEWS = {};
    var lastRoute = null;
    function router() {
        var r = currentRoute();
        if (!VIEWS[r.name]) { location.hash = '#/'; return; }
        var key = r.name + '/' + r.sub + '/' + r.arg;
        if (key !== lastRoute) { window.scrollTo(0, 0); }
        lastRoute = key;
        renderTopbar();
        syncSidebar(r.name);
        // Fresh container per render so delegated listeners never pile up.
        var fresh = document.createElement('main');
        fresh.className = 'ases-main';
        fresh.id = 'ases-view';
        view.replaceWith(fresh);
        view = fresh;
        view.innerHTML = '<div class="ases-loading"><span class="ases-spinner"></span></div>';
        VIEWS[r.name](r.sub, r.arg, r.query);
    }
    window.addEventListener('hashchange', router);

    /* Highlights the matching entry of our menu in the WordPress left sidebar. */
    function syncSidebar(name) {
        var menu = document.getElementById('toplevel_page_korasmtp-for-amazon-ses');
        if (!menu) { return; }
        var items = menu.querySelectorAll('.wp-submenu li');
        Array.prototype.forEach.call(items, function (li) {
            var a = li.querySelector('a');
            if (!a) { return; }
            var href = a.getAttribute('href') || '';
            var i = href.indexOf('#/');
            var route = i >= 0 ? href.slice(i + 2) : '';
            var on = route === name;
            li.classList.toggle('current', on);
            a.classList.toggle('current', on);
            if (on) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
        });
    }

    function pageHead(title, desc, actions, back) {
        return (back ? '<a class="ases-back" href="' + back[0] + '">' + icon('back') + esc(back[1]) + '</a>' : '') +
            '<div class="ases-page-head"><div><h1>' + esc(title) + '</h1>' + (desc ? '<p>' + desc + '</p>' : '') + '</div>' +
            (actions ? '<div class="ases-page-head__actions">' + actions + '</div>' : '') + '</div>';
    }

    function card(title, desc, body, foot, extraHead) {
        return '<div class="ases-card"><div class="ases-card__head"><div><h3>' + title + '</h3>' + (desc ? '<p>' + desc + '</p>' : '') + '</div>' + (extraHead || '') + '</div>' +
            '<div class="ases-card__body">' + body + '</div>' + (foot ? '<div class="ases-card__foot">' + foot + '</div>' : '') + '</div>';
    }
    /* Review request: shown only after a successful test email (same approach as FluentSMTP). */
    function reviewLink(text) {
        return '<a href="' + esc(D.reviewUrl || '') + '" target="_blank" rel="noopener noreferrer">' + text + '</a>';
    }
    function reviewAsk() {
        return '<p class="ases-mt ases-mb0 ases-small ases-muted">' + __f('If you have a minute, please %s. It helps a lot!', reviewLink(__('leave a review for KoraSMTP'))) + '</p>';
    }
    function emptyState(ic, title, text, action) {
        return '<div class="ases-empty">' + icon(ic) + '<h4>' + esc(title) + '</h4><p class="ases-mb0">' + esc(text) + '</p>' + (action ? '<div class="ases-mt">' + action + '</div>' : '') + '</div>';
    }
    function regionOptions() {
        var r = state.settings.meta.regions;
        return Object.keys(r).map(function (k) { return [k, r[k] + ' — ' + k]; });
    }
    function transportBadge(c) {
        return '<span class="ases-badge ases-badge--plain ases-badge--' + (c.transport === 'api' ? 'info' : 'neutral') + '">' + (c.transport === 'api' ? 'API v2' : 'SMTP') + '</span>';
    }

    function saveSection(section, data, btn, scope) {
        busy(btn, true);
        return api('/settings/' + section, { method: 'POST', data: data }).then(function (s) {
            state.settings = s;
            busy(btn, false);
            if (scope) { showErrors(scope, null); }
            toast(__('Settings saved'));
            renderTopbar();
            return s;
        }).catch(function (e) {
            busy(btn, false);
            if (scope) { showErrors(scope, e); }
            toast(errMsg(e), 'error');
            throw e;
        });
    }

    /* =================================================================
       Dashboard
       ================================================================= */

    var dashData = null;

    VIEWS[''] = function () {
        api('/dashboard?days=' + state.dashDays).then(function (d) {
            dashData = d;
            renderDashboard(d);
        }).catch(function (e) { view.innerHTML = alertBox('danger', esc(errMsg(e))); });
    };

    function greeting() {
        var h = new Date().getHours();
        return h < 12 ? __('Good morning') : (h < 20 ? __('Good afternoon') : __('Good evening'));
    }

    function renderDashboard(d) {
        var R = d.range, T = d.today, A = d.all_time;
        var ok = function (c) { return (c.sent || 0) + (c.delivered || 0) + (c.fallback || 0); };
        var ko = function (c) { return (c.failed || 0) + (c.bounced || 0) + (c.complaint || 0); };
        // No emails in the period: show no rate instead of a fake 100%.
        var hasData = ok(R) + ko(R) > 0;
        var rate = hasData ? Math.round(ok(R) / (ok(R) + ko(R)) * 1000) / 10 : 0;
        var sns = state.settings.sns || {};
        var sentNote = !d.logging ? __f('Last %d days · logging is off', d.days)
            : !hasData ? __f('Last %d days · no emails in this period', d.days)
            : __f('Last %1$d days · %2$s%% success', d.days, rate) +
                (sns.enabled && sns.track_delivery ? ' · ' + __f('%s delivery confirmed', num(R.delivered || 0)) : '');
        var def = connById(state.settings.routing.default);
        var fb = state.settings.routing.fallback;

        var setup = '';
        var iamSetup = conns().filter(function (c) { return c.has_iam; })[0];
        if (!d.configured) {
            setup = '<div class="ases-card"><div class="ases-card__head"><div><h3>' + icon('zap') + ' ' + __('Getting started') + '</h3><p>' + __('Complete these steps to send your WordPress emails through Amazon SES.') + '</p></div><a class="ases-btn ases-btn--brand" href="#/settings/new">' + __('Add connection') + '</a></div>' +
                '<div class="ases-card__body"><ul class="ases-checklist">' +
                checkItem('unknown', __('Verify your domain or email in Amazon SES'),
                    iamSetup
                        ? __('Check that your sender domain or email shows as Verified, in the same region as your connection.')
                        : __('We can’t check this without an IAM key. Make sure your sender domain or email shows as Verified in AWS Console → SES → Identities, in the same region as your connection.'),
                    iamSetup ? '<a href="#/settings/info/' + esc(iamSetup.id) + '">' + __('See your identities') + '</a>' : '') +
                checkItem(conns().length > 0, __('Create a connection'), __('SMTP with your SES SMTP credentials, or API with an IAM key.')) +
                checkItem(d.configured, __('Complete the default connection'), __('Credentials and a verified sender email.')) +
                checkItem(A.sent > 0, __('Send a test email'), __('From the “Send test” tab.')) +
                '</ul></div></div>';
        }

        var notices = '';
        if (d.configured && d.simulate) { notices += alertBox('warning', '<strong>' + __('Simulation mode is on.') + '</strong> ' + __('Emails are logged but not sent.') + ' <a href="#/settings/general">' + __('Disable') + '</a>'); }
        if (d.configured && !d.enabled) { notices += alertBox('warning', '<strong>' + __('Sending through SES is disabled.') + '</strong> ' + __('WordPress is using PHP mail().') + ' <a href="#/settings/general">' + __('Enable') + '</a>'); }
        if (!d.logging) { notices += alertBox('info', __('Email logging is disabled, so statistics are not updated.') + ' <a href="#/settings/general">' + __('Enable logging') + '</a>'); }
        conns().forEach(function (c) {
            if (c.health && c.health.status === 'error') {
                notices += alertBox('danger', '<strong>' + esc(__f('The connection “%s” needs attention.', c.title)) + '</strong> ' + esc(__f('Last error (%s):', fmtDate(c.health.time))) + ' ' + esc(c.health.message) + ' <a href="#/settings/info/' + esc(c.id) + '">' + __('Review') + '</a>');
            }
        });

        // Review request: only after real use (decided by the server), with no
        // rating suggested. "Maybe later" asks again in 30 days.
        var review = '';
        if (d.review) {
            var sentAll = ok(A);
            review = '<div class="ases-card ases-review" data-review-card><div class="ases-card__body">' +
                '<strong>' + esc(d.logging && sentAll > 0
                    ? __f('KoraSMTP has sent %s emails through Amazon SES on this site.', num(sentAll))
                    : __('Thanks for using KoraSMTP to send your emails through Amazon SES.')) + '</strong>' +
                '<p>' + esc(__('If it has been useful, an honest review on WordPress.org helps other people find it. It takes a minute and it is what keeps this plugin free.')) + '</p>' +
                '<div class="ases-flex">' +
                '<a class="ases-btn ases-btn--brand ases-btn--sm" href="' + esc(D.reviewUrl || '') + '" target="_blank" rel="noopener noreferrer" data-review="done">' + __('Leave a review') + '</a>' +
                '<button type="button" class="ases-btn ases-btn--sm" data-review="later">' + __('Maybe later') + '</button>' +
                '<button type="button" class="ases-btn ases-btn--sm ases-btn--ghost" data-review="never">' + __('Don’t ask again') + '</button>' +
                '</div></div></div>';
        }

        var iamConns = conns().filter(function (c) { return c.has_iam; });
        if (!state.accountConn || !connById(state.accountConn) || !connById(state.accountConn).has_iam) {
            state.accountConn = iamConns.length ? iamConns[0].id : '';
        }

        view.innerHTML =
            '<div class="ases-stack">' +
            '<div class="ases-card ases-hero"><div><h2>' + esc(greeting()) + ', ' + esc(D.user.name) + '</h2><p>' + __f('Here is how email sending is going on %s.', '<strong>' + esc(D.siteName) + '</strong>') + '</p></div>' +
            '<div class="ases-hero__meta">' +
            '<div><span>' + __('Default') + '</span><strong>' + (def ? esc(def.title) + ' ' + transportBadge(def) : '—') + '</strong></div>' +
            '<div><span>' + __('Fallback') + '</span><strong>' + (fb ? esc(connTitle(fb)) : __('None')) + '</strong></div>' +
            '<div><span>' + __('Sender') + '</span><strong>' + (def ? esc(def.sender_email) : '—') + '</strong></div>' +
            '</div></div>' +
            notices + setup + review +
            '<div class="ases-grid ases-grid--4">' +
            statTile(__('Sent'), num(ok(R)), sentNote, 'var(--ases-chart-sent)') +
            statTile(__('Failed'), num(ko(R)), __f('%1$s errors · %2$s bounces · %3$s complaints', num(R.failed), num(R.bounced), num(R.complaint)), 'var(--ases-chart-failed)') +
            statTile(__('Today'), num(ok(T)), __f('%1$s failed today · %2$s in total', num(ko(T)), num(A.total)), 'var(--ases-brand)') +
            statTile(__('Active connections'), num(d.connections), __f('%1$s senders · %2$s suppressed', num(d.senders), num(d.suppressed)), 'var(--ases-success-fg)') +
            '</div>' +
            '<div class="ases-grid ases-grid--main">' +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + __('Sending activity') + '</h3><div class="ases-flex">' +
            '<div class="ases-btn-group" data-chart-type>' + [['line', __('Lines')], ['bar', __('Bars')]].map(function (t) {
                return '<button type="button" data-v="' + t[0] + '" class="' + (state.chartType === t[0] ? 'is-active' : '') + '">' + t[1] + '</button>';
            }).join('') + '</div>' +
            '<div class="ases-btn-group" data-days>' + [7, 14, 30, 90].map(function (n) {
                return '<button type="button" data-v="' + n + '" class="' + (state.dashDays === n ? 'is-active' : '') + '">' + n + 'd</button>';
            }).join('') + '</div></div></div>' +
            '<div class="ases-card__body"><div class="ases-legend" style="margin-bottom:10px"><span><i style="background:var(--ases-chart-sent)"></i>' + __('Sent') + '</span><span><i style="background:var(--ases-chart-failed)"></i>' + __('Failed') + '</span></div><div class="ases-chart" id="ases-chart"></div></div></div>' +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + icon('server') + ' ' + __('Amazon SES account') + '</h3>' +
            (iamConns.length > 1 ? '<select class="ases-input ases-input--sm" data-account-conn>' + iamConns.map(function (c) { return '<option value="' + esc(c.id) + '"' + (c.id === state.accountConn ? ' selected' : '') + '>' + esc(c.title) + '</option>'; }).join('') + '</select>' : '') +
            '</div><div class="ases-card__body" id="ases-account-body">' + accountPlaceholder() + '</div></div>' +
            '</div>' +
            '<div class="ases-card"><div class="ases-card__head"><div><h3>' + __('Activity by day and hour') + '</h3><p>' + esc(__f('When your site sends emails (last %d days, site time).', d.days)) + '</p></div></div><div class="ases-card__body">' + heatmapHtml(d.heatmap) + '</div></div>' +
            '<div class="ases-grid ases-grid--3">' +
            '<div class="ases-card" style="grid-column:span 2"><div class="ases-card__head"><h3>' + __('Recent activity') + '</h3><a class="ases-btn ases-btn--sm" href="#/logs">' + __('View all') + '</a></div>' +
            (d.recent.length ? '<ul class="ases-list">' + d.recent.map(function (l) {
                return '<li><div class="ases-list__main"><strong>' + esc(l.subject || __('(no subject)')) + '</strong><span>' + esc(l.to.join(', ')) + (l.connection ? ' · ' + esc(connTitle(l.connection)) : '') + '</span></div>' + badge(l.status) + '<div class="ases-list__aside">' + esc(fmtDate(l.created_at)) + '</div></li>';
            }).join('') + '</ul>' : emptyState('mail', __('No emails yet'), __('When WordPress sends an email, it will show up here.'))) +
            '</div>' +
            '<div class="ases-stack">' +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + __('By connection') + '</h3><span class="ases-muted ases-small">' + esc(__f('%d days', d.days)) + '</span></div><div class="ases-card__body">' + byConnHtml(d.by_connection) + '</div></div>' +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + __('Email sources') + '</h3></div><div class="ases-card__body">' + sourcesHtml(d.sources) + '</div></div>' +
            '</div></div>' +
            '</div>';

        drawChart();
        loadAccount(false);

        on(view, 'click', '[data-days] button', function (e, b) { state.dashDays = +b.getAttribute('data-v'); router(); });
        on(view, 'click', '[data-chart-type] button', function (e, b) {
            state.chartType = b.getAttribute('data-v');
            $$('[data-chart-type] button', view).forEach(function (x) { x.classList.toggle('is-active', x === b); });
            drawChart();
        });
        on(view, 'change', '[data-account-conn]', function (e, el) { state.accountConn = el.value; loadAccount(false); });
        on(view, 'click', '[data-account-refresh]', function () { loadAccount(true); });
        on(view, 'click', '[data-review]', function (e, el) {
            var action = el.getAttribute('data-review');
            // The "Leave a review" link opens normally; the card just goes away.
            if (action !== 'done') { e.preventDefault(); }
            var card = $('[data-review-card]');
            if (card) { card.remove(); }
            api('/review', { method: 'POST', data: { action: action === 'later' ? 'later' : 'done' } }).catch(function () {});
        });
    }

    // done: true (done), false (pending) or 'unknown' (cannot be checked from here).
    function checkItem(done, title, text, extraHtml) {
        var unknown = done === 'unknown';
        var cls = unknown ? 'is-unknown' : (done ? 'is-done' : '');
        var mark = unknown ? '<b aria-hidden="true">?</b>' : icon(done ? 'check' : 'chev');
        return '<li class="' + cls + '"><span class="ases-check">' + mark + '</span><div><strong>' + esc(title) + (unknown ? ' <em class="ases-check__tag">' + __('Not checked') + '</em>' : '') + '</strong><span>' + esc(text) + (extraHtml ? ' ' + extraHtml : '') + '</span></div></li>';
    }
    function statTile(label, value, sub, color) {
        return '<div class="ases-card ases-stat"><div class="ases-stat__label"><i style="background:' + color + '"></i>' + esc(label) + '</div><div class="ases-stat__value">' + value + '</div><div class="ases-stat__sub">' + esc(sub) + '</div></div>';
    }
    function sourcesHtml(sources) {
        if (!sources || !sources.length) { return '<p class="ases-muted ases-mb0">' + __('No data yet.') + '</p>'; }
        var max = Math.max.apply(null, sources.map(function (s) { return +s.total; }));
        return '<div class="ases-hbar">' + sources.map(function (s) {
            var label = (s.source || 'WordPress').replace(/^plugin:/, '').replace(/^theme:/, __('Theme:') + ' ').replace(/^mu-plugin:/, 'MU: ');
            return '<div class="ases-hbar__row"><div class="ases-hbar__label"><span>' + esc(label) + '</span><span>' + num(s.total) + '</span></div><div class="ases-hbar__track"><span style="width:' + Math.max(3, Math.round(s.total / max * 100)) + '%"></span></div></div>';
        }).join('') + '</div>';
    }
    function byConnHtml(map) {
        var ids = Object.keys(map || {});
        if (!ids.length) { return '<p class="ases-muted ases-mb0">' + __('No data yet.') + '</p>'; }
        return '<table class="ases-table-kv">' + ids.map(function (id) {
            return '<tr><th>' + esc(connTitle(id) || '—') + '</th><td><span style="color:var(--ases-success-fg)">' + num(map[id].sent) + '</span> · <span style="color:var(--ases-danger-fg)">' + num(map[id].failed) + '</span></td></tr>';
        }).join('') + '</table>';
    }
    function heatmapHtml(grid) {
        var days = [__('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat'), __('Sun')];
        var max = 0;
        grid.forEach(function (row) { row.forEach(function (v) { if (v > max) { max = v; } }); });
        var html = '<div class="ases-heatmap"><div class="ases-heatmap__grid">';
        grid.forEach(function (row, d) {
            html += '<span class="ases-heatmap__day">' + days[d] + '</span>';
            row.forEach(function (v, h) {
                var lvl = !v ? 0 : Math.min(4, Math.ceil(v / max * 4));
                html += '<span class="ases-heatmap__cell" data-l="' + lvl + '" title="' + days[d] + ' ' + String(h).padStart(2, '0') + ':00 — ' + esc(_n('%d email', '%d emails', v)) + '"></span>';
            });
        });
        html += '<span></span>';
        for (var h = 0; h < 24; h++) { html += '<span class="ases-heatmap__hour">' + (h % 3 === 0 ? h + 'h' : '') + '</span>'; }
        html += '</div><div class="ases-heatmap__legend">' + __('Less') + ' <span data-l="0"></span><span data-l="1"></span><span data-l="2"></span><span data-l="3"></span><span data-l="4"></span> ' + __('More') + '</div></div>';
        return html;
    }

    function accountPlaceholder() {
        if (!state.accountConn) {
            return '<p class="ases-muted">' + __('Add IAM keys to a connection (required for API connections) to see your daily quota, maximum send rate and whether your account is still in the sandbox.') + '</p>' +
                (conns().length ? '<a class="ases-btn ases-btn--sm" href="#/settings/edit/' + esc(conns()[0].id) + '">' + icon('key') + ' ' + __('Add IAM keys') + '</a>' : '<a class="ases-btn ases-btn--sm" href="#/settings/new">' + __('Add connection') + '</a>');
        }
        return '<div class="ases-skeleton" style="width:60%;margin-bottom:12px"></div><div class="ases-skeleton" style="margin-bottom:12px"></div><div class="ases-skeleton" style="width:80%"></div>';
    }

    function quotaHtml(a) {
        var q = a.SendQuota || {};
        var max = q.Max24HourSend || 0, sent = q.SentLast24Hours || 0;
        var pct = max ? Math.min(100, Math.round(sent / max * 100)) : 0;
        var sandbox = a.ProductionAccessEnabled === false;
        return '<div class="ases-between" style="margin-bottom:6px"><span class="ases-muted ases-small">' + __('Sent in the last 24 h') + '</span><strong>' + num(sent) + ' / ' + num(max) + '</strong></div>' +
            '<div class="ases-meter ' + (pct > 90 ? 'is-bad' : (pct > 70 ? 'is-warn' : '')) + '"><span style="width:' + pct + '%"></span></div>' +
            '<table class="ases-table-kv ases-mt">' +
            '<tr><th>' + __('Maximum send rate') + '</th><td>' + esc(__f('%s emails/sec', num(q.MaxSendRate))) + '</td></tr>' +
            '<tr><th>' + __('Access') + '</th><td>' + (sandbox ? '<span class="ases-badge ases-badge--warning">Sandbox</span>' : '<span class="ases-badge ases-badge--success">' + __('Production') + '</span>') + '</td></tr>' +
            '<tr><th>' + __('Sending') + '</th><td>' + (a.SendingEnabled === false ? '<span class="ases-badge ases-badge--danger">' + __('Paused') + '</span>' : '<span class="ases-badge ases-badge--success">' + __('Enabled') + '</span>') + '</td></tr>' +
            '<tr><th>' + __('Status') + '</th><td>' + esc(a.EnforcementStatus || '—') + '</td></tr>' +
            '</table>' +
            (sandbox ? '<div class="ases-mt">' + alertBox('warning', __('Your account is in the <strong>sandbox</strong>: you can only send to verified addresses.') + ' <a href="https://docs.aws.amazon.com/ses/latest/dg/request-production-access.html" target="_blank" rel="noopener">' + __('Request production access') + '</a>') + '</div>' : '') +
            '<p class="ases-small ases-mt ases-mb0"><a href="https://console.aws.amazon.com/support/home#/case/create?issueType=service-limit-increase" target="_blank" rel="noopener">' + __('Increase sending limits') + '</a></p>';
    }

    function loadAccount(refresh) {
        var el = $('#ases-account-body');
        if (!el || !state.accountConn) { return; }
        el.innerHTML = accountPlaceholder();
        api('/connections/' + state.accountConn + '/account' + (refresh ? '?refresh=1' : '')).then(function (a) {
            el = $('#ases-account-body');
            if (el) { el.innerHTML = quotaHtml(a); }
        }).catch(function (e) {
            el = $('#ases-account-body');
            if (el) { el.innerHTML = alertBox('danger', esc(errMsg(e))) + '<p class="ases-mt ases-mb0"><a href="#/settings/edit/' + esc(state.accountConn) + '">' + __('Review IAM keys') + '</a></p>'; }
        });
    }

    /* SVG chart */
    var chartResize;
    function drawChart() {
        var box = $('#ases-chart');
        if (!box || !dashData) { return; }
        var data = dashData.series;
        var W = box.clientWidth || 600, H = box.clientHeight || 260;
        var pad = { t: 10, r: 10, b: 26, l: 36 };
        var iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
        var maxV = Math.max(4, Math.max.apply(null, data.map(function (p) { return Math.max(p.sent, p.failed); })));
        var step = niceStep(maxV / 4);
        var top = Math.ceil(maxV / step) * step;
        var n = data.length;
        var x = function (i) { return pad.l + (n === 1 ? iw / 2 : i * iw / (n - 1)); };
        var y = function (v) { return pad.t + ih - v / top * ih; };
        function barW() { return Math.max(2, Math.min(28, iw / n * 0.7)); }
        function barX(i) { return pad.l + (i + 0.5) * iw / n - barW() / 2; }
        var isBar = state.chartType === 'bar';
        var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + __('Sent and failed emails per day') + '"><g class="grid">';
        var v;
        for (v = 0; v <= top; v += step) { svg += '<line x1="' + pad.l + '" x2="' + (W - pad.r) + '" y1="' + y(v) + '" y2="' + y(v) + '"/>'; }
        svg += '</g><g class="axis">';
        for (v = 0; v <= top; v += step) { svg += '<text x="' + (pad.l - 8) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + '</text>'; }
        var every = Math.ceil(n / Math.max(2, Math.floor(iw / 64)));
        data.forEach(function (p, i) {
            if (i % every === 0 || i === n - 1) {
                svg += '<text x="' + (isBar ? barX(i) + barW() / 2 : x(i)) + '" y="' + (H - 6) + '" text-anchor="middle">' + esc(shortDay(p.date)) + '</text>';
            }
        });
        svg += '</g>';
        if (isBar) {
            data.forEach(function (p, i) {
                var bw = barW(), bx = barX(i), hs = ih * p.sent / top, hf = ih * p.failed / top;
                svg += '<rect class="bar-sent" x="' + bx + '" y="' + (pad.t + ih - hs - hf) + '" width="' + bw + '" height="' + hs + '" rx="2"/>';
                if (hf) { svg += '<rect class="bar-failed" x="' + bx + '" y="' + (pad.t + ih - hf) + '" width="' + bw + '" height="' + hf + '" rx="2"/>'; }
            });
        } else {
            ['sent', 'failed'].forEach(function (k) {
                var pts = data.map(function (p, i) { return x(i) + ',' + y(p[k]); });
                svg += '<path class="area-' + k + '" d="M' + x(0) + ',' + y(0) + ' L' + pts.join(' L') + ' L' + x(n - 1) + ',' + y(0) + ' Z"/>';
                svg += '<path class="line-' + k + '" d="M' + pts.join(' L') + '"/>';
            });
        }
        svg += '<line class="hover-line" x1="0" x2="0" y1="' + pad.t + '" y2="' + (pad.t + ih) + '" style="display:none"/>';
        svg += '<rect x="' + pad.l + '" y="' + pad.t + '" width="' + iw + '" height="' + ih + '" fill="transparent" class="hit"/></svg><div class="ases-chart-tip" style="display:none"></div>';
        box.innerHTML = svg;

        var tip = $('.ases-chart-tip', box), hl = $('.hover-line', box), hit = $('.hit', box);
        hit.addEventListener('mousemove', function (e) {
            var rect = box.getBoundingClientRect();
            var mx = (e.clientX - rect.left) * (W / rect.width);
            var i = isBar ? Math.floor((mx - pad.l) / (iw / n)) : Math.round((mx - pad.l) / (iw / Math.max(1, n - 1)));
            i = Math.max(0, Math.min(n - 1, i));
            var p = data[i];
            var px = isBar ? barX(i) + barW() / 2 : x(i);
            hl.setAttribute('x1', px); hl.setAttribute('x2', px); hl.style.display = '';
            tip.style.display = '';
            tip.style.left = (px / W * rect.width) + 'px';
            tip.style.top = (y(Math.max(p.sent, p.failed)) / H * rect.height) + 'px';
            tip.innerHTML = '<b>' + esc(fmtDate(p.date, false)) + '</b><div><span style="color:var(--ases-chart-sent)">' + __('Sent') + '</span><strong>' + p.sent + '</strong></div><div><span style="color:var(--ases-chart-failed)">' + __('Failed') + '</span><strong>' + p.failed + '</strong></div>';
        });
        hit.addEventListener('mouseleave', function () { tip.style.display = 'none'; hl.style.display = 'none'; });
    }
    function niceStep(raw) {
        var p = Math.pow(10, Math.floor(Math.log10(Math.max(1, raw))));
        var f = raw / p;
        return Math.max(1, (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p);
    }
    window.addEventListener('resize', function () {
        clearTimeout(chartResize);
        chartResize = setTimeout(function () { if (currentRoute().name === '') { drawChart(); } }, 150);
    });

    /* =================================================================
       Settings
       ================================================================= */

    var SETTINGS_MENU = [
        ['connections', __('Connections'), 'layers'],
        ['general', __('General & logging'), 'settings'],
        ['tools', __('Tools'), 'tool']
    ];
    var SETTINGS = {};

    VIEWS.settings = function (sub, arg) {
        sub = sub || 'connections';
        if (sub === 'new' || sub === 'edit') { return connectionEditor(sub === 'edit' ? arg : null); }
        if (sub === 'info') { return connectionInfo(arg); }
        if (!SETTINGS[sub]) { location.hash = '#/settings'; return; }
        view.innerHTML = pageHead(__('Settings'), __('Manage your Amazon SES connections and how the plugin behaves.')) +
            '<div class="ases-grid ases-grid--side"><nav class="ases-sidemenu">' + SETTINGS_MENU.map(function (m) {
                return '<a href="#/settings/' + m[0] + '" class="' + (m[0] === sub ? 'is-active' : '') + '">' + icon(m[2]) + esc(m[1]) + '</a>';
            }).join('') + '</nav><div id="ases-settings-pane"></div></div>';
        SETTINGS[sub]($('#ases-settings-pane', view));
    };

    /* ---------- Connections list ---------- */

    SETTINGS.connections = function (pane) {
        var list = conns(), r = state.settings.routing;
        var rows = list.map(function (c) {
            var role = '';
            if (c.id === r.default) { role += '<span class="ases-badge ases-badge--success ases-badge--plain">' + __('Default') + '</span> '; }
            if (c.id === r.fallback) { role += '<span class="ases-badge ases-badge--warning ases-badge--plain">' + __('Fallback') + '</span> '; }
            if (!c.ready) { role += '<span class="ases-badge ases-badge--danger ases-badge--plain">' + __('Incomplete') + '</span> '; }
            if (c.health && c.health.status === 'error') { role += '<span class="ases-badge ases-badge--danger">' + __('Needs attention') + '</span> '; }
            return '<div class="ases-conn">' +
                '<div class="ases-conn__icon">' + icon(c.transport === 'api' ? 'cloud' : 'server') + '</div>' +
                '<div class="ases-conn__main"><div class="ases-flex"><strong>' + esc(c.title) + '</strong>' + transportBadge(c) + '<span class="ases-muted ases-small">' + esc(c.region) + '</span></div>' +
                '<div class="ases-conn__meta">' + esc(c.sender_email || __('No sender')) + (c.senders && c.senders.length ? ' · ' + _n('+%d sender', '+%d senders', c.senders.length) : '') + '</div>' +
                (role ? '<div class="ases-flex" style="margin-top:6px">' + role + '</div>' : '') + '</div>' +
                '<div class="ases-conn__actions">' +
                '<a class="ases-btn ases-btn--sm" href="#/settings/info/' + esc(c.id) + '">' + icon('info') + ' Info</a>' +
                '<a class="ases-btn ases-btn--sm" href="#/settings/edit/' + esc(c.id) + '">' + __('Edit') + '</a>' +
                '<button class="ases-btn ases-btn--sm" data-senders="' + esc(c.id) + '">' + __('Senders') + '</button>' +
                '<button class="ases-btn ases-btn--sm" data-test-conn="' + esc(c.id) + '">' + icon('plug') + ' ' + __('Test') + '</button>' +
                '<button class="ases-btn ases-btn--sm ases-btn--danger" data-del-conn="' + esc(c.id) + '" aria-label="' + __('Delete') + '">' + icon('trash') + '</button>' +
                '</div></div>';
        }).join('');

        var opts = list.map(function (c) { return [c.id, c.title + ' — ' + c.sender_email]; });

        pane.innerHTML = '<div class="ases-stack">' +
            '<div class="ases-card"><div class="ases-card__head"><div><h3>' + icon('layers') + ' ' + __('Active connections') + '</h3><p>' + __('Each connection sends through SMTP or the SES API with its own sender.') + '</p></div><a class="ases-btn ases-btn--primary" href="#/settings/new">+ ' + __('Add connection') + '</a></div>' +
            (list.length ? '<div class="ases-conns">' + rows + '</div>' : emptyState('layers', __('No connections yet'), __('Create your first Amazon SES connection to start sending.'), '<a class="ases-btn ases-btn--brand" href="#/settings/new">' + __('Add connection') + '</a>')) +
            '</div>' +
            (list.length ? card(icon('route') + ' ' + __('Routing'), __('How the plugin picks the connection for each email.'),
                '<div class="ases-form ases-form--2" id="ases-routing">' +
                field({ k: 'default', label: __('Default connection'), type: 'select', value: r.default, options: opts, help: __('Used when the email sender (From) does not match any connection.') }) +
                field({ k: 'fallback', label: __('Fallback connection'), type: 'select', value: r.fallback, options: [['', __('None')]].concat(opts.filter(function (o) { return o[0] !== r.default; })).concat([['php_mail', __('Server PHP mail()')]]), help: __('If the chosen connection fails, the email is retried here automatically.') }) +
                '</div><div class="ases-mt">' + alertBox('info', __('If the From of an email matches the main sender or an additional sender of a connection, it is sent through that connection. If it matches none, the default connection is used (applying its “Force sender email”).')) + '</div>',
                '<button class="ases-btn ases-btn--primary" data-save-routing>' + __('Save routing') + '</button>') : '') +
            '</div>';

        on(pane, 'click', '[data-save-routing]', function (e, b) {
            var box = $('#ases-routing', pane);
            saveSection('routing', collect(box), b, box).then(function () { router(); }).catch(function () {});
        });
        on(pane, 'click', '[data-test-conn]', function (e, b) { testConnection({ id: b.getAttribute('data-test-conn') }, b); });
        on(pane, 'click', '[data-senders]', function (e, b) { sendersModal(b.getAttribute('data-senders')); });
        on(pane, 'click', '[data-del-conn]', function (e, b) {
            var c = connById(b.getAttribute('data-del-conn'));
            confirmBox(__('Delete connection'), __f('Delete the connection “%s”? Emails from its senders will go through the default connection.', c.title), __('Delete'), true).then(function (ok) {
                if (!ok) { return; }
                api('/connections/delete', { method: 'POST', data: { id: c.id } }).then(function (s) { state.settings = s; toast(__('Connection deleted')); router(); }).catch(function (err) { toast(errMsg(err), 'error'); });
            });
        });
    };

    function testConnection(data, btn) {
        busy(btn, true);
        return api('/connections/test', { method: 'POST', data: data }).then(function (r) {
            busy(btn, false);
            modal({
                title: r.success ? __('Connection successful') : __('The test failed'),
                body: (r.checks || []).map(function (ch) { return alertBox(ch.success ? 'success' : 'danger', '<strong>' + esc(ch.label) + ':</strong> ' + esc(ch.message)); }).join('<div style="height:8px"></div>') +
                    (r.log && r.log.length ? '<div class="ases-mt"><p class="ases-label">' + esc(__f('Transcript (%s ms)', r.time)) + '</p>' + transcript(r.log) + '</div>' : ''),
                foot: '<button class="ases-btn ases-btn--primary" data-close autofocus>' + __('Close') + '</button>'
            });
            return r;
        }).catch(function (err) { busy(btn, false); toast(errMsg(err), 'error'); });
    }

    /* ---------- Additional senders ---------- */

    function sendersModal(id) {
        var c = connById(id);
        var list = (c.senders || []).slice();
        var verified = { domains: [], emails: [] };
        var m = modal({
            title: __('Additional senders') + ' — ' + esc(c.title),
            body: '<p class="ases-muted">' + __('Emails sent from these addresses will go out through this connection.') + ' ' + (c.has_iam ? __('SES is checked to make sure they belong to a verified identity.') : __('Add IAM keys to the connection to validate that they are verified in SES.')) + '</p>' +
                '<div class="ases-field"><label>' + __('Main sender') + '</label><div class="ases-chip-list"><span class="ases-chip">' + esc(c.sender_email) + '</span></div></div>' +
                '<div class="ases-field ases-mt"><label>' + __('Additional senders') + '</label><div class="ases-chip-list" data-list></div></div>' +
                '<div class="ases-input-group ases-mt"><input class="ases-input" type="email" list="ases-verified-list" placeholder="' + __('new') + '@' + esc((c.sender_email.split('@')[1]) || __('yourdomain.com')) + '" data-new><button class="ases-btn" data-add>' + __('Add') + '</button></div><datalist id="ases-verified-list"></datalist><p class="ases-help ases-muted" data-verified></p>',
            foot: '<button class="ases-btn" data-close>' + __('Cancel') + '</button><button class="ases-btn ases-btn--primary" data-save>' + __('Save senders') + '</button>'
        });
        function draw() {
            $('[data-list]', m.el).innerHTML = list.length ? list.map(function (e, i) {
                return '<span class="ases-chip">' + esc(e) + '<button type="button" data-rm="' + i + '" aria-label="' + __('Remove') + '">' + icon('x') + '</button></span>';
            }).join('') : '<span class="ases-muted ases-small">' + __('None yet.') + '</span>';
        }
        draw();
        if (c.has_iam) {
            api('/connections/' + id + '/info').then(function (info) {
                verified.domains = info.verified_domains || [];
                verified.emails = info.verified_emails || [];
                $('#ases-verified-list').innerHTML = verified.emails.map(function (e) { return '<option value="' + esc(e) + '">'; }).join('');
                if (verified.domains.length) { $('[data-verified]', m.el).innerHTML = __('Verified domains:') + ' <strong>' + verified.domains.map(esc).join(', ') + '</strong>'; }
            }).catch(function () {});
        }
        on(m.el, 'click', '[data-rm]', function (e, b) { list.splice(+b.getAttribute('data-rm'), 1); draw(); });
        function add() {
            var inp = $('[data-new]', m.el), v = inp.value.trim().toLowerCase();
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { toast(__('Invalid email'), 'error'); return; }
            if (list.indexOf(v) < 0 && v !== c.sender_email) { list.push(v); }
            inp.value = ''; draw();
        }
        $('[data-add]', m.el).addEventListener('click', add);
        $('[data-new]', m.el).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        $('[data-save]', m.el).addEventListener('click', function (e) {
            var b = e.currentTarget;
            busy(b, true);
            api('/connections/' + id + '/senders', { method: 'POST', data: { senders: list } }).then(function (s) {
                state.settings = s; busy(b, false); m.close(); toast(__('Senders saved')); router();
            }).catch(function (err) { busy(b, false); toast(errMsg(err), 'error'); });
        });
    }

    /* ---------- Connection editor / wizard ---------- */

    var PORTS = [['587', __('587 — STARTTLS (recommended)')], ['2587', '2587 — STARTTLS'], ['465', __('465 — Implicit SSL/TLS')], ['2465', __('2465 — Implicit SSL/TLS')], ['25', __('25 — STARTTLS (often blocked)')]];

    function autoHost(region) { return 'email-smtp.' + region + '.amazonaws.com'; }
    /** The region's own server is stored as empty, so it keeps following the region. */
    function normalizeHost(d) {
        d.host = (d.host || '').trim();
        if (d.host === autoHost(d.region)) { d.host = ''; }
    }

    function connectionEditor(id) {
        var isNew = !id;
        var c = isNew ? Object.assign({
            id: '', title: '', transport: 'smtp', region: 'us-east-1', key_store: 'db', host: '', port: 587, encryption: 'tls', username: '', access_key: '', timeout: 15,
            sender_email: conns().length ? '' : (D.user.email || ''), sender_name: D.siteName, force_from_email: true, force_from_name: false, set_return_path: true, reply_to: '', config_set: '', message_tags: '', has_password: false, has_secret: false
        }, state.prefill || {}) : connById(id);
        state.prefill = null;
        if (!c) { location.hash = '#/settings'; return; }
        var meta = state.settings.meta;
        var step = 1;

        var stepsNav = isNew ? '<ol class="ases-wizard">' + [__('Sending method'), __('Credentials'), __('Sender'), __('Advanced')].map(function (s, i) {
            return '<li data-step-nav="' + (i + 1) + '"><span>' + (i + 1) + '</span>' + s + '</li>';
        }).join('') + '</ol>' : '';

        var wpcSnippet = "define( 'ASES_SMTP_USERNAME', 'AKIA...' );      // SMTP\ndefine( 'ASES_SMTP_PASSWORD', '...' );\ndefine( 'ASES_AWS_ACCESS_KEY_ID', 'AKIA...' );  // API / IAM\ndefine( 'ASES_AWS_SECRET_ACCESS_KEY', '...' );\n// define( 'ASES_SMTP_REGION', 'us-east-1' );";

        view.innerHTML = pageHead(isNew ? __('New Amazon SES connection') : __('Edit connection'), isNew ? __('Follow the steps to connect WordPress to Amazon SES.') : esc(c.title), null, ['#/settings', __('Back to connections')]) +
            stepsNav +
            '<div class="ases-stack" id="ases-editor">' +
            '<section data-step="1">' + card('<span class="ases-step-num">1</span> ' + __('Sending method'), __('Choose how WordPress will talk to Amazon SES.'),
                radioCards('transport', c.transport, [
                    ['smtp', __('Amazon SES SMTP'), __('Uses the SMTP credentials from the SES console. Ports 587/465/2587/2465.')],
                    ['api', __('Amazon SES API (HTTPS)'), __('Sends through the v2 API on port 443. Ideal if your host blocks SMTP. Requires IAM keys.')]
                ]) +
                '<div class="ases-form ases-mt">' + field({ k: 'title', label: __('Connection name'), value: c.title, placeholder: __('e.g. SES production'), help: __('Only used to identify it inside the plugin.') }) + '</div>') + '</section>' +

            '<section data-step="2">' + card('<span class="ases-step-num">2</span> ' + __('Credentials'), '',
                '<div class="ases-form">' +
                '<div class="ases-field"><span class="ases-label">' + __('Where to store the credentials') + '</span>' + radioCards('key_store', c.key_store, [
                    ['db', __('Database'), __('Encrypted with AES-256 using the keys in your wp-config.')],
                    ['wp_config', __('wp-config.php file'), __('More secure: they are never stored in the database.')]
                ]) + '</div>' +
                '<div class="ases-form ases-form--2">' +
                field({ k: 'region', label: __('AWS region'), type: 'select', value: c.region, options: regionOptions(), help: __('The region where you verified your identities and created the credentials.') }) +
                '<div data-smtp-only>' + field({ k: 'host', label: __('SMTP server'), value: c.host || autoHost(c.region), mono: true, addon: '<button type="button" class="ases-btn" data-host-reset title="' + __('Reset to the region server') + '">' + icon('refresh') + '</button>', help: __('Filled in from the region. You can change it (e.g. FIPS or VPC endpoints).') }) + '</div>' +
                '</div>' +
                '<div class="ases-form ases-form--2" data-smtp-only>' +
                field({ k: 'port', label: __('Port'), type: 'select', value: String(c.port), options: PORTS }) +
                field({ k: 'encryption', label: __('Encryption'), type: 'select', value: c.encryption, options: [['tls', 'STARTTLS (TLS)'], ['ssl', __('Implicit SSL/TLS')], ['none', __('None (not recommended)')]] }) +
                '</div>' +
                '<div class="ases-form ases-form--2" data-smtp-only data-db-only>' +
                field({ k: 'username', label: __('SMTP username'), value: c.username, mono: true, autocomplete: 'off', placeholder: 'AKIAXXXXXXXXXXXXXXXX' }) +
                field({ k: 'password', label: __('SMTP password'), type: 'password', value: c._password || '', mono: true, autocomplete: 'new-password', placeholder: c.has_password ? __('•••••••••••• (saved)') : __('SES SMTP password'), help: meta.encryption ? __('Stored encrypted and never shown again.') : __('OpenSSL is not available: it will be stored encoded, not encrypted.') }) +
                '</div>' +
                '<div data-db-only><p class="ases-section-title" data-iam-title></p><div class="ases-form ases-form--2 ases-mt">' +
                field({ k: 'access_key', label: 'Access Key ID', value: c.access_key, mono: true, autocomplete: 'off', placeholder: 'AKIAXXXXXXXXXXXXXXXX' }) +
                field({ k: 'secret_key', label: 'Secret Access Key', type: 'password', mono: true, autocomplete: 'new-password', placeholder: c.has_secret ? __('•••••••••••• (saved)') : '' }) +
                '</div><p class="ases-help ases-muted" data-iam-help></p></div>' +
                '<div data-wp-only>' + alertBox(meta.wp_config.ASES_SMTP_USERNAME || meta.wp_config.ASES_AWS_ACCESS_KEY_ID ? 'success' : 'warning', __('Add these constants to <code>wp-config.php</code> (above “That\'s all, stop editing!”). All connections in wp-config mode share these constants.')) + '<div class="ases-mt">' + codebox(wpcSnippet) + '</div></div>' +
                '</div>', '<button class="ases-btn" data-test>' + icon('plug') + ' ' + __('Test credentials') + '</button>') + '</section>' +

            '<section data-step="3">' + card('<span class="ases-step-num">3</span> ' + __('Sender'), __('SES only accepts senders from verified domains or emails.'),
                '<div class="ases-form ases-form--2">' +
                field({ k: 'sender_email', label: __('Sender email (From)'), type: 'email', value: c.sender_email, placeholder: __('hello@yourdomain.com') }) +
                field({ k: 'sender_name', label: __('Sender name'), value: c.sender_name }) +
                field({ k: 'reply_to', label: __('Reply to (Reply-To)'), type: 'email', value: c.reply_to, optional: true, help: __('Only when the email does not have its own Reply-To.') }) +
                '</div><hr class="ases-divider" style="margin:20px 0">' +
                toggle({ k: 'force_from_email', label: __('Force sender email (recommended)'), value: c.force_from_email, help: __('If a plugin uses a From that does not belong to this connection, it is replaced with the sender above. Prevents SES rejections.') }) +
                toggle({ k: 'force_from_name', label: __('Force sender name'), value: c.force_from_name, help: __('Always use the name above.') }) +
                toggle({ k: 'set_return_path', label: __('Use the sender as Return-Path'), value: c.set_return_path, help: __('Bounces return to the sender address (SMTP only).') })) + '</section>' +

            '<section data-step="4">' + card('<span class="ases-step-num">4</span> ' + __('Advanced options'), __('Optional.'),
                '<div class="ases-form ases-form--2">' +
                field({ k: 'config_set', label: 'Configuration Set', value: c.config_set, optional: true, mono: true, placeholder: 'my-config-set', help: __('Required to publish events (deliveries, opens, clicks) to SNS, CloudWatch or Firehose.') }) +
                '<div data-smtp-only>' + field({ k: 'timeout', label: __('SMTP timeout (seconds)'), type: 'number', value: c.timeout }) + '</div>' +
                field({ k: 'message_tags', label: __('Message tags'), type: 'textarea', value: c.message_tags, optional: true, mono: true, full: true, placeholder: 'app=wordpress\nenv=production', help: __('One per line: <code>name=value</code>.') }) +
                '</div>') + '</section>' +

            '<div class="ases-card"><div class="ases-card__foot ases-card__foot--between" style="border-top:0;border-radius:var(--ases-radius)">' +
            '<div class="ases-flex">' + (isNew ? '<button class="ases-btn" data-prev>' + __('Previous') + '</button>' : '<a class="ases-btn" href="#/settings">' + __('Cancel') + '</a>') + '</div>' +
            '<div class="ases-flex">' + (isNew ? '<button class="ases-btn ases-btn--primary" data-next>' + __('Next') + '</button>' : '') + '<button class="ases-btn ases-btn--primary" data-save>' + (isNew ? __('Create connection') : __('Save changes')) + '</button></div>' +
            '</div></div>' +
            '</div>';

        var ed = $('#ases-editor', view);
        bindRadioCards(ed);

        function val(k) { var d = collect(ed); return d[k]; }
        function sync() {
            var t = val('transport'), ks = val('key_store');
            $$('[data-smtp-only]', ed).forEach(function (el) { el.style.display = t === 'smtp' ? '' : 'none'; });
            $$('[data-db-only]', ed).forEach(function (el) { el.style.display = ks === 'db' && (t === 'smtp' || !el.hasAttribute('data-smtp-only')) ? '' : 'none'; });
            $$('[data-wp-only]', ed).forEach(function (el) { el.style.display = ks === 'wp_config' ? '' : 'none'; });
            $('[data-iam-title]', ed).textContent = t === 'api' ? __('IAM keys (required)') : __('IAM keys (optional)');
            $('[data-iam-help]', ed).innerHTML = t === 'api'
                ? __('The IAM user needs <code>ses:SendEmail</code> and <code>ses:SendRawEmail</code>. Add <code>ses:GetAccount</code> and <code>ses:ListEmailIdentities</code> to see quota and identities.')
                : __('With them you can see the quota and sandbox status, manage identities and validate senders. Policy in <a href="#/settings/tools">Tools</a>.');
            // Follow the region unless the user typed a custom server.
            var hostInput = $('[data-k="host"]', ed), region = val('region');
            if (hostInput && (hostInput.value.trim() === '' || hostInput.value.trim() === autoHost(lastRegion))) {
                hostInput.value = autoHost(region);
            }
            lastRegion = region;
        }
        var lastRegion = c.region;
        sync();
        on(ed, 'click', '[data-host-reset]', function () { $('[data-k="host"]', ed).value = autoHost(val('region')); });
        on(ed, 'change', '[data-k="transport"], [data-k="key_store"], [data-k="region"]', sync);
        on(ed, 'change', '[data-k="port"]', function (e, el) {
            $('[data-k="encryption"]', ed).value = (el.value === '465' || el.value === '2465') ? 'ssl' : 'tls';
        });

        function showStep(n) {
            if (!isNew) { return; }
            step = n;
            $$('section[data-step]', ed).forEach(function (s) { s.style.display = +s.getAttribute('data-step') === n ? '' : 'none'; });
            $$('[data-step-nav]', view).forEach(function (li) {
                var k = +li.getAttribute('data-step-nav');
                li.classList.toggle('is-active', k === n);
                li.classList.toggle('is-done', k < n);
            });
            $('[data-prev]', view).style.visibility = n === 1 ? 'hidden' : '';
            $('[data-next]', view).style.display = n === 4 ? 'none' : '';
            $('[data-save]', view).style.display = n >= 3 ? '' : 'none';
            window.scrollTo(0, 0);
        }
        function stepOk(n) {
            var d = collect(ed), msg = '';
            if (n === 2 && d.key_store === 'db') {
                if (d.transport === 'smtp' && (!d.username || (!d.password && !c.has_password))) { msg = __('Enter the SMTP username and password.'); }
                if (d.transport === 'api' && (!d.access_key || (!d.secret_key && !c.has_secret))) { msg = __('Enter the Access Key and the Secret Key.'); }
            }
            if (n === 3 && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.sender_email)) { msg = __('Enter a valid sender email.'); }
            if (msg) { toast(msg, 'error'); return false; }
            return true;
        }
        if (isNew) {
            showStep(1);
            on(view, 'click', '[data-next]', function () { if (stepOk(step)) { showStep(step + 1); } });
            on(view, 'click', '[data-prev]', function () { showStep(Math.max(1, step - 1)); });
            on(view, 'click', '[data-step-nav]', function (e, li) { var n = +li.getAttribute('data-step-nav'); if (n < step) { showStep(n); } });
        }

        on(view, 'click', '[data-test]', function (e, b) {
            var d = collect(ed);
            d.id = c.id;
            normalizeHost(d);
            testConnection(d, b);
        });
        on(view, 'click', '[data-save]', function (e, b) {
            if (isNew && !stepOk(3)) { return; }
            var d = collect(ed);
            d.id = c.id;
            normalizeHost(d);
            busy(b, true);
            api('/connections', { method: 'POST', data: d }).then(function (r) {
                state.settings = r.settings;
                busy(b, false);
                toast(isNew ? __('Connection created') : __('Connection saved'));
                location.hash = '#/settings/info/' + r.id;
            }).catch(function (err) {
                busy(b, false);
                showErrors(ed, err);
                toast(errMsg(err), 'error');
                if (isNew && err.data && err.data.fields) {
                    var first = $('.ases-field.has-error', ed);
                    var sec = first && first.closest('section[data-step]');
                    if (sec) { showStep(+sec.getAttribute('data-step')); }
                }
            });
        });
    }

    /* ---------- Connection info ---------- */

    function connectionInfo(id) {
        var c = connById(id);
        if (!c) { location.hash = '#/settings'; return; }
        var r = state.settings.routing;
        var role = (c.id === r.default ? '<span class="ases-badge ases-badge--success ases-badge--plain">' + __('Default') + '</span> ' : '') + (c.id === r.fallback ? '<span class="ases-badge ases-badge--warning ases-badge--plain">' + __('Fallback') + '</span>' : '');

        view.innerHTML = pageHead(c.title, transportBadge(c) + ' ' + esc(c.region) + ' ' + role,
            '<a class="ases-btn" href="#/test?c=' + esc(c.id) + '">' + icon('send') + ' ' + __('Send test') + '</a><button class="ases-btn" data-test>' + icon('plug') + ' ' + __('Test') + '</button><a class="ases-btn ases-btn--primary" href="#/settings/edit/' + esc(c.id) + '">' + __('Edit') + '</a>',
            ['#/settings', __('Back to connections')]) +
            (c.health && c.health.status === 'error' ? alertBox('danger', '<strong>' + esc(__f('Last error (%s):', fmtDate(c.health.time))) + '</strong> ' + esc(c.health.message)) + '<div style="height:20px"></div>' : '') +
            '<div class="ases-grid ases-grid--2" style="align-items:start"><div class="ases-stack">' +
            card(__('Connection details'), '', '<table class="ases-table-kv">' +
                '<tr><th>' + __('Method') + '</th><td>' + (c.transport === 'api' ? __('SES API v2 (HTTPS)') : 'SMTP') + '</td></tr>' +
                (c.transport === 'smtp' ? '<tr><th>' + __('Server') + '</th><td class="ases-mono">' + esc(c.effective_host) + ':' + esc(c.port) + ' (' + esc(String(c.encryption).toUpperCase()) + ')</td></tr>' : '<tr><th>Endpoint</th><td class="ases-mono">email.' + esc(c.region) + '.amazonaws.com</td></tr>') +
                '<tr><th>' + __('Credentials') + '</th><td>' + (c.key_store === 'wp_config' ? 'wp-config.php' : __('Database (encrypted)')) + '</td></tr>' +
                '<tr><th>' + __('IAM keys') + '</th><td>' + (c.has_iam ? __('Configured') : 'No') + '</td></tr>' +
                '<tr><th>' + __('Sender') + '</th><td>' + esc(c.sender_name) + ' &lt;' + esc(c.sender_email) + '&gt;</td></tr>' +
                '<tr><th>' + __('Force sender') + '</th><td>' + (c.force_from_email ? __('Yes') : 'No') + '</td></tr>' +
                '<tr><th>' + __('Force name') + '</th><td>' + (c.force_from_name ? __('Yes') : 'No') + '</td></tr>' +
                (c.config_set ? '<tr><th>Configuration Set</th><td class="ases-mono">' + esc(c.config_set) + '</td></tr>' : '') +
                '<tr><th>' + __('Valid senders') + '</th><td>' + [c.sender_email].concat(c.senders || []).map(esc).join('<br>') + '</td></tr>' +
                '</table>', '<button class="ases-btn ases-btn--sm" data-senders>' + __('Manage additional senders') + '</button>') +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + __('Last 30 days') + '</h3></div><div class="ases-card__body" id="ases-conn-stats"><div class="ases-skeleton"></div></div></div>' +
            '</div><div class="ases-stack">' +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + icon('server') + ' ' + __('Sending quota') + '</h3>' + (c.has_iam ? '<button class="ases-btn ases-btn--xs" data-refresh aria-label="' + __('Refresh') + '">' + icon('refresh') + '</button>' : '') + '</div><div class="ases-card__body" id="ases-conn-quota">' +
            (c.has_iam ? '<div class="ases-skeleton" style="margin-bottom:10px"></div><div class="ases-skeleton" style="width:70%"></div>' : alertBox('info', __('Add IAM keys to this connection to see the quota and sandbox status and to manage identities.') + ' <a href="#/settings/edit/' + esc(c.id) + '">' + __('Edit connection') + '</a>')) +
            '</div></div>' +
            '</div></div>' +
            (c.has_iam ? '<div style="height:20px"></div><div class="ases-card"><div class="ases-card__head"><div><h3>' + icon('globe') + ' ' + esc(__f('Verified identities (%s)', c.region)) + '</h3><p>' + __('Domains and emails this account can send from.') + '</p></div></div><div id="ases-identities"><div class="ases-loading"><span class="ases-spinner"></span></div></div>' +
                '<div class="ases-card__foot ases-card__foot--between"><div class="ases-input-group" style="flex:1;max-width:460px"><input class="ases-input" data-new-identity placeholder="' + __('yourdomain.com or hello@yourdomain.com') + '"><button class="ases-btn ases-btn--primary" data-add-identity>' + __('Verify') + '</button></div></div>' +
                '<div id="ases-identity-result" style="padding:0 20px"></div></div>' : '');

        on(view, 'click', '[data-test]', function (e, b) { testConnection({ id: c.id }, b); });
        on(view, 'click', '[data-senders]', function () { sendersModal(c.id); });

        function load(refresh) {
            api('/connections/' + c.id + '/info' + (refresh ? '?refresh=1' : '')).then(function (info) {
                $('#ases-conn-stats').innerHTML = '<div class="ases-grid ases-grid--2"><div><div class="ases-stat__label"><i style="background:var(--ases-chart-sent)"></i>' + __('Sent') + '</div><div class="ases-stat__value">' + num(info.stats.sent) + '</div></div><div><div class="ases-stat__label"><i style="background:var(--ases-chart-failed)"></i>' + __('Failed') + '</div><div class="ases-stat__value">' + num(info.stats.failed) + '</div></div></div>' +
                    '<p class="ases-mt ases-mb0"><a href="#/logs?connection=' + esc(c.id) + '">' + __('View its emails in the log') + '</a></p>';
                if (!c.has_iam) { return; }
                $('#ases-conn-quota').innerHTML = info.error ? alertBox('danger', esc(info.error)) : (info.account ? quotaHtml(info.account) : '');
                renderIdentities(info.identities, info.error);
            }).catch(function (e) { toast(errMsg(e), 'error'); });
        }
        function renderIdentities(items, error) {
            var box = $('#ases-identities');
            if (!box) { return; }
            if (error) { box.innerHTML = '<div class="ases-card__body">' + alertBox('danger', esc(error)) + '</div>'; return; }
            if (!items || !items.length) { box.innerHTML = emptyState('globe', __('No identities'), __('Verify your domain to start sending.')); return; }
            box.innerHTML = '<div class="ases-table-wrap"><table class="ases-table"><thead><tr><th>' + __('Identity') + '</th><th>' + __('Type') + '</th><th>' + __('Verification') + '</th><th>' + __('Sending') + '</th><th class="is-actions"></th></tr></thead><tbody>' +
                items.map(function (i) {
                    var st = i.VerificationStatus || (i.SendingEnabled ? 'SUCCESS' : 'PENDING');
                    var cls = st === 'SUCCESS' ? 'success' : (st === 'PENDING' ? 'warning' : 'danger');
                    var lbl = { SUCCESS: _x('Verified', 'identity'), PENDING: _x('Pending', 'identity'), FAILED: _x('Failed', 'identity'), TEMPORARY_FAILURE: _x('Temporary failure', 'identity'), NOT_STARTED: _x('Not started', 'identity') }[st] || st;
                    return '<tr><td><strong>' + esc(i.IdentityName) + '</strong></td><td>' + (i.IdentityType === 'DOMAIN' ? __('Domain') : 'Email') + '</td><td><span class="ases-badge ases-badge--' + cls + '">' + esc(lbl) + '</span></td><td>' + (i.SendingEnabled ? __('Yes') : 'No') + '</td>' +
                        '<td class="is-actions">' + (i.IdentityType === 'DOMAIN' ? '<button class="ases-btn ases-btn--xs" data-dns="' + esc(i.IdentityName) + '">' + __('DNS records') + '</button> ' : '') +
                        '<button class="ases-btn ases-btn--xs ases-btn--danger" data-del-identity="' + esc(i.IdentityName) + '" aria-label="' + __('Delete') + '">' + icon('trash') + '</button></td></tr>';
                }).join('') + '</tbody></table></div>';
        }
        load(false);
        on(view, 'click', '[data-refresh]', function () { load(true); });
        on(view, 'click', '[data-add-identity]', function (e, b) {
            var v = $('[data-new-identity]', view).value.trim();
            var out = $('#ases-identity-result', view);
            busy(b, true);
            api('/connections/' + c.id + '/identities', { method: 'POST', data: { identity: v } }).then(function (res) {
                busy(b, false);
                $('[data-new-identity]', view).value = '';
                out.innerHTML = '<div style="padding:16px 0">' + (res.IdentityType === 'DOMAIN' ? dkimHtml(v, res.DkimAttributes) : alertBox('success', __f('AWS will send a verification email to %s. Open the link you receive.', '<strong>' + esc(v) + '</strong>'))) + '</div>';
                load(true);
            }).catch(function (err) { busy(b, false); out.innerHTML = '<div style="padding:16px 0">' + alertBox('danger', esc(errMsg(err))) + '</div>'; });
        });
        on(view, 'click', '[data-dns]', function (e, b) {
            var name = b.getAttribute('data-dns');
            busy(b, true);
            api('/connections/' + c.id + '/identity?identity=' + encodeURIComponent(name)).then(function (res) {
                busy(b, false);
                modal({ title: esc(__f('DNS records for %s', name)), body: dkimHtml(name, res.DkimAttributes, res.MailFromAttributes), foot: '<button class="ases-btn" data-close>' + __('Close') + '</button>' });
            }).catch(function (err) { busy(b, false); toast(errMsg(err), 'error'); });
        });
        on(view, 'click', '[data-del-identity]', function (e, b) {
            var name = b.getAttribute('data-del-identity');
            confirmBox(__('Delete identity'), __f('Delete “%s” from Amazon SES? You will not be able to send from it until you verify it again.', name), __('Delete'), true).then(function (ok) {
                if (!ok) { return; }
                api('/connections/' + c.id + '/identities/delete', { method: 'POST', data: { identity: name } }).then(function () { toast(__('Identity deleted')); load(true); }).catch(function (err) { toast(errMsg(err), 'error'); });
            });
        });
    }

    function dkimHtml(domain, dkim, mailFrom) {
        dkim = dkim || {};
        var tokens = dkim.Tokens || [];
        var st = dkim.Status || 'PENDING';
        var html = alertBox(st === 'SUCCESS' ? 'success' : 'warning', __f('DKIM status: %s.', '<strong>' + esc(st) + '</strong>') + ' ' + (st === 'SUCCESS' ? __('The domain is ready to send.') : __('Add these CNAME records to your DNS. Verification can take up to 72 hours.')));
        if (tokens.length) {
            html += '<div class="ases-table-wrap ases-mt"><table class="ases-table"><thead><tr><th>' + __('Type') + '</th><th>' + __('Name') + '</th><th>' + __('Value') + '</th></tr></thead><tbody>' + tokens.map(function (t) {
                var n = t + '._domainkey.' + domain, v = t + '.dkim.amazonses.com';
                return '<tr><td>CNAME</td><td class="ases-mono"><a href="#" data-copy="' + esc(n) + '">' + esc(n) + '</a></td><td class="ases-mono"><a href="#" data-copy="' + esc(v) + '">' + esc(v) + '</a></td></tr>';
            }).join('') + '</tbody></table></div><p class="ases-help ases-mt ases-muted">' + __('Click a value to copy it.') + ' ' + __f('If your domain has no DMARC record yet, you can start with %1$s TXT %2$s. If it already has one, keep it.', '<code>_dmarc.' + esc(domain) + '</code>', '<code>v=DMARC1; p=none;</code>') + '</p>';
        }
        if (mailFrom && mailFrom.MailFromDomain) {
            html += '<p class="ases-mt">' + __('MAIL FROM domain:') + ' <code>' + esc(mailFrom.MailFromDomain) + '</code> (' + esc(mailFrom.MailFromDomainStatus || '') + ')</p>';
        }
        return html;
    }

    /* ---------- General ---------- */

    SETTINGS.general = function (pane) {
        var g = state.settings.general;
        var retention = [[0, __('Never (keep forever)')], [7, __('7 days')], [14, __('14 days')], [30, __('30 days')], [60, __('60 days')], [90, __('90 days')], [180, __('6 months')], [365, __('1 year')], [730, __('2 years')]];
        pane.innerHTML = '<div class="ases-stack">' +
            card(icon('settings') + ' ' + __('Sending'), '',
                toggle({ k: 'enabled', label: __('Send WordPress emails through Amazon SES'), value: g.enabled, help: __('When disabled, WordPress goes back to PHP mail() without deactivating the plugin.') }) +
                toggle({ k: 'simulate', label: __('Email simulation'), value: g.simulate, help: __('No email leaves the site; they are only logged. Ideal for development or staging.') }) +
                toggle({ k: 'plain_text_alt', label: __('Automatic plain-text version'), value: g.plain_text_alt, help: __('Adds a text alternative to HTML emails that lack one. Improves deliverability.') }) +
                toggle({ k: 'dash_widget', label: __('Dashboard widget'), value: g.dash_widget, help: __('Sending summary on the admin dashboard.') })) +
            card(icon('logs') + ' ' + __('Email logs'), '',
                toggle({ k: 'log_emails', label: __('Log emails'), value: g.log_emails, help: __('Stores every email so you can review, search and resend it.') }) +
                toggle({ k: 'store_body', label: __('Store the email content'), value: g.store_body, help: __('Required for preview and resending. Turn it off if your emails contain sensitive data.') }) +
                '<div class="ases-form ases-form--2 ases-mt">' + field({ k: 'log_retention', label: __('Delete logs after'), type: 'select', value: g.log_retention, options: retention, help: __('They are cleaned up automatically once a day.') }) +
                '<div class="ases-field"><label>' + __('Interface theme') + '</label><select class="ases-input" data-theme-select><option value="system">' + __('System default') + '</option><option value="light">' + __('Light') + '</option><option value="dark">' + __('Dark') + '</option></select><p class="ases-help">' + __('Only for your browser.') + '</p></div></div>',
                '<button class="ases-btn ases-btn--primary" data-save>' + __('Save settings') + '</button>') +
            '</div>';
        $('[data-theme-select]', pane).value = theme();
        $('[data-theme-select]', pane).addEventListener('change', function (e) { lsSet('ases_theme', e.target.value); applyTheme(); renderTopbar(); });
        on(pane, 'click', '[data-save]', function (e, btn) { saveSection('general', collect(pane), btn, pane).catch(function () {}); });
    };

    /* ---------- Tools ---------- */

    var IAM_POLICY = JSON.stringify({
        Version: '2012-10-17',
        Statement: [{
            Effect: 'Allow',
            Action: ['ses:SendEmail', 'ses:SendRawEmail', 'ses:GetAccount', 'ses:ListEmailIdentities', 'ses:GetEmailIdentity', 'ses:CreateEmailIdentity', 'ses:DeleteEmailIdentity'],
            Resource: '*'
        }]
    }, null, 2);

    SETTINGS.tools = function (pane) {
        pane.innerHTML = '<div class="ases-stack">' +
            card(icon('key') + ' ' + __('Generate an SMTP password from an IAM key'),
                __('Converts the Secret Access Key of an IAM user (with <code>ses:SendRawEmail</code>) into an SES SMTP password. It is calculated on your server and never stored.'),
                '<div class="ases-form ases-form--2" id="ases-gen">' +
                field({ k: 'access_key', label: __('Access Key ID (will be the SMTP username)'), mono: true, autocomplete: 'off', placeholder: 'AKIAXXXXXXXXXXXXXXXX' }) +
                field({ k: 'secret', label: 'Secret Access Key', type: 'password', mono: true, autocomplete: 'new-password' }) +
                field({ k: 'region', label: __('Region'), type: 'select', value: 'us-east-1', options: regionOptions() }) +
                '</div><div id="ases-gen-result"></div>',
                '<button class="ases-btn ases-btn--primary" data-gen>' + __('Generate password') + '</button>') +
            card(icon('shield') + ' ' + __('Recommended IAM policy'), __('Permissions to send through the API and use quota and identities.'), codebox(IAM_POLICY)) +
            card(icon('shield') + ' ' + __('wp-config.php constants'), '',
                codebox("// Credentials (connections in wp-config.php mode)\ndefine( 'ASES_SMTP_USERNAME', 'AKIA...' );\ndefine( 'ASES_SMTP_PASSWORD', '...' );\ndefine( 'ASES_AWS_ACCESS_KEY_ID', 'AKIA...' );\ndefine( 'ASES_AWS_SECRET_ACCESS_KEY', '...' );\ndefine( 'ASES_SMTP_REGION', 'us-east-1' );\n\n// Extra key used to encrypt the secrets stored in the database\ndefine( 'ASES_ENCRYPTION_KEY', 'a-long-random-string' );\n\n// Keep the data when the plugin is deleted\ndefine( 'ASES_KEEP_DATA', true );")) +
            card(icon('info') + ' ' + __('System information'), '',
                '<table class="ases-table-kv"><tr><th>' + __('Plugin version') + '</th><td>' + esc(D.version) + '</td></tr><tr><th>WordPress</th><td>' + esc(D.wpVersion) + '</td></tr><tr><th>PHP</th><td>' + esc(D.phpVersion) + '</td></tr><tr><th>' + __('OpenSSL (encryption)') + '</th><td>' + (state.settings.meta.encryption ? __('Available') : __('Not available')) + '</td></tr><tr><th>' + __('Connections') + '</th><td>' + conns().map(function (c) { return esc(c.title) + ' (' + c.transport.toUpperCase() + ', ' + esc(c.region) + ')'; }).join('<br>') + '</td></tr><tr><th>' + __('SNS endpoint') + '</th><td class="ases-mono">' + esc(state.settings.meta.sns_endpoint) + '</td></tr></table>') +
            '</div>';

        on(pane, 'click', '[data-gen]', function (e, btn) {
            var d = collect($('#ases-gen', pane));
            var out = $('#ases-gen-result', pane);
            busy(btn, true);
            api('/tools/smtp-password', { method: 'POST', data: { secret: d.secret, region: d.region } }).then(function (r) {
                busy(btn, false);
                out.innerHTML = '<div class="ases-mt">' + alertBox('success', __f('SMTP password for %s:', '<strong>' + esc(d.region) + '</strong>')) + '<div class="ases-mt">' + codebox(r.password) + '</div>' +
                    (d.access_key ? '<div class="ases-flex ases-mt"><button class="ases-btn ases-btn--brand" data-apply>' + __('Create an SMTP connection with these credentials') + '</button></div>' : '') + '</div>';
                var apply = $('[data-apply]', out);
                if (apply) {
                    apply.addEventListener('click', function () {
                        state.prefill = { transport: 'smtp', username: d.access_key.trim(), region: d.region, _password: r.password };
                        location.hash = '#/settings/new';
                    });
                }
            }).catch(function (err) { busy(btn, false); out.innerHTML = '<div class="ases-mt">' + alertBox('danger', esc(errMsg(err))) + '</div>'; });
        });
    };

    /* =================================================================
       Test email
       ================================================================= */

    VIEWS.test = function (sub, arg, query) {
        var list = conns();
        var sel = query && query.c && connById(query.c) ? query.c : '';
        var selConn = connById(sel) || connById(state.settings.routing.default);
        view.innerHTML = pageHead(__('Send test email'), __('Check that WordPress delivers correctly through Amazon SES.')) +
            (!list.length ? alertBox('warning', __('First, <a href="#/settings/new">add a connection</a>.')) + '<div style="height:20px"></div>' : '') +
            '<div class="ases-grid ases-grid--2" style="align-items:start">' +
            card(icon('send') + ' ' + __('New test email'), '',
                '<div class="ases-form" id="ases-test-form">' +
                field({ k: 'connection', label: __('Connection'), type: 'select', value: sel, options: [['', __('Automatic (by sender)')]].concat(list.map(function (c) { return [c.id, c.title + ' (' + c.transport.toUpperCase() + ')']; })) }) +
                field({ k: 'from', label: __('From'), type: 'email', value: selConn ? selConn.sender_email : '', help: __('Pick a sender from your connections or type another one.') }) +
                field({ k: 'to', label: __('Send to'), type: 'email', value: D.user.email }) +
                field({ k: 'subject', label: __('Subject'), value: __('KoraSMTP for Amazon SES test email') + ' — ' + D.siteName }) +
                '<div class="ases-field"><span class="ases-label">' + __('Format') + '</span>' + radioCards('format', 'html', [['html', 'HTML', __('Designed template')], ['text', __('Plain text'), __('No formatting')]]) + '</div>' +
                '</div><datalist id="ases-senders">' + allSenders().map(function (e) { return '<option value="' + esc(e) + '">'; }).join('') + '</datalist>' +
                (state.settings.general.simulate ? '<div class="ases-mt">' + alertBox('info', __('Simulation is on, but test emails are still sent.')) + '</div>' : ''),
                '<button class="ases-btn ases-btn--primary" data-send>' + icon('send') + ' ' + __('Send test email') + '</button>') +
            '<div id="ases-send-result">' + card(__('Result'), '', '<div class="ases-empty">' + icon('mail') + '<h4>' + __('Waiting to send') + '</h4><p class="ases-mb0">' + __('The Amazon SES response and the full transcript will appear here.') + '</p></div>') + '</div>' +
            '</div>';

        var form = $('#ases-test-form', view);
        $('[data-k="from"]', form).setAttribute('list', 'ases-senders');
        bindRadioCards(form);
        on(form, 'change', '[data-k="connection"]', function (e, el) {
            var c = connById(el.value);
            if (c) { $('[data-k="from"]', form).value = c.sender_email; }
        });
        on(view, 'click', '[data-send]', function (e, btn) {
            var d = collect(form);
            var out = $('#ases-send-result', view);
            busy(btn, true);
            out.innerHTML = card(__('Result'), '', '<div class="ases-loading"><span class="ases-spinner"></span>&nbsp; ' + __('Sending…') + '</div>');
            api('/email/test', { method: 'POST', data: { connection: d.connection, from: d.from, to: d.to, subject: d.subject, html: d.format === 'html' } }).then(function (r) {
                busy(btn, false);
                out.innerHTML = card(__('Result'), '',
                    (r.success ? alertBox('success', '<strong>' + __('Email sent!') + '</strong> ' + __f('Check the inbox of %s (and the spam folder).', esc(d.to)) + (r.connection ? '<br>' + __('Connection:') + ' <strong>' + esc(connTitle(r.connection)) + '</strong>' : '') + (r.message_id ? '<br>Message-ID: <code>' + esc(r.message_id) + '</code>' : '')) : alertBox('danger', '<strong>' + __('Could not send.') + '</strong> ' + esc(r.error))) +
                    (r.success ? reviewAsk() : '') +
                    (r.log && r.log.length ? '<div class="ases-mt"><p class="ases-label">' + __('Transcript') + '</p>' + transcript(r.log) + '</div>' : ''),
                    '<a class="ases-btn ases-btn--sm" href="#/logs">' + __('View in logs') + '</a>');
            }).catch(function (err) {
                busy(btn, false);
                out.innerHTML = card(__('Result'), '', alertBox('danger', esc(errMsg(err))));
            });
        });
    };

    /* =================================================================
       Logs
       ================================================================= */

    VIEWS.logs = function (sub, arg, query) {
        var L = state.logs;
        if (query && query.connection) { L.connection = query.connection; L.page = 1; }
        if (query && query.status) { L.status = query.status; L.page = 1; }
        view.innerHTML = pageHead(__('Email logs'), __('Every email WordPress has sent. Click one to see its content.'),
            '<button class="ases-btn ases-btn--danger" data-delete-all>' + icon('trash') + ' ' + __('Delete all') + '</button>') +
            '<div class="ases-card">' +
            '<div class="ases-toolbar">' +
            '<div class="ases-search">' + icon('search') + '<input class="ases-input" type="search" data-f="search" placeholder="' + __('Search by subject, recipient, sender or Message-ID') + '" value="' + esc(L.search) + '"></div>' +
            '<select class="ases-input" data-f="status"><option value="">' + __('All statuses') + '</option>' + Object.keys(STATUS).map(function (k) { return '<option value="' + k + '"' + (L.status === k ? ' selected' : '') + '>' + STATUS[k] + '</option>'; }).join('') + '</select>' +
            (conns().length > 1 ? '<select class="ases-input" data-f="connection"><option value="">' + __('All connections') + '</option>' + conns().map(function (c) { return '<option value="' + esc(c.id) + '"' + (L.connection === c.id ? ' selected' : '') + '>' + esc(c.title) + '</option>'; }).join('') + '<option value="php_mail"' + (L.connection === 'php_mail' ? ' selected' : '') + '>PHP mail()</option></select>' : '') +
            '<select class="ases-input" data-f="range"><option value="">' + __('Any date') + '</option><option value="0">' + __('Today') + '</option><option value="7">' + __('Last 7 days') + '</option><option value="30">' + __('Last 30 days') + '</option><option value="90">' + __('Last 90 days') + '</option><option value="custom">' + __('Custom…') + '</option></select>' +
            '<span data-custom-dates style="display:' + (L.date_from || L.date_to ? 'contents' : 'none') + '"><input class="ases-input" type="date" data-f="date_from" value="' + esc(L.date_from) + '" aria-label="' + __('From') + '"><input class="ases-input" type="date" data-f="date_to" value="' + esc(L.date_to) + '" aria-label="' + __('To date') + '"></span>' +
            '<button class="ases-btn" data-reload title="' + __('Refresh') + '" aria-label="' + __('Refresh') + '">' + icon('refresh') + '</button>' +
            '</div>' +
            '<div class="ases-toolbar" data-bulk style="display:none;background:var(--ases-surface-sunk)"><span class="ases-small" data-bulk-count></span><span class="ases-toolbar__sep"></span><button class="ases-btn ases-btn--sm" data-bulk-resend>' + icon('resend') + ' ' + __('Resend') + '</button><button class="ases-btn ases-btn--sm ases-btn--danger" data-bulk-delete>' + icon('trash') + ' ' + __('Delete') + '</button></div>' +
            '<div id="ases-logs-table"><div class="ases-loading"><span class="ases-spinner"></span></div></div>' +
            '</div>';

        if (L.date_from || L.date_to) { $('[data-f="range"]', view).value = 'custom'; }

        var searchT;
        on(view, 'input', '[data-f="search"]', function (e, el) {
            clearTimeout(searchT);
            searchT = setTimeout(function () { L.search = el.value; L.page = 1; loadLogs(); }, 350);
        });
        on(view, 'change', 'select[data-f="status"], select[data-f="connection"], input[type=date][data-f]', function (e, el) {
            L[el.getAttribute('data-f')] = el.value; L.page = 1; loadLogs();
        });
        on(view, 'change', 'select[data-f="range"]', function (e, el) {
            var custom = $('[data-custom-dates]', view);
            if (el.value === 'custom') { custom.style.display = 'contents'; return; }
            custom.style.display = 'none';
            if (el.value === '') { L.date_from = ''; L.date_to = ''; } else {
                var d = new Date(); d.setDate(d.getDate() - (+el.value));
                L.date_from = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                L.date_to = '';
            }
            L.page = 1; loadLogs();
        });
        on(view, 'click', '[data-reload]', loadLogs);
        on(view, 'click', '[data-page]', function (e, b) { L.page = +b.getAttribute('data-page'); loadLogs(); });
        on(view, 'change', '[data-select-all]', function (e, el) {
            $$('[data-select]', view).forEach(function (c) { c.checked = el.checked; L.selected[c.value] = el.checked; });
            updateBulk();
        });
        on(view, 'change', '[data-select]', function (e, el) { L.selected[el.value] = el.checked; updateBulk(); });
        on(view, 'click', 'tr[data-id]', function (e, tr) {
            if (e.target.closest('input,button,a,label')) { return; }
            openLog(+tr.getAttribute('data-id'));
        });
        on(view, 'click', '[data-view]', function (e, b) { openLog(+b.getAttribute('data-view')); });
        on(view, 'click', '[data-resend-one]', function (e, b) { resendModal([+b.getAttribute('data-resend-one')]); });
        on(view, 'click', '[data-bulk-resend]', function () { resendModal(selectedIds()); });
        on(view, 'click', '[data-bulk-delete]', function () {
            var ids = selectedIds();
            confirmBox(__('Delete logs'), _n('Delete %d log entry? This cannot be undone.', 'Delete %d log entries? This cannot be undone.', ids.length), __('Delete'), true).then(function (ok) {
                if (!ok) { return; }
                api('/logs/delete', { method: 'POST', data: { ids: ids } }).then(function (r) { toast(_n('%d log entry deleted', '%d log entries deleted', r.deleted)); L.selected = {}; loadLogs(); });
            });
        });
        on(view, 'click', '[data-delete-all]', function () {
            confirmBox(__('Clear the whole log'), __('Delete all logged emails? This cannot be undone.'), __('Delete all'), true).then(function (ok) {
                if (!ok) { return; }
                api('/logs/delete', { method: 'POST', data: { all: true } }).then(function () { toast(__('Log cleared')); L.selected = {}; L.page = 1; loadLogs(); });
            });
        });

        loadLogs();
    };

    function selectedIds() {
        return Object.keys(state.logs.selected).filter(function (k) { return state.logs.selected[k]; }).map(Number);
    }
    function updateBulk() {
        var n = selectedIds().length;
        var bar = $('[data-bulk]', view);
        if (!bar) { return; }
        bar.style.display = n ? '' : 'none';
        $('[data-bulk-count]', bar).textContent = _n('%d email selected', '%d emails selected', n);
    }

    /** Resend with a choice of recipient. */
    function resendModal(ids, onDone) {
        if (!ids.length) { return; }
        var m = modal({
            title: ids.length > 1 ? __f('Resend %d emails', ids.length) : __('Resend email'), size: 'sm',
            body: '<div class="ases-field"><span class="ases-label">' + __('Send to') + '</span>' + radioCards('target', 'original', [
                ['original', __('Original recipient(s)'), __('The existing log entry is updated.')],
                ['me', __('My email'), D.user.email],
                ['other', __('Another address'), __('A new copy is sent.')]
            ]) + '</div><div class="ases-field ases-mt" data-other style="display:none"><label>Email</label><input class="ases-input" type="email" data-k="other_email" placeholder="' + __('person@example.com') + '"></div>' +
                '<p class="ases-help ases-muted ases-mt">' + __('Attachments are only included if the files still exist on the server.') + '</p>',
            foot: '<button class="ases-btn" data-close>' + __('Cancel') + '</button><button class="ases-btn ases-btn--primary" data-go>' + icon('resend') + ' ' + __('Resend') + '</button>'
        });
        bindRadioCards(m.el);
        on(m.el, 'change', '[data-k="target"]', function (e, el) { $('[data-other]', m.el).style.display = el.value === 'other' ? '' : 'none'; });
        $('[data-go]', m.el).addEventListener('click', function (e) {
            var d = collect(m.el), b = e.currentTarget;
            var to = d.target === 'me' ? D.user.email : (d.target === 'other' ? d.other_email : '');
            busy(b, true);
            api('/logs/resend', { method: 'POST', data: { ids: ids, to: to } }).then(function (r) {
                busy(b, false); m.close();
                toast(_n('%d email resent', '%d emails resent', r.sent) + (r.failed ? ', ' + _n('%d failure', '%d failures', r.failed) + (r.errors && r.errors.length ? ': ' + r.errors[0] : '') : ''), r.failed ? 'error' : 'success');
                if (currentRoute().name === 'logs') { loadLogs(); }
                if (onDone) { onDone(); }
            }).catch(function (err) { busy(b, false); toast(errMsg(err), 'error'); });
        });
    }

    function loadLogs() {
        var L = state.logs;
        var box = $('#ases-logs-table', view);
        if (!box) { return; }
        var qs = ['page=' + L.page, 'per_page=' + L.per_page];
        ['status', 'search', 'date_from', 'date_to', 'connection'].forEach(function (k) { if (L[k]) { qs.push(k + '=' + encodeURIComponent(L[k])); } });
        box.style.opacity = '.6';
        api('/logs?' + qs.join('&')).then(function (r) {
            box.style.opacity = '';
            if (!r.items.length) {
                box.innerHTML = emptyState('logs', __('No emails'), L.search || L.status || L.date_from || L.connection ? __('No emails match the filters.') : __('When WordPress sends emails, they will show up here.'));
                updateBulk();
                return;
            }
            box.innerHTML = '<div class="ases-table-wrap"><table class="ases-table"><thead><tr>' +
                '<th class="is-check"><input type="checkbox" data-select-all aria-label="' + __('Select all') + '"></th><th>' + __('Subject') + '</th><th>' + __('To') + '</th><th>' + __('Status') + '</th><th>' + __('Date') + '</th><th class="is-actions"></th></tr></thead><tbody>' +
                r.items.map(function (l) {
                    var meta = [l.from, l.connection ? connTitle(l.connection) : '', l.source ? l.source.replace(/^plugin:/, '') : ''].filter(Boolean).join(' · ');
                    return '<tr data-id="' + l.id + '" class="is-clickable"><td class="is-check"><input type="checkbox" data-select value="' + l.id + '"' + (L.selected[l.id] ? ' checked' : '') + ' aria-label="' + __('Select') + '"></td>' +
                        '<td><span class="ases-subject">' + esc(l.subject || __('(no subject)')) + (l.attachments_count ? ' <span class="ases-muted ases-inline-icon" title="' + __('Attachments') + '">' + icon('paperclip') + '</span>' : '') + '</span><span class="ases-meta">' + esc(meta) + '</span></td>' +
                        '<td><span class="ases-meta" style="color:var(--ases-text)">' + esc(l.to.join(', ')) + '</span></td>' +
                        '<td>' + badge(l.status) + (l.resent_count ? ' <span class="ases-muted ases-small" title="' + __('Resends') + '">×' + (l.resent_count + 1) + '</span>' : '') + '</td>' +
                        '<td class="is-nowrap ases-muted">' + esc(fmtDate(l.created_at)) + '</td>' +
                        '<td class="is-actions"><button class="ases-btn ases-btn--xs ases-btn--ghost" data-view="' + l.id + '" aria-label="' + __('View') + '">' + icon('eye') + '</button><button class="ases-btn ases-btn--xs ases-btn--ghost" data-resend-one="' + l.id + '" title="' + __('Resend') + '" aria-label="' + __('Resend') + '">' + icon('resend') + '</button></td></tr>';
                }).join('') + '</tbody></table></div>' + pagination(r);
            updateBulk();
        }).catch(function (e) { box.style.opacity = ''; box.innerHTML = '<div class="ases-card__body">' + alertBox('danger', esc(errMsg(e))) + '</div>'; });
    }

    function pagination(r) {
        var from = (r.page - 1) * r.per_page + 1, to = Math.min(r.total, r.page * r.per_page);
        var pages = [];
        var start = Math.max(1, r.page - 2), end = Math.min(r.pages, start + 4);
        start = Math.max(1, end - 4);
        for (var i = start; i <= end; i++) { pages.push(i); }
        return '<div class="ases-pagination"><span>' + esc(__f('Showing %1$s–%2$s of %3$s', num(from), num(to), num(r.total))) + '</span><div class="ases-pagination__pages">' +
            '<button data-page="' + (r.page - 1) + '"' + (r.page <= 1 ? ' disabled' : '') + ' aria-label="' + __('Previous') + '">‹</button>' +
            pages.map(function (p) { return '<button data-page="' + p + '" class="' + (p === r.page ? 'is-active' : '') + '">' + p + '</button>'; }).join('') +
            '<button data-page="' + (r.page + 1) + '"' + (r.page >= r.pages ? ' disabled' : '') + ' aria-label="' + __('Next') + '">›</button></div></div>';
    }

    function openLog(id) {
        var m = modal({
            title: __('Loading…'),
            body: '<div class="ases-loading"><span class="ases-spinner"></span></div>',
            foot: '<button class="ases-btn ases-btn--danger" data-del>' + icon('trash') + ' ' + __('Delete') + '</button><span style="flex:1"></span><button class="ases-btn" data-close>' + __('Close') + '</button><button class="ases-btn ases-btn--primary" data-resend>' + icon('resend') + ' ' + __('Resend') + '</button>'
        });
        api('/logs/' + id).then(function (l) {
            $('.ases-modal__head h3', m.el).textContent = l.subject || __('(no subject)');
            var tabs = [['preview', __('Preview')], ['details', __('Details')], ['headers', __('Headers')], ['source', __('Source code')], ['response', __('SES response')]];
            if (l.attachments.length) { tabs.push(['attachments', esc(__f('Attachments (%d)', l.attachments.length))]); }
            var body = $('.ases-modal__body', m.el);
            body.innerHTML = '<div class="ases-tabs">' + tabs.map(function (t, i) { return '<button data-tab="' + t[0] + '" class="' + (i === 0 ? 'is-active' : '') + '">' + t[1] + '</button>'; }).join('') + '</div><div data-tab-body></div>';
            var tb = $('[data-tab-body]', body);
            function show(tab) {
                $$('[data-tab]', body).forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-tab') === tab); });
                if (tab === 'preview') {
                    if (!l.body) { tb.innerHTML = alertBox('info', __('The content of this email was not stored (the “Store the email content” option is off).')); return; }
                    if (l.is_html) {
                        tb.innerHTML = '<iframe class="ases-preview-frame" sandbox="" title="' + __('Preview') + '"></iframe>';
                        $('iframe', tb).srcdoc = l.body;
                    } else {
                        tb.innerHTML = '<pre class="ases-pre">' + esc(l.body) + '</pre>';
                    }
                } else if (tab === 'details') {
                    tb.innerHTML = '<table class="ases-table-kv">' +
                        '<tr><th>' + __('Status') + '</th><td>' + badge(l.status) + '</td></tr>' +
                        '<tr><th>' + __('To') + '</th><td>' + esc(l.to.join(', ')) + '</td></tr>' +
                        '<tr><th>' + __('From') + '</th><td>' + esc(l.from) + '</td></tr>' +
                        '<tr><th>' + __('Subject') + '</th><td>' + esc(l.subject) + '</td></tr>' +
                        '<tr><th>' + __('Connection') + '</th><td>' + esc(connTitle(l.connection) || '—') + '</td></tr>' +
                        '<tr><th>' + __('SES Message-ID') + '</th><td class="ases-mono">' + (l.message_id ? esc(l.message_id) : '—') + '</td></tr>' +
                        '<tr><th>' + __('Source') + '</th><td>' + esc(l.source) + '</td></tr>' +
                        '<tr><th>' + __('Created') + '</th><td>' + esc(fmtDate(l.created_at)) + '</td></tr>' +
                        '<tr><th>' + __('Updated') + '</th><td>' + esc(fmtDate(l.updated_at)) + '</td></tr>' +
                        '<tr><th>' + __('Resends') + '</th><td>' + l.resent_count + '</td></tr></table>';
                } else if (tab === 'headers') {
                    tb.innerHTML = l.headers.length ? '<pre class="ases-pre">' + esc(l.headers.join('\n')) + '</pre>' : '<p class="ases-muted">' + __('No custom headers.') + '</p>';
                } else if (tab === 'source') {
                    tb.innerHTML = '<pre class="ases-pre">' + esc(l.body || '') + '</pre>';
                } else if (tab === 'response') {
                    var bad = /failed|bounced|complaint/.test(l.status);
                    tb.innerHTML = alertBox(bad ? 'danger' : (l.status === 'pending' || l.status === 'fallback' ? 'warning' : 'success'), '<strong>' + esc(STATUS[l.status] || l.status) + '</strong>') + '<pre class="ases-pre ases-mt">' + esc(l.response || '—') + '</pre>';
                } else if (tab === 'attachments') {
                    tb.innerHTML = '<ul class="ases-list" style="border:1px solid var(--ases-border);border-radius:8px">' + l.attachments.map(function (a) {
                        return '<li>' + icon('paperclip') + '<div class="ases-list__main"><strong>' + esc(a.name) + '</strong></div>' + (a.exists ? '<span class="ases-badge ases-badge--success">' + __('Available') + '</span>' : '<span class="ases-badge ases-badge--warning">' + __('Not available') + '</span>') + '</li>';
                    }).join('') + '</ul>';
                }
            }
            on(body, 'click', '[data-tab]', function (e, b) { show(b.getAttribute('data-tab')); });
            show(/failed|bounced|complaint|suppressed/.test(l.status) ? 'response' : 'preview');

            $('[data-resend]', m.el).addEventListener('click', function () { m.close(); resendModal([id]); });
            $('[data-del]', m.el).addEventListener('click', function () {
                api('/logs/delete', { method: 'POST', data: { ids: [id] } }).then(function () { toast(__('Log entry deleted')); m.close(); loadLogs(); });
            });
        }).catch(function (e) { $('.ases-modal__body', m.el).innerHTML = alertBox('danger', esc(errMsg(e))); });
    }

    /* =================================================================
       Alerts & bounces
       ================================================================= */

    var CHANNELS = [
        ['email', 'Email', 'mail', __('Sent with PHP mail() so it arrives even when SES is failing.'), function (a) {
            return field({ k: 'email', label: 'Email', type: 'email', value: a.email });
        }],
        ['slack', 'Slack', 'message', __('Message to a channel through an Incoming Webhook.'), function (a) {
            return field({ k: 'slack_url', label: __('Incoming Webhook URL'), type: 'url', value: a.slack_url, mono: true, placeholder: 'https://hooks.slack.com/services/…', help: '<a href="https://api.slack.com/messaging/webhooks" target="_blank" rel="noopener">' + __('How to create a Slack webhook') + '</a>' });
        }],
        ['discord', 'Discord', 'message', __('Message to a channel on your Discord server.'), function (a) {
            return field({ k: 'discord_url', label: __('Discord webhook URL'), type: 'url', value: a.discord_url, mono: true, placeholder: 'https://discord.com/api/webhooks/…', help: __('Channel settings → Integrations → Webhooks → New webhook.') });
        }],
        ['telegram', 'Telegram', 'send', __('Message from your own bot to a chat, group or channel.'), function (a) {
            return '<div class="ases-form ases-form--2">' + field({ k: 'telegram_token', label: __('Bot token'), value: a.telegram_token, mono: true, placeholder: '123456789:AA…', help: __('Create it with') + ' <a href="https://t.me/BotFather" target="_blank" rel="noopener">@BotFather</a>.' }) +
                field({ k: 'telegram_chat', label: 'Chat ID', value: a.telegram_chat, mono: true, addon: '<button type="button" class="ases-btn" data-tg-detect>' + __('Detect') + '</button>', help: __('Send any message to your bot and click “Detect”.') }) + '</div>';
        }],
        ['pushover', 'Pushover', 'bell', __('Push notification on your phone.'), function (a) {
            return '<div class="ases-form ases-form--2">' + field({ k: 'pushover_token', label: __('Application API token'), value: a.pushover_token, mono: true }) +
                field({ k: 'pushover_user', label: 'User Key', value: a.pushover_user, mono: true, help: '<a href="https://pushover.net/apps/build" target="_blank" rel="noopener">' + __('Create an application on Pushover') + '</a>' }) + '</div>';
        }],
        ['webhook', 'Webhook (JSON)', 'zap', __('POST with the failure details to Zapier, Make, n8n or your own URL.'), function (a) {
            return field({ k: 'webhook_url', label: 'URL', type: 'url', value: a.webhook_url, mono: true, placeholder: 'https://…' });
        }]
    ];

    VIEWS.alerts = function () {
        var a = state.settings.alerts, sns = state.settings.sns, meta = state.settings.meta;
        var days = [['mon', __('Monday')], ['tue', __('Tuesday')], ['wed', __('Wednesday')], ['thu', __('Thursday')], ['fri', __('Friday')], ['sat', __('Saturday')], ['sun', __('Sunday')]];
        view.innerHTML = pageHead(__('Alerts & notifications'), __('Find out when an email fails and protect your SES reputation by handling bounces and complaints.')) +
            '<div class="ases-grid ases-grid--main" style="align-items:start" id="ases-alerts-form">' +
            '<div class="ases-stack">' +
            '<div class="ases-card"><div class="ases-card__head"><div><h3>' + icon('bell') + ' ' + __('Failure alerts') + '</h3><p>' + __('Get notified as soon as an email cannot be handed over to Amazon SES.') + '</p></div></div><div class="ases-card__body">' +
            toggle({ k: 'enabled', label: __('Notify me when an email fails'), value: a.enabled }) +
            '<div class="ases-form ases-mt">' + field({ k: 'throttle', label: __('At most one alert every'), type: 'select', value: a.throttle, options: [[0, __('No limit')], [15, __('15 minutes')], [60, __('1 hour')], [360, __('6 hours')], [1440, __('24 hours')]], help: __('Failures that happen in the meantime are summarized in the next alert.') }) + '</div>' +
            '</div></div>' +
            '<div class="ases-card"><div class="ases-card__head"><div><h3>' + __('Notification channels') + '</h3><p>' + __('Enable one or more.') + '</p></div></div><div class="ases-channels">' +
            CHANNELS.map(function (ch) {
                var on_ = !!a[ch[0] + '_enabled'];
                return '<div class="ases-channel' + (on_ ? ' is-on' : '') + '" data-channel="' + ch[0] + '">' +
                    '<div class="ases-channel__head"><span class="ases-channel__icon">' + icon(ch[2]) + '</span><div class="ases-channel__title"><strong>' + esc(ch[1]) + '</strong><span>' + esc(ch[3]) + '</span></div>' +
                    '<button type="button" class="ases-btn ases-btn--xs" data-test-channel="' + ch[0] + '">' + __('Test') + '</button>' +
                    '<label class="ases-switch"><input type="checkbox" data-k="' + ch[0] + '_enabled"' + (on_ ? ' checked' : '') + ' aria-label="' + esc(ch[1]) + '"><i></i></label></div>' +
                    '<div class="ases-channel__body">' + ch[4](a) + '</div></div>';
            }).join('') + '</div></div>' +
            '</div>' +
            '<div class="ases-stack">' +
            card(icon('mail') + ' ' + __('Sending summary'), __('An email with your sending statistics.'),
                toggle({ k: 'summary', label: __('Email a summary'), value: a.summary, help: __('Sent to the address of the “Email” channel.') }) +
                '<div class="ases-form ases-mt">' + field({ k: 'summary_freq', label: __('Frequency'), type: 'select', value: a.summary_freq, options: [['daily', __('Daily')], ['weekly', __('Weekly')]] }) +
                '<div data-summary-day>' + field({ k: 'summary_day', label: __('Day of the week'), type: 'select', value: a.summary_day, options: days }) + '</div></div>',
                '<button class="ases-btn ases-btn--sm" data-summary-now>' + __('Send now') + '</button>') +
            '<div class="ases-card ases-sticky-save"><div class="ases-card__body"><button class="ases-btn ases-btn--primary" style="width:100%" data-save-alerts>' + __('Save alerts') + '</button></div></div>' +
            '</div></div>' +

            '<div class="ases-grid ases-grid--2" style="align-items:start;margin-top:20px">' +
            '<div id="ases-sns-form">' + card(icon('shield') + ' ' + __('Bounces & complaints (Amazon SNS)'), __('Receive SES events in real time, mark emails as delivered or bounced and suppress problematic addresses.'),
                toggle({ k: 'enabled', label: __('Enable the SNS notification endpoint'), value: sns.enabled }) +
                '<div class="ases-field ases-mt"><label>' + __('Endpoint URL (HTTPS)') + '</label><div class="ases-input-group"><input class="ases-input is-mono" readonly value="' + esc(meta.sns_endpoint) + '"><button class="ases-btn" data-copy="' + esc(meta.sns_endpoint) + '">' + icon('copy') + '</button></div><p class="ases-help">' + __('It contains a secret token.') + ' <a href="#" data-regen>' + __('Regenerate token') + '</a></p></div>' +
                '<hr class="ases-divider" style="margin:20px 0">' +
                toggle({ k: 'auto_suppress', label: __('Suppress hard bounces and complaints'), value: sns.auto_suppress }) +
                toggle({ k: 'suppress_soft', label: __('Also suppress soft bounces'), value: sns.suppress_soft, help: __('Mailbox full, server down… Usually not recommended.') }) +
                toggle({ k: 'apply_suppression', label: __('Do not send to suppressed addresses'), value: sns.apply_suppression, help: __('They are removed from the recipients and the email is logged as “Suppressed”.') }) +
                toggle({ k: 'track_delivery', label: __('Mark emails as “Delivered”'), value: sns.track_delivery, help: __('Requires subscribing to Delivery events as well.') }) +
                '<details class="ases-mt"><summary class="ases-label" style="cursor:pointer">' + __('How to set it up in AWS') + '</summary><ol class="ases-steps ases-mt">' +
                '<li><h4>' + __('Create an SNS topic') + '</h4><p>' + __('AWS Console → SNS → Topics → Create topic (Standard), in the same region as SES.') + '</p></li>' +
                '<li><h4>' + __('Subscribe this endpoint') + '</h4><p>' + __('Create subscription → Protocol <strong>HTTPS</strong> → paste the URL. The plugin confirms the subscription automatically.') + '</p></li>' +
                '<li><h4>' + __('Connect SES to the topic') + '</h4><p>' + __('SES → Identities → your domain → Notifications: assign the topic to <em>Bounce</em>, <em>Complaint</em> and (optionally) <em>Delivery</em>. Or use a Configuration Set with an SNS destination.') + '</p></li>' +
                '</ol></details>',
                '<button class="ases-btn ases-btn--primary" data-save-sns>' + __('Save') + '</button>') + '</div>' +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + __('Latest SNS events') + '</h3><button class="ases-btn ases-btn--xs" data-events-reload aria-label="' + __('Refresh') + '">' + icon('refresh') + '</button></div><div id="ases-sns-events"><div class="ases-loading"><span class="ases-spinner"></span></div></div></div>' +
            '</div>' +
            '<div class="ases-card" style="margin-top:20px"><div class="ases-card__head"><div><h3>' + icon('ban') + ' ' + __('Suppression list') + '</h3><p>' + __('Addresses this site will not send emails to.') + '</p></div></div>' +
            '<div class="ases-toolbar"><div class="ases-search">' + icon('search') + '<input class="ases-input" type="search" data-supp-search placeholder="' + __('Search email') + '"></div><input class="ases-input" type="email" data-supp-add placeholder="' + __('email@example.com') + '"><button class="ases-btn" data-supp-add-btn>' + __('Add') + '</button></div>' +
            '<div id="ases-supp"></div></div>';

        var aForm = $('#ases-alerts-form', view), sForm = $('#ases-sns-form', view);
        function syncDay() { $('[data-summary-day]', aForm).style.display = $('[data-k="summary_freq"]', aForm).value === 'weekly' ? '' : 'none'; }
        syncDay();
        on(aForm, 'change', '[data-k="summary_freq"]', syncDay);
        on(aForm, 'change', '.ases-channel__head input[type=checkbox]', function (e, el) { el.closest('.ases-channel').classList.toggle('is-on', el.checked); });

        function saveAlerts(btn) { return saveSection('alerts', collect(aForm), btn, aForm); }
        on(view, 'click', '[data-save-alerts]', function (e, b) { saveAlerts(b).catch(function () {}); });
        on(view, 'click', '[data-save-sns]', function (e, b) { saveSection('sns', collect(sForm), b, sForm).catch(function () {}); });
        on(view, 'click', '[data-test-channel]', function (e, b) {
            var ch = b.getAttribute('data-test-channel');
            busy(b, true);
            saveSection('alerts', collect(aForm), null, aForm).then(function () {
                return api('/alerts/test', { method: 'POST', data: { channel: ch } });
            }).then(function (r) {
                busy(b, false);
                var ok = r[ch];
                toast(ok ? __f('Test sent to %s', ch) : __f('Could not send to %s. Check the details.', ch), ok ? 'success' : 'error');
            }).catch(function (err) { busy(b, false); if (err && err.message) { toast(errMsg(err), 'error'); } });
        });
        on(view, 'click', '[data-tg-detect]', function (e, b) {
            var token = $('[data-k="telegram_token"]', aForm).value.trim();
            if (!token) { toast(__('Enter the bot token first'), 'error'); return; }
            busy(b, true);
            api('/alerts/telegram-chats', { method: 'POST', data: { token: token } }).then(function (chats) {
                busy(b, false);
                if (!chats.length) { toast(__('No recent messages. Write something to your bot (or add it to the group) and try again.'), 'info'); return; }
                if (chats.length === 1) { $('[data-k="telegram_chat"]', aForm).value = chats[0].id; toast(__f('Chat detected: %s', chats[0].name)); return; }
                var mm = modal({
                    title: __('Choose the chat'), size: 'sm',
                    body: '<ul class="ases-list" style="margin:-20px">' + chats.map(function (c) { return '<li><div class="ases-list__main"><strong>' + esc(c.name || c.id) + '</strong><span>' + esc(c.type) + ' · ' + esc(c.id) + '</span></div><button class="ases-btn ases-btn--xs" data-pick="' + esc(c.id) + '">' + __('Use') + '</button></li>'; }).join('') + '</ul>'
                });
                on(mm.el, 'click', '[data-pick]', function (ev, p) { $('[data-k="telegram_chat"]', aForm).value = p.getAttribute('data-pick'); mm.close(); });
            }).catch(function (err) { busy(b, false); toast(errMsg(err), 'error'); });
        });
        on(view, 'click', '[data-summary-now]', function (e, b) {
            busy(b, true);
            saveSection('alerts', collect(aForm), null, aForm).then(function () {
                return api('/alerts/summary-test', { method: 'POST' });
            }).then(function (r) { busy(b, false); toast(r.sent ? __('Summary sent') : __('Could not send the summary (check the address of the “Email” channel)'), r.sent ? 'success' : 'error'); })
                .catch(function () { busy(b, false); });
        });
        on(view, 'click', '[data-regen]', function (e) {
            e.preventDefault();
            confirmBox(__('Regenerate token'), __('The current URL will stop working and you will have to update the subscription in SNS.'), __('Regenerate'), true).then(function (ok) {
                if (!ok) { return; }
                api('/settings/sns/regenerate', { method: 'POST' }).then(function (s) { state.settings = s; router(); toast(__('Token regenerated')); });
            });
        });

        function loadEvents() {
            var box = $('#ases-sns-events', view);
            api('/sns/events').then(function (ev) {
                if (!ev.length) { box.innerHTML = emptyState('shield', __('No events'), __('No SNS notification has been received yet.')); return; }
                var map = { bounce: ['danger', __('Bounce')], complaint: ['danger', __('Complaint')], delivery: ['success', __('Delivery')], subscribed: ['info', __('Subscription')], error: ['warning', 'Error'] };
                box.innerHTML = '<ul class="ases-list">' + ev.map(function (x) {
                    var mm = map[x.type] || ['info', x.type];
                    return '<li><span class="ases-badge ases-badge--' + mm[0] + '">' + esc(mm[1]) + '</span><div class="ases-list__main"><span>' + esc(x.detail) + '</span></div><div class="ases-list__aside">' + esc(fmtDate(x.time)) + '</div></li>';
                }).join('') + '</ul>';
            }).catch(function () { box.innerHTML = ''; });
        }
        on(view, 'click', '[data-events-reload]', loadEvents);
        loadEvents();

        var S = state.supp, st;
        function loadSupp() {
            var box = $('#ases-supp', view);
            api('/suppressions?page=' + S.page + '&search=' + encodeURIComponent(S.search)).then(function (r) {
                if (!r.items.length) { box.innerHTML = emptyState('ban', __('The list is empty'), __('Addresses that bounce or complain will show up here.')); return; }
                var reasons = { bounce: ['danger', __('Bounce')], soft_bounce: ['warning', __('Soft bounce')], complaint: ['danger', __('Complaint')], manual: ['info', 'Manual'] };
                box.innerHTML = '<div class="ases-table-wrap"><table class="ases-table"><thead><tr><th>Email</th><th>' + __('Reason') + '</th><th>' + __('Details') + '</th><th>' + __('Date') + '</th><th class="is-actions"></th></tr></thead><tbody>' + r.items.map(function (i) {
                    var rr = reasons[i.reason] || ['info', i.reason];
                    return '<tr><td><strong>' + esc(i.email) + '</strong></td><td><span class="ases-badge ases-badge--' + rr[0] + '">' + esc(rr[1]) + '</span></td><td><span class="ases-meta">' + esc(i.details || '') + '</span></td><td class="is-nowrap ases-muted">' + esc(fmtDate(i.created_at)) + '</td><td class="is-actions"><button class="ases-btn ases-btn--xs" data-supp-del="' + esc(i.email) + '">' + __('Remove') + '</button></td></tr>';
                }).join('') + '</tbody></table></div>' + (r.pages > 1 ? pagination({ page: r.page, pages: r.pages, total: r.total, per_page: 20 }).replace(/data-page=/g, 'data-supp-page=') : '');
            });
        }
        on(view, 'input', '[data-supp-search]', function (e, el) { clearTimeout(st); st = setTimeout(function () { S.search = el.value; S.page = 1; loadSupp(); }, 300); });
        on(view, 'click', '[data-supp-page]', function (e, b) { S.page = +b.getAttribute('data-supp-page'); loadSupp(); });
        on(view, 'click', '[data-supp-add-btn]', function (e, b) {
            var inp = $('[data-supp-add]', view);
            busy(b, true);
            api('/suppressions', { method: 'POST', data: { email: inp.value } }).then(function () { busy(b, false); inp.value = ''; toast(__('Address added')); loadSupp(); }).catch(function (err) { busy(b, false); toast(errMsg(err), 'error'); });
        });
        on(view, 'click', '[data-supp-del]', function (e, b) {
            api('/suppressions/delete', { method: 'POST', data: { emails: [b.getAttribute('data-supp-del')] } }).then(function () { toast(__('Address removed from the list')); loadSupp(); });
        });
        loadSupp();
    };

    /* =================================================================
       Docs
       ================================================================= */

    VIEWS.docs = function () {
        var topics = [
            [__('SMTP or API?'), __('Both send through Amazon SES with the same deliverability. <strong>SMTP</strong> uses the SMTP credentials from the SES console (ports 587/465/2587/2465). <strong>API</strong> uses an IAM key and port 443, so it works even if your host blocks SMTP. You can have connections of both types.')],
            [__('How is the connection for each email chosen?'), __('By the sender (From). If it matches the main sender or an additional sender of a connection, that connection is used. Otherwise the default connection is used, which forces its own sender when “Force sender email” is on.')],
            [__('What does the fallback connection do?'), __('If the chosen connection fails (authentication error, quota exceeded, timeout…), the same email is retried right away with the fallback connection (another SES account/region or PHP mail()). The plugin that sent the email gets “sent” and the log marks it as “Sent (fallback)”.')],
            ['Error “535 Authentication Credentials Invalid”', __('The SMTP credentials are not valid for that region. SMTP passwords are different in each region: generate new ones in the chosen region or change the region.')],
            ['Error “Email address is not verified”', __('The sender is not verified, or your account is in the sandbox and the recipient is not verified either. Use a sender from your verified domain and request production access.')],
            [__('Cannot connect / timeout'), __('Many hosts block port 25 and sometimes 587. Try 2587 or 465/2465, or create an API connection (port 443).')],
            [__('How do I know whether an email was delivered?'), __('SES confirms acceptance with a Message-ID, which is stored in the log. To know whether it was delivered, bounced or caused a complaint, set up SNS under Alerts.')],
            [__('Does it work with WooCommerce, forms, etc.?'), __('Yes. Anything that uses wp_mail(), which is practically all of WordPress.')]
        ];
        view.innerHTML = pageHead(__('Documentation'), __('Everything you need to send WordPress emails through Amazon SES.')) +
            '<div class="ases-card" style="margin-bottom:20px"><div class="ases-card__body"><div class="ases-search" style="position:relative">' + icon('search') + '<input class="ases-input" type="search" data-doc-search placeholder="' + __('Search the documentation') + '" style="padding-left:32px"></div></div></div>' +
            '<div class="ases-grid ases-grid--main" style="align-items:start"><div class="ases-stack">' +
            card(icon('zap') + ' ' + __('Setup guide'), '',
                '<ol class="ases-steps">' +
                '<li><h4>' + __('Verify your domain in SES') + '</h4><p>' + __('AWS Console → <strong>Amazon SES</strong> → <strong>Identities</strong> → <em>Create identity</em> → Domain. Add the 3 DKIM CNAMEs to your DNS. With IAM keys you can do it from the connection info page.') + '</p></li>' +
                '<li><h4>' + __('Create the credentials') + '</h4><p>' + __('<strong>SMTP:</strong> SES → <em>SMTP settings</em> → <em>Create SMTP credentials</em>. <strong>API:</strong> IAM → Users → create a user with the policy from <a href="#/settings/tools">Tools</a> and generate an Access Key.') + '</p></li>' +
                '<li><h4>' + __('Create the connection') + '</h4><p>' + __('In <a href="#/settings/new">Settings → Add connection</a>, follow the wizard and use “Test credentials”.') + '</p></li>' +
                '<li><h4>' + __('Set up routing') + '</h4><p>' + __('Choose the default connection and a fallback one. Add additional senders to each connection if you send from several addresses.') + '</p></li>' +
                '<li><h4>' + __('Leave the sandbox') + '</h4><p>' + __('New accounts can only send to verified addresses (200/day).') + ' <a href="https://docs.aws.amazon.com/ses/latest/dg/request-production-access.html" target="_blank" rel="noopener">' + __('Request production access') + '</a>.</p></li>' +
                '<li><h4>' + __('Send a test') + '</h4><p>' + __('From <a href="#/test">Send test</a>, choosing the connection.') + '</p></li>' +
                '</ol>') +
            '<div class="ases-card"><div class="ases-card__head"><h3>' + __('Frequently asked questions') + '</h3></div><div class="ases-faq" data-faq>' +
            topics.map(function (t) { return '<details><summary>' + esc(t[0]) + '</summary><p>' + t[1] + '</p></details>'; }).join('') +
            '</div><div data-faq-empty style="display:none" class="ases-empty"><h4>' + __('No results') + '</h4><p class="ases-mb0">' + __('No topic matches your search.') + '</p></div></div>' +
            '</div><div class="ases-stack">' +
            card(__('Amazon SES ports'), '', '<table class="ases-table-kv"><tr><th>587 / 2587</th><td>' + __('STARTTLS — recommended') + '</td></tr><tr><th>465 / 2465</th><td>' + __('Implicit TLS (SSL)') + '</td></tr><tr><th>25</th><td>' + __('STARTTLS, often blocked') + '</td></tr><tr><th>443</th><td>' + __('API (API connections)') + '</td></tr></table>') +
            card(__('Usual limits'), '', '<table class="ases-table-kv"><tr><th>Sandbox</th><td>' + __('200 emails/24 h, 1/sec') + '</td></tr><tr><th>' + __('Maximum size') + '</th><td>' + __('40 MB per message') + '</td></tr><tr><th>' + __('Recipients') + '</th><td>' + __('50 per message') + '</td></tr></table>') +
            card('WP-CLI', '', codebox('wp ses-smtp connections\nwp ses-smtp check\nwp ses-smtp test you@example.com --connection=<id>\nwp ses-smtp stats\nwp ses-smtp prune')) +
            card(__('Useful links'), '', '<ul class="ases-list" style="margin:-20px">' +
                '<li><a href="https://console.aws.amazon.com/ses/home" target="_blank" rel="noopener">' + __('Amazon SES console') + '</a></li>' +
                '<li><a href="https://docs.aws.amazon.com/ses/latest/dg/smtp-credentials.html" target="_blank" rel="noopener">' + __('SES SMTP credentials') + '</a></li>' +
                '<li><a href="https://docs.aws.amazon.com/ses/latest/dg/regions.html#region-endpoints" target="_blank" rel="noopener">' + __('Endpoints by region') + '</a></li>' +
                '<li><a href="https://docs.aws.amazon.com/ses/latest/dg/monitor-sending-activity-using-notifications.html" target="_blank" rel="noopener">' + __('Notifications with SNS') + '</a></li>' +
                '<li>' + reviewLink(__('Leave a review on WordPress.org')) + '</li></ul>') +
            '</div></div>';

        on(view, 'input', '[data-doc-search]', function (e, el) {
            var q = el.value.trim().toLowerCase(), shown = 0;
            $$('[data-faq] details', view).forEach(function (d) {
                var hit = !q || d.textContent.toLowerCase().indexOf(q) >= 0;
                d.style.display = hit ? '' : 'none';
                d.open = !!q && hit;
                if (hit) { shown++; }
            });
            $('[data-faq-empty]', view).style.display = shown ? 'none' : '';
        });
    };

    /* ================================================================= */

    applyTheme();
    router();
})();
