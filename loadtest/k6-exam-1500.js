import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Rate } from 'k6/metrics';

/**
 * Portal Ujian OSIA — Load Test 1.500 Peserta Serentak (k6)
 *
 * Usage:
 *   k6 run -e BASE_URL=https://ujian.example.com -e EXAM_ID=3 loadtest/k6-exam-1500.js
 */

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const EXAM_ID = __ENV.EXAM_ID || '1';
const PASSWORD = __ENV.LOAD_PASSWORD || 'LoadTest2027!';

const autosaveLatency = new Trend('autosave_duration_ms');
const errorRate = new Rate('exam_flow_errors');

export const options = {
    stages: [
        { duration: '2m', target: 500 },
        { duration: '3m', target: 1500 },
        { duration: '5m', target: 1500 },
        { duration: '2m', target: 0 },
    ],
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<500'],
        autosave_duration_ms: ['p(95)<300'],
        exam_flow_errors: ['rate<0.01'],
    },
};

function extractCsrf(html) {
    const match = html.match(/name="csrf-token"\s+content="([^"]+)"/i)
        || html.match(/name="_token"\s+value="([^"]+)"/i);
    return match ? match[1] : '';
}

function extractBootstrap(html) {
    const match = html.match(/<script id="osia-cbt-bootstrap" type="application\/json">([\s\S]*?)<\/script>/);
    if (!match) return null;
    try {
        return JSON.parse(match[1]);
    } catch {
        return null;
    }
}

export default function () {
    const participantIndex = ((__VU - 1) % 1500) + 1;
    const username = `LOAD27${String(participantIndex).padStart(6, '0')}`;
    const jar = http.cookieJar();

    // 1. Login page & CSRF
    const loginPage = http.get(`${BASE_URL}/login`, { jar });
    const csrf1 = extractCsrf(loginPage.body || '');
    if (!check(loginPage, { 'GET /login 200': (r) => r.status === 200 && csrf1 !== '' })) {
        errorRate.add(1);
        return;
    }

    // 2. Submit login
    const loginRes = http.post(
        `${BASE_URL}/login`,
        { _token: csrf1, username, password: PASSWORD },
        { jar, redirects: 5 },
    );
    const csrf2 = extractCsrf(loginRes.body || '') || csrf1;
    if (!check(loginRes, { 'POST /login -> dashboard': (r) => r.status === 200 && r.url.includes('/dashboard') })) {
        errorRate.add(1);
        return;
    }

    sleep(Math.random() * 2 + 1);

    // 3. Start exam
    const startRes = http.post(
        `${BASE_URL}/exams/${EXAM_ID}/start`,
        { _token: csrf2 },
        { jar, redirects: 5 },
    );
    if (!check(startRes, { 'Start exam opens CBT room': (r) => r.status === 200 && r.url.includes('/exams/') })) {
        errorRate.add(1);
        return;
    }

    const noAnswerLeak = !(startRes.body || '').includes('"is_correct"');
    check(startRes, { 'No is_correct leaked to client': () => noAnswerLeak });

    const bootstrap = extractBootstrap(startRes.body || '');
    if (!bootstrap || !Array.isArray(bootstrap.questions) || bootstrap.questions.length === 0) {
        errorRate.add(1);
        return;
    }

    const roomCsrf = extractCsrf(startRes.body || '') || csrf2;
    const questions = bootstrap.questions;

    // 4. Simulate 20 autosave calls (debounce-like pacing)
    const sampleCount = Math.min(20, questions.length);
    for (let i = 0; i < sampleCount; i++) {
        const q = questions[i];
        const opt = q.options[Math.floor(Math.random() * q.options.length)];
        const saveRes = http.post(
            bootstrap.autosaveUrl,
            JSON.stringify({
                question_id: q.id,
                question_option_id: opt.id,
                is_doubtful: i % 7 === 0,
            }),
            {
                jar,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': roomCsrf,
                },
            },
        );
        autosaveLatency.add(saveRes.timings.duration);
        if (!check(saveRes, { 'Autosave 200': (r) => r.status === 200 })) {
            errorRate.add(1);
        }
        sleep(Math.random() * 1.5 + 0.5);
    }

    // 5. Submit final exam
    const submitRes = http.post(
        bootstrap.submitUrl,
        JSON.stringify({}),
        {
            jar,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': roomCsrf,
            },
        },
    );
    if (!check(submitRes, { 'Submit 200/422': (r) => r.status === 200 || r.status === 422 })) {
        errorRate.add(1);
        return;
    }

    // 6. Visit result page
    const resultRes = http.get(bootstrap.resultUrl, { jar });
    if (!check(resultRes, { 'Result page 200': (r) => r.status === 200 })) {
        errorRate.add(1);
        return;
    }

    // 7. Clean logout to release single-session lock
    const resultCsrf = extractCsrf(resultRes.body || '') || roomCsrf;
    http.post(`${BASE_URL}/logout`, { _token: resultCsrf }, { jar });

    errorRate.add(0);
}
