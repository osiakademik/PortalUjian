import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Trend, Rate } from 'k6/metrics';

/**
 * Portal Ujian OSIA — Load Test 2.500 Peserta Serentak + 5 Admin Monitoring (k6)
 *
 * Contoh penggunaan:
 *   k6 run -e BASE_URL=https://ujian.example.com -e VUS=2500 \
 *     -e CREDENTIALS_FILE=../storage/app/loadtest/credentials.csv \
 *     -e ADMIN_EMAIL=admin@osia.id -e ADMIN_PASSWORD=AdminPassword \
 *     loadtest/k6-exam-2500.js
 */

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const VUS = parseInt(__ENV.VUS || '2500', 10);
const CREDENTIALS_FILE = __ENV.CREDENTIALS_FILE || '../storage/app/loadtest/credentials.csv';
const ADMIN_EMAIL = __ENV.ADMIN_EMAIL || 'admin@osia.id';
const ADMIN_PASSWORD = __ENV.ADMIN_PASSWORD || 'AdminOsia2027!';

const credentials = new SharedArray('participants', function () {
    const raw = open(CREDENTIALS_FILE).trim().split(/\r?\n/);
    return raw.slice(1).filter(Boolean).map((line) => {
        const [username, password, exam_id] = line.split(',');
        return { username: username.trim(), password: password.trim(), exam_id: exam_id.trim() };
    });
});

const loginLatency = new Trend('login_duration_ms');
const autosaveLatency = new Trend('autosave_duration_ms');
const pingLatency = new Trend('ping_duration_ms');
const errorRate = new Rate('exam_flow_errors');

export const options = {
    scenarios: {
        participants: {
            executor: 'ramping-vus',
            exec: 'participantFlow',
            startVUs: 0,
            stages: [
                { duration: '2m', target: VUS },
                { duration: '5m', target: VUS },
                { duration: '1m', target: 0 },
            ],
        },
        admin_monitoring: {
            executor: 'constant-vus',
            exec: 'adminMonitoringFlow',
            vus: 5,
            duration: '8m',
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        login_duration_ms: ['p(95)<2000'],
        autosave_duration_ms: ['p(95)<500'],
        ping_duration_ms: ['p(95)<500'],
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

export function participantFlow() {
    const cred = credentials[(__VU - 1) % credentials.length];
    const jar = http.cookieJar();

    const loginPage = http.get(`${BASE_URL}/login`, { jar });
    const csrf1 = extractCsrf(loginPage.body || '');
    if (!check(loginPage, { 'GET /login 200': (r) => r.status === 200 && csrf1 !== '' })) {
        errorRate.add(1);
        return;
    }

    const loginRes = http.post(
        `${BASE_URL}/login`,
        { _token: csrf1, username: cred.username, password: cred.password },
        { jar },
    );
    loginLatency.add(loginRes.timings.duration);

    if (!check(loginRes, { 'POST /login OK': (r) => r.status === 200 })) {
        errorRate.add(1);
        return;
    }

    const csrfDash = extractCsrf(loginRes.body || '');
    const startRes = http.post(
        `${BASE_URL}/exams/${cred.exam_id}/start`,
        { _token: csrfDash },
        { jar },
    );

    const bootstrap = extractBootstrap(startRes.body || '');
    if (!bootstrap || !bootstrap.autosaveUrl || !bootstrap.questions || bootstrap.questions.length === 0) {
        errorRate.add(1);
        return;
    }

    const csrfExam = extractCsrf(startRes.body || '');

    // Simulasi pengerjaan realistis: autosave tiap 20-30 detik dengan jitter, ping tiap 25 detik
    for (let i = 0; i < Math.min(4, bootstrap.questions.length); i++) {
        const q = bootstrap.questions[i];
        const opt = q.options[i % q.options.length];

        const saveRes = http.post(
            bootstrap.autosaveUrl,
            JSON.stringify({
                question_id: q.id,
                question_option_id: opt.id,
                is_doubtful: false,
            }),
            {
                jar,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfExam,
                },
            },
        );
        autosaveLatency.add(saveRes.timings.duration);

        if (!check(saveRes, { 'autosave 200': (r) => r.status === 200 })) {
            errorRate.add(1);
        }

        sleep(20 + Math.random() * 10);

        if (bootstrap.pingUrl) {
            const pingRes = http.post(
                bootstrap.pingUrl,
                JSON.stringify({}),
                {
                    jar,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfExam,
                    },
                },
            );
            pingLatency.add(pingRes.timings.duration);
            if (!check(pingRes, { 'ping 200': (r) => r.status === 200 })) {
                errorRate.add(1);
            }
        }
    }

    const submitRes = http.post(
        bootstrap.submitUrl,
        JSON.stringify({}),
        {
            jar,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfExam,
            },
        },
    );
    check(submitRes, { 'submit 200/422': (r) => r.status === 200 || r.status === 422 });
}

export function adminMonitoringFlow() {
    const jar = http.cookieJar();
    const loginPage = http.get(`${BASE_URL}/admin/login`, { jar });
    const csrf = extractCsrf(loginPage.body || '');

    const loginRes = http.post(
        `${BASE_URL}/admin/login`,
        { _token: csrf, email: ADMIN_EMAIL, password: ADMIN_PASSWORD },
        { jar },
    );

    if (!check(loginRes, { 'admin login 200': (r) => r.status === 200 })) {
        return;
    }

    for (let i = 0; i < 10; i++) {
        const monRes = http.get(`${BASE_URL}/admin/monitoring/data`, {
            jar,
            headers: { Accept: 'application/json' },
        });
        check(monRes, { 'monitoring data 200': (r) => r.status === 200 });
        sleep(15);
    }
}
