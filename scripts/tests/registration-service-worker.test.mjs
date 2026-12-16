import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');
const version = source.match(/const CACHE_VERSION = "([^"]+)"/)[1];
function worker(overrides = {}) {
    const listeners = new Map();
    const context = {
        URL, console,
        self: {location: {origin: 'https://example.test'}, addEventListener: (name, callback) => listeners.set(name, callback),
            clients: {claim: async () => {}}, skipWaiting: async () => {}},
        fetch: async () => {throw new Error('offline');},
        caches: {open: async () => {throw new Error('Private endpoint touched cache');}, match: async () => ({privateCachedRecord: true})},
        ...overrides,
    };
    vm.runInNewContext(source, context);
    return listeners;
}

test('private registration list, details and CSV never use offline cache', async () => {
    const listeners = worker();
    for (const path of ['/api/admin/registrations?status=pending', '/api/admin/registrations/12', '/api/admin/registrations/export']) {
        let response;
        listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test'+path}, respondWith: promise => {response = promise;}});
        await assert.rejects(response, /offline/);
    }
});

test('online private requests preserve authentication and explicitly bypass browser cache', async () => {
    const expected = {ok: true};
    const request = {method: 'GET', mode: 'cors', url: 'https://example.test/api/admin/registrations/export', headers: {'X-Auth-Token': 'test-fixture'}};
    const listeners = worker({fetch: async (actual, options) => {
        assert.equal(actual, request);
        assert.equal(options.cache, 'no-store');
        return expected;
    }});
    let response;
    listeners.get('fetch')({request, respondWith: promise => {response = promise;}});
    assert.equal(await response, expected);
});

test('activation removes previously cached registration responses and preserves other current data', async () => {
    const removed = [];
    const paths = ['/api/admin/registrations', '/api/admin/registrations/12', '/api/admin/registrations/export', '/api/grades', '/logo.png'];
    const listeners = worker({caches: {
        keys: async () => [version+'-runtime', version+'-shell'],
        delete: async () => {throw new Error('Unrelated current cache removed');},
        open: async () => ({keys: async () => paths.map(path => ({url: 'https://example.test'+path})),
            delete: async request => {removed.push(new URL(request.url).pathname);}}),
    }});
    let activated;
    listeners.get('activate')({waitUntil: promise => {activated = promise;}});
    await activated;
    assert.deepEqual(removed.sort(), paths.slice(0, 3).sort());
});

test('other API offline behavior remains unchanged', async () => {
    const listeners = worker();
    let response;
    listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test/api/grades'}, respondWith: promise => {response = promise;}});
    assert.deepEqual(await response, {privateCachedRecord: true});
});

test('lesson content and classroom access never fall back to another session’s cached data', async () => {
    const removed = [];
    const paths = ['/api/lessons', '/api/lessons/all', '/api/lessons/12/pdf/lesson', '/api/myCourses',
        '/api/lesson-progress/12', '/api/lesson-access/list_request', '/api/package-access/requests',
        '/api/classroom-access/courses', '/api/classroom-access/courses/8/12/topics', '/api/admin/lessons', '/api/student/dashboard', '/api/getStudents'];
    const listeners = worker({caches: {
        keys: async () => [version+'-runtime'],
        open: async () => ({
            keys: async () => [...paths, '/api/grades'].map(path => ({url: 'https://example.test'+path})),
            delete: async request => {removed.push(new URL(request.url).pathname);},
        }),
    }});
    for (const path of paths) {
        let response;
        listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test'+path}, respondWith: promise => {response = promise;}});
        await assert.rejects(response, /offline/);
    }
    let activated;
    listeners.get('activate')({waitUntil: promise => {activated = promise;}});
    await activated;
    assert.deepEqual(removed.sort(), paths.sort());
});

test('question review never falls back to stale counts or cached private PDFs', async () => {
    const paths = ['/api/admin/question-reviews?starter_view=overview', '/api/admin/question-reviews/counts',
        '/api/admin/question-reviews/pdfs/12', '/api/admin/question-corrections'];
    const removed = [];
    const listeners = worker({caches: {
        keys: async () => [version+'-runtime'],
        match: async () => ({stale: true}),
        open: async () => ({
            keys: async () => [...paths, '/logo.png'].map(path => ({url: 'https://example.test'+path})),
            delete: async request => {removed.push(new URL(request.url).pathname);},
        }),
    }});
    for (const path of paths) {
        let response;
        listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test'+path}, respondWith: promise => {response = promise;}});
        await assert.rejects(response, /offline/);
    }
    let activated;
    listeners.get('activate')({waitUntil: promise => {activated = promise;}});
    assert.deepEqual(await activated.then(() => removed), paths.map(path => path.split('?')[0]));
});

test('saved papers and diagrams never return another account cached data offline', async () => {
    const listeners = worker();
    for (const path of ['/api/announcement', '/api/admin/announcement', '/api/test-papers/attention', '/api/test-papers?page=2', '/api/test-papers/paper-id', '/api/test-papers/paper-id/diagrams/hash', '/api/admin/test-papers']) {
        let response;
        listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test'+path}, respondWith: promise => {response = promise;}});
        await assert.rejects(response, /offline/);
    }
});

test('automatic assessment enrolments and shortages bypass account caches', async () => {
    const listeners = worker();
    let response;
    listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test/api/admin/automatic-test-papers?student_id=4'}, respondWith: promise => {response = promise;}});
    await assert.rejects(response, /offline/);
});

test('weekly WhatsApp previews never return a cached student report offline', async () => {
    const listeners = worker();
    let response;
    listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test/api/whatsapp/weekly-preview/12'}, respondWith: promise => {response = promise;}});
    await assert.rejects(response, /offline/);
});

test('answer keys and draft solutions are never available from an offline account cache', async () => {
    const listeners = worker();
    for (const path of ['/api/admin/generation-report', '/api/admin/generation-report/topic', '/api/test-papers/practice/topics', '/api/admin/question-answer-keys', '/api/admin/question-answer-keys?grade_id=2', '/api/admin/question-answer-keys/questions/fingerprint']) {
        let response;
        listeners.get('fetch')({request: {method: 'GET', mode: 'cors', url: 'https://example.test'+path}, respondWith: promise => {response = promise;}});
        await assert.rejects(response, /offline/);
    }
});

test('activation purges cached answer keys without deleting other current cached resources', async () => {
    const removed = [];
    const paths = ['/api/admin/question-answer-keys', '/api/admin/question-answer-keys/questions/id', '/api/admin/generation-report', '/logo.png'];
    const listeners = worker({caches: {
        keys: async () => [version+'-runtime'], delete: async () => {},
        open: async () => ({keys: async () => paths.map(path => ({url: 'https://example.test'+path})),
            delete: async request => {removed.push(new URL(request.url).pathname);}}),
    }});
    let activated;
    listeners.get('activate')({waitUntil: promise => {activated = promise;}});
    await activated;
    assert.deepEqual(removed.sort(), paths.slice(0, -1).sort());
});

test('activation removes saved paper data and preserves unrelated cached resources', async () => {
    const removed = [];
    const paths = ['/api/test-papers', '/api/test-papers/one', '/api/test-papers/one/diagrams/hash', '/api/admin/test-papers', '/api/test-papers/attention', '/logo.png'];
    const listeners = worker({caches: {
        keys: async () => [version+'-runtime'], delete: async () => {},
        open: async () => ({keys: async () => paths.map(path => ({url: 'https://example.test'+path})),
            delete: async request => {removed.push(new URL(request.url).pathname);}}),
    }});
    let activated;
    listeners.get('activate')({waitUntil: promise => {activated = promise;}});
    await activated;
    assert.deepEqual(removed.sort(), paths.slice(0, 5).sort());
});

test('cold cache-only resume requests can reach the network instead of ERR_CACHE_MISS', async () => {
    const cached = [];
    const expected = {ok: true, clone() {return this;}};
    const request = {method: 'GET', mode: 'same-origin', cache: 'only-if-cached',
        url: 'https://example.test/lessons/1/1?resume=387&video=lesson'};
    const listeners = worker({
        caches: {open: async () => ({match: async () => undefined, put: (key, value) => {cached.push([key, value]);}})},
        fetch: async (actual, options) => {
            assert.equal(actual, request);
            if (options?.cache !== 'no-store') throw new Error('net::ERR_CACHE_MISS');
            return expected;
        },
    });
    let response;
    listeners.get('fetch')({request, respondWith: promise => {response = promise;}});
    assert.equal(await response, expected);
    assert.deepEqual(cached, [[request, expected]]);
});

test('ordinary asset requests preserve their browser cache policy and offline fallback', async () => {
    const expected = {cachedAsset: true};
    const request = {method: 'GET', mode: 'cors', cache: 'reload', url: 'https://example.test/build/assets/app.js'};
    let fetched;
    const listeners = worker({
        caches: {open: async () => ({match: async () => expected})},
        fetch: async (actual, options) => {assert.equal(actual, request); assert.equal(options, undefined); fetched = true; throw new Error('offline');},
    });
    let response;
    listeners.get('fetch')({request, respondWith: promise => {response = promise;}});
    assert.equal(await response, expected);
    assert.equal(fetched, true);
});
