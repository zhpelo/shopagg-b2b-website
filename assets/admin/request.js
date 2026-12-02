(() => {
    'use strict';

    function errorMessage(payload, fallback) {
        const messages = payload?.data?.messages;
        if (Array.isArray(messages) && messages.length) return messages.map(String).join('；');
        if (typeof payload?.message === 'string' && payload.message) return payload.message;
        if (typeof payload?.error === 'string' && payload.error) return payload.error;
        return fallback;
    }

    function parseResponse(text, status, responseUrl = '', fallback = '请求失败') {
        const base = document.documentElement.dataset.appBasePath || '';
        if (responseUrl && new URL(responseUrl, window.location.href).pathname === `${base}/admin/login`) {
            throw new Error('登录已失效，请重新登录后重试');
        }
        let payload;
        try { payload = text ? JSON.parse(text) : {}; }
        catch (_) { throw new Error(status === 401 ? '登录已失效，请重新登录后重试' : `${fallback}：服务器返回了无效响应`); }
        if (status < 200 || status >= 300 || payload?.success === false || payload?.error) {
            throw new Error(errorMessage(payload, fallback));
        }
        return payload;
    }

    async function request(url, options = {}) {
        const {errorMessage: fallback = '请求失败', ...settings} = options;
        const headers = new Headers(settings.headers || {});
        if (!headers.has('Accept')) headers.set('Accept', 'application/json');
        if (!headers.has('X-Requested-With')) headers.set('X-Requested-With', 'XMLHttpRequest');
        const method = (settings.method || 'GET').toUpperCase();
        if (method !== 'GET' && method !== 'HEAD' && settings.body instanceof FormData && !settings.body.has('csrf')) {
            settings.body.set('csrf', document.documentElement.dataset.adminCsrf || '');
        }
        const response = await fetch(url, {...settings, headers});
        return parseResponse(await response.text(), response.status, response.url, fallback);
    }

    // Cancellation saves work; the sequence also protects against transports that cannot abort.
    function latest() {
        let sequence = 0;
        let controller;
        return {
            cancel() { sequence++; controller?.abort(); },
            async request(url, options = {}) {
                const current = ++sequence;
                controller?.abort();
                controller = new AbortController();
                try {
                    const payload = await request(url, {...options, signal: controller.signal});
                    return current === sequence ? payload : null;
                } catch (error) {
                    if (current !== sequence || error.name === 'AbortError') return null;
                    throw error;
                }
            }
        };
    }

    function markSubmitting(form) {
        if (form.dataset.adminSubmitting === 'true') return false;
        form.dataset.adminSubmitting = 'true';
        form.setAttribute('aria-busy', 'true');
        // Keep successful controls enabled so the clicked save_action reaches PHP.
        return true;
    }

    function submitForm(form) {
        if (form && markSubmitting(form)) HTMLFormElement.prototype.submit.call(form);
    }

    function resetSubmitting(form) {
        delete form.dataset.adminSubmitting;
        form.removeAttribute('aria-busy');
    }

    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
        if (!markSubmitting(form)) {
            event.preventDefault();
            return;
        }
        // A later plugin listener may handle this through AJAX instead of navigating.
        window.setTimeout(() => { if (event.defaultPrevented) resetSubmitting(form); }, 0);
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-admin-submitting]').forEach(resetSubmitting);
    });
    window.AdminRequest = {request, parseResponse, latest, submitForm};
})();
