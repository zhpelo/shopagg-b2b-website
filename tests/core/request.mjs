import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const listeners = {};
const forms = [];
const timers = [];
class Form {
    constructor() { this.dataset = {}; this.method = 'post'; this.attributes = {}; this.submissions = 0; forms.push(this); }
    setAttribute(key, value) { this.attributes[key] = value; }
    removeAttribute(key) { delete this.attributes[key]; }
    submit() { this.submissions++; }
}
let fetchImpl;
const context = {
    URL, Headers, FormData, AbortController, HTMLFormElement: Form,
    document: {documentElement: {dataset: {appBasePath: '/subdir', adminCsrf: 'fixture-token'}},
        addEventListener: (name, fn) => { listeners[name] = fn; }, querySelectorAll: () => forms},
    window: {location: {href: 'http://fixture.test/subdir/admin'}, addEventListener: (name, fn) => { listeners[name] = fn; }, setTimeout: fn => timers.push(fn)},
    fetch: (...args) => fetchImpl(...args),
};
vm.runInNewContext(fs.readFileSync(new URL('../../assets/admin/request.js', import.meta.url), 'utf8'), context);
const api = context.window.AdminRequest;
let checks = 0;
const check = (value, label) => { assert.ok(value, label); checks++; };
const response = (body, status = 200, url = 'http://fixture.test/subdir/admin/test') => ({text: async () => body, status, url});
check(api.parseResponse('{"url":"/uploads/image.png"}', 200).url === '/uploads/image.png', 'Legacy upload payload remains intact');
for (const [payload, status, message] of [
    ['{"success":false,"data":{"messages":["first","second"]}}', 400, 'first；second'],
    ['{"message":"Denied"}', 403, 'Denied'], ['{"error":"Bad upload"}', 200, 'Bad upload'],
    ['<html>error</html>', 500, '请求失败：服务器返回了无效响应'],
]) {
    assert.throws(() => api.parseResponse(payload, status), {message}); checks++;
}
assert.throws(() => api.parseResponse('<html>Login</html>', 200, 'http://fixture.test/subdir/admin/login'), /登录已失效/); checks++;
const body = new FormData();
body.append('name', 'Fixture');
fetchImpl = async (url, options) => {
    check(options.headers.get('Accept') === 'application/json' && options.headers.get('X-Requested-With') === 'XMLHttpRequest', 'JSON negotiation is shared');
    check(options.body.get('csrf') === 'fixture-token', 'Write requests automatically carry CSRF');
    return response('{"success":true}');
};
await api.request('/subdir/admin/test', {method: 'POST', body});
body.set('csrf', 'explicit');
fetchImpl = async (_, options) => {
    check(options.body.get('csrf') === 'explicit', 'Explicit tokens are preserved');
    return response('{}');
};
await api.request('/subdir/admin/test', {method: 'POST', body});

const pending = [];
fetchImpl = (url, options) => new Promise((resolve, reject) => pending.push({url, options, resolve, reject}));
const latest = api.latest();
const first = latest.request('/first');
const second = latest.request('/second');
check(pending[0].options.signal.aborted, 'New reads cancel previous requests');
pending[1].resolve(response('{"value":"new"}'));
check((await second).value === 'new', 'Latest response is accepted');
pending[0].resolve(response('{"value":"old"}'));
check(await first === null, 'Late stale success is ignored even when abort is ineffective');
const oldError = latest.request('/old-error');
const current = latest.request('/current');
pending[2].reject(new Error('late failure'));
pending[3].resolve(response('{}'));
check(await oldError === null && await current !== null, 'Late errors cannot replace current results');
const canceled = latest.request('/closing');
latest.cancel();
pending[4].resolve(response('{}'));
check(await canceled === null, 'Closing a dialog invalidates pending results');
const failure = latest.request('/failure');
pending[5].reject(new Error('current failure'));
await assert.rejects(failure, /current failure/); checks++;

const form = new Form();
const event = () => ({target: form, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }});
const initial = event(); listeners.submit(initial);
const repeated = event(); listeners.submit(repeated);
check(!initial.defaultPrevented && repeated.defaultPrevented, 'Only the second native submission is blocked');
check(form.attributes['aria-busy'] === 'true', 'Pending native forms expose busy state');
listeners.pageshow();
const resumed = event(); listeners.submit(resumed);
check(!resumed.defaultPrevented, 'Browser back/forward restores usable forms');
const direct = new Form(); api.submitForm(direct); api.submitForm(direct);
check(direct.submissions === 1, 'Direct programmatic actions are also protected from duplicate submission');
listeners.pageshow();
const ajax = event(); listeners.submit(ajax); ajax.preventDefault();
timers.splice(0).forEach(fn => fn());
check(!form.dataset.adminSubmitting && !form.attributes['aria-busy'], 'Later plugin AJAX handlers must not leave a native submission lock');
const afterAjax = event(); listeners.submit(afterAjax);
check(!afterAjax.defaultPrevented, 'A form remains usable after a plugin handles submission');
listeners.pageshow();
const handled = event(); handled.preventDefault(); listeners.submit(handled);
check(!form.dataset.adminSubmitting, 'Previously handled submissions remain owned by their plugin');
console.log(`PASS request: ${checks} checks; errors, CSRF, stale reads and repeat submissions`);
