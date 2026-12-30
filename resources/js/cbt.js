/**
 * Portal Ujian OSIA — Lightweight CBT Engine (Zero-dependency, mobile-first).
 * Supports:
 * - Server-offset countdown timer
 * - Instant client-side question navigation
 * - Debounced autosave with localStorage offline queue & automatic retry
 * - Confirmation modal & auto-submit on expiry
 */

function initOsiaCbt() {
    const root = document.getElementById('osia-cbt-app');
    const bootstrapEl = document.getElementById('osia-cbt-bootstrap');
    if (!root || !bootstrapEl) {
        return;
    }

    let data;
    try {
        data = JSON.parse(bootstrapEl.textContent || '{}');
    } catch {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const queueKey = `osia_exam_queue_${data.sessionId}`;
    const questions = Array.isArray(data.questions) ? data.questions : [];
    const answers = {};

    // Hydrate server answers
    if (data.answers && typeof data.answers === 'object') {
        Object.keys(data.answers).forEach((qId) => {
            answers[qId] = {
                question_option_id: data.answers[qId].question_option_id ?? null,
                is_doubtful: Boolean(data.answers[qId].is_doubtful),
            };
        });
    }

    // Hydrate & merge unsynced localStorage queue
    let pendingQueue = readQueue();
    Object.keys(pendingQueue).forEach((qId) => {
        answers[qId] = {
            question_option_id: pendingQueue[qId].question_option_id ?? null,
            is_doubtful: Boolean(pendingQueue[qId].is_doubtful),
        };
    });

    let serverOffsetMs = (data.serverNowMs || Date.now()) - Date.now();
    let endsAtMs = data.endsAtMs || (Date.now() + serverOffsetMs);

    let currentIndex = 0;
    let saveTimer = null;
    let retryTimer = null;
    let isFlushing = false;
    let isSubmitting = false;
    let autoSubmitTriggered = false;

    // DOM elements
    const elTimer = document.getElementById('cbt-timer');
    const elTimerBadge = document.getElementById('cbt-timer-badge');
    const elSyncDot = document.getElementById('cbt-sync-dot');
    const elSyncText = document.getElementById('cbt-sync-text');
    const elQNumber = document.getElementById('cbt-question-number');
    const elQTotal = document.getElementById('cbt-question-total');
    const elQText = document.getElementById('cbt-question-text');
    const elQImageWrap = document.getElementById('cbt-question-image-wrap');
    const elQImage = document.getElementById('cbt-question-image');
    const elOptions = document.getElementById('cbt-options');
    const elDoubtful = document.getElementById('cbt-doubtful-toggle');
    const elPrev = document.getElementById('cbt-btn-prev');
    const elNext = document.getElementById('cbt-btn-next');
    const elNavDesktop = document.getElementById('cbt-nav-grid-desktop');
    const elNavMobile = document.getElementById('cbt-nav-grid-mobile');
    const elCountAnswered = document.getElementById('cbt-count-answered');
    const elCountDoubtful = document.getElementById('cbt-count-doubtful');
    const elCountEmpty = document.getElementById('cbt-count-empty');
    const elMobileDrawer = document.getElementById('cbt-mobile-drawer');
    const elOpenDrawer = document.getElementById('cbt-open-drawer');
    const elCloseDrawer = document.getElementById('cbt-close-drawer');
    const elSubmitModal = document.getElementById('cbt-submit-modal');
    const elSubmitSummary = document.getElementById('cbt-submit-summary');
    const elConfirmSubmit = document.getElementById('cbt-confirm-submit');
    const elCancelSubmit = document.getElementById('cbt-cancel-submit');
    const elOpenSubmitButtons = document.querySelectorAll('[data-open-submit]');
    const elOfflineBanner = document.getElementById('cbt-offline-banner');
    const elQuestionCard = document.getElementById('cbt-question-card');
    const elZoomOut = document.getElementById('cbt-zoom-out');
    const elZoomReset = document.getElementById('cbt-zoom-reset');
    const elZoomIn = document.getElementById('cbt-zoom-in');
    const elZoomLive = document.getElementById('cbt-zoom-live');
    const elLightbox = document.getElementById('cbt-image-lightbox');
    const elLightboxImg = document.getElementById('cbt-lightbox-img');
    const elLightboxClose = document.getElementById('cbt-lightbox-close');

    const ZOOM_STEPS = [100, 115, 130, 150, 175, 200];
    const zoomStorageKey = data.participantId ? `osia:textScale:${data.participantId}` : 'osia:textScale';

    function readZoomScale() {
        try {
            const raw = localStorage.getItem(zoomStorageKey);
            const parsed = raw ? Number(raw) : 100;
            return ZOOM_STEPS.includes(parsed) ? parsed : 100;
        } catch {
            return 100;
        }
    }

    function applyZoomScale(scalePct, announce = false) {
        const validPct = ZOOM_STEPS.includes(scalePct) ? scalePct : 100;
        if (elQuestionCard) {
            elQuestionCard.style.setProperty('--soal-scale', String(validPct / 100));
        }
        if (elZoomReset) {
            elZoomReset.textContent = `${validPct}%`;
        }
        if (elZoomOut) {
            elZoomOut.disabled = validPct <= ZOOM_STEPS[0];
        }
        if (elZoomIn) {
            elZoomIn.disabled = validPct >= ZOOM_STEPS[ZOOM_STEPS.length - 1];
        }
        if (announce && elZoomLive) {
            elZoomLive.textContent = `Ukuran teks ${validPct} persen`;
        }
        try {
            localStorage.setItem(zoomStorageKey, String(validPct));
        } catch {
            // Storage disabled; keep working for current session.
        }
        return validPct;
    }

    let currentZoomPct = applyZoomScale(readZoomScale(), false);

    function openLightbox(src, alt) {
        if (!elLightbox || !elLightboxImg || !src) return;
        elLightboxImg.src = src;
        elLightboxImg.alt = alt || 'Tampilan penuh gambar soal';
        elLightbox.classList.remove('hidden');
        elLightbox.classList.add('flex');
    }

    function closeLightbox() {
        if (!elLightbox) return;
        elLightbox.classList.add('hidden');
        elLightbox.classList.remove('flex');
    }

    function readQueue() {
        try {
            const raw = localStorage.getItem(queueKey);
            const parsed = raw ? JSON.parse(raw) : {};
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch {
            return {};
        }
    }

    function writeQueue(queue) {
        try {
            if (Object.keys(queue).length === 0) {
                localStorage.removeItem(queueKey);
            } else {
                localStorage.setItem(queueKey, JSON.stringify(queue));
            }
        } catch {
            // Storage quota exceeded or disabled; continue in memory.
        }
    }

    function setSyncState(state, message) {
        if (!elSyncDot || !elSyncText) return;
        elSyncDot.className = 'w-2 h-2 rounded-full shrink-0 ';
        if (state === 'saved') {
            elSyncDot.className += 'bg-emerald-500';
        } else if (state === 'saving') {
            elSyncDot.className += 'bg-sky-500 animate-pulse';
        } else if (state === 'offline') {
            elSyncDot.className += 'bg-amber-500';
        } else {
            elSyncDot.className += 'bg-rose-500';
        }
        elSyncText.textContent = message;

        if (elOfflineBanner) {
            elOfflineBanner.classList.toggle('hidden', navigator.onLine && state !== 'offline');
        }
    }

    function getCounts() {
        let answered = 0;
        let doubtful = 0;
        questions.forEach((q) => {
            const ans = answers[String(q.id)];
            const hasOption = ans && ans.question_option_id !== null && ans.question_option_id !== undefined;
            if (ans && ans.is_doubtful) {
                doubtful++;
            } else if (hasOption) {
                answered++;
            }
        });
        const total = questions.length;
        const empty = Math.max(0, total - answered - doubtful);
        return { answered, doubtful, empty, total };
    }

    function updateCounters() {
        const { answered, doubtful, empty } = getCounts();
        if (elCountAnswered) elCountAnswered.textContent = String(answered);
        if (elCountDoubtful) elCountDoubtful.textContent = String(doubtful);
        if (elCountEmpty) elCountEmpty.textContent = String(empty);
    }

    function buildNavGrid(container) {
        if (!container) return;
        container.innerHTML = '';
        questions.forEach((q, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = String(idx + 1);
            btn.dataset.navIndex = String(idx);
            btn.className = navButtonClass(q, idx);
            btn.addEventListener('click', () => {
                goToQuestion(idx);
                if (elMobileDrawer && !elMobileDrawer.classList.contains('hidden')) {
                    elMobileDrawer.classList.add('hidden');
                }
            });
            container.appendChild(btn);
        });
    }

    function navButtonClass(q, idx) {
        const ans = answers[String(q.id)];
        const hasOption = ans && ans.question_option_id !== null && ans.question_option_id !== undefined;
        const isDoubtful = ans && ans.is_doubtful;
        const isCurrent = idx === currentIndex;

        let base = 'h-10 w-full rounded-xl text-sm font-semibold border transition flex items-center justify-center ';
        if (isDoubtful) {
            base += 'bg-amber-400 text-amber-950 border-amber-500 ';
        } else if (hasOption) {
            base += 'bg-[#0077E6] text-white border-[#0077E6] ';
        } else {
            base += 'bg-white text-slate-700 border-slate-200 hover:border-[#0077E6] ';
        }

        if (isCurrent) {
            base += 'ring-2 ring-offset-2 ring-[#041E4E] scale-[1.03] ';
        }

        return base;
    }

    function refreshNavButtons() {
        [elNavDesktop, elNavMobile].forEach((container) => {
            if (!container) return;
            container.querySelectorAll('button[data-nav-index]').forEach((btn) => {
                const idx = Number(btn.dataset.navIndex);
                if (questions[idx]) {
                    btn.className = navButtonClass(questions[idx], idx);
                }
            });
        });
        updateCounters();
    }

    function renderQuestion(idx) {
        const q = questions[idx];
        if (!q) {
            if (elQText) elQText.textContent = 'Belum ada soal pada ujian ini.';
            if (elOptions) elOptions.innerHTML = '';
            return;
        }

        if (elQNumber) elQNumber.textContent = String(idx + 1);
        if (elQTotal) elQTotal.textContent = String(questions.length);
        if (elQText) elQText.textContent = q.question_text;

        if (elQImageWrap && elQImage) {
            if (q.image_url) {
                elQImage.src = q.image_url;
                elQImageWrap.classList.remove('hidden');
            } else {
                elQImage.removeAttribute('src');
                elQImageWrap.classList.add('hidden');
            }
        }

        const qKey = String(q.id);
        const currentAns = answers[qKey] || { question_option_id: null, is_doubtful: false };

        if (elDoubtful) {
            elDoubtful.checked = Boolean(currentAns.is_doubtful);
        }

        if (elOptions) {
            elOptions.innerHTML = '';
            (q.options || []).forEach((opt) => {
                const isSelected = currentAns.question_option_id !== null && Number(currentAns.question_option_id) === Number(opt.id);

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `option-tile w-full text-left rounded-2xl border p-3.5 sm:p-4 flex items-start gap-3.5 bg-white ${
                    isSelected ? 'is-selected border-[#0077E6]' : 'border-slate-200'
                }`;

                const badge = document.createElement('span');
                badge.className = `option-badge w-9 h-9 rounded-xl shrink-0 font-bold text-sm flex items-center justify-center transition ${
                    isSelected ? 'bg-[#0077E6] text-white' : 'bg-slate-100 text-[#041E4E]'
                }`;
                badge.textContent = opt.label;

                const body = document.createElement('div');
                body.className = 'flex-1 min-w-0 pt-1';

                const text = document.createElement('div');
                text.className = 'option-text text-slate-800 text-sm sm:text-base leading-relaxed whitespace-pre-line break-words';
                text.textContent = opt.option_text;
                body.appendChild(text);

                if (opt.image_url) {
                    const img = document.createElement('img');
                    img.src = opt.image_url;
                    img.alt = `Gambar opsi ${opt.label}`;
                    img.className = 'mt-3 max-h-56 rounded-xl border border-slate-200 object-contain bg-white';
                    body.appendChild(img);
                }

                btn.appendChild(badge);
                btn.appendChild(body);

                btn.addEventListener('click', () => {
                    selectOption(q.id, opt.id);
                });

                elOptions.appendChild(btn);
            });
        }

        if (elPrev) elPrev.disabled = idx === 0;
        if (elNext) {
            const isLast = questions.length > 0 && idx >= questions.length - 1;
            elNext.disabled = questions.length === 0;
            elNext.textContent = isLast ? 'Submit' : 'Selanjutnya \u2192';
            elNext.classList.toggle('btn-osia-primary', !isLast);
            elNext.classList.toggle('btn-osia-navy', isLast);
        }

        refreshNavButtons();
    }

    function goToQuestion(idx) {
        if (idx < 0 || idx >= questions.length) return;
        currentIndex = idx;
        renderQuestion(idx);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function queueAnswerChange(questionId, optionId, isDoubtful) {
        const key = String(questionId);
        const entry = {
            question_id: Number(questionId),
            question_option_id: optionId === null ? null : Number(optionId),
            is_doubtful: Boolean(isDoubtful),
        };
        answers[key] = {
            question_option_id: entry.question_option_id,
            is_doubtful: entry.is_doubtful,
        };
        pendingQueue[key] = entry;
        writeQueue(pendingQueue);
        refreshNavButtons();
        scheduleFlush();
    }

    function selectOption(questionId, optionId) {
        const key = String(questionId);
        const current = answers[key] || { question_option_id: null, is_doubtful: false };
        queueAnswerChange(questionId, optionId, current.is_doubtful);
        renderQuestion(currentIndex);
    }

    function scheduleFlush(delay = 350) {
        clearTimeout(saveTimer);
        if (!navigator.onLine) {
            setSyncState('offline', 'Offline — tersimpan lokal');
            return;
        }
        setSyncState('saving', 'Menyimpan...');
        saveTimer = setTimeout(() => {
            flushQueue();
        }, delay);
    }

    async function flushQueue() {
        if (isFlushing) return;
        const keys = Object.keys(pendingQueue);
        if (keys.length === 0) {
            setSyncState('saved', 'Tersimpan');
            return;
        }

        if (!navigator.onLine) {
            setSyncState('offline', `Offline (${keys.length} antre)`);
            return;
        }

        isFlushing = true;
        const snapshot = {};
        keys.forEach((k) => {
            snapshot[k] = { ...pendingQueue[k] };
        });
        const payload = { answers: Object.values(snapshot) };

        try {
            const response = await fetch(data.autosaveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });

            if (response.status === 401) {
                window.location.href = '/login';
                return;
            }

            if (response.status === 422) {
                // Time expired or session closed; redirect to result for auto-finalization.
                window.location.href = data.resultUrl;
                return;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const result = await response.json().catch(() => null);
            if (result) {
                if (typeof result.server_now_ms === 'number') {
                    serverOffsetMs = result.server_now_ms - Date.now();
                }
                if (typeof result.ends_at_ms === 'number') {
                    endsAtMs = result.ends_at_ms;
                }
            }

            // Remove only entries that were not mutated while request was in flight.
            Object.keys(snapshot).forEach((k) => {
                const sent = snapshot[k];
                const current = pendingQueue[k];
                if (
                    current &&
                    current.question_option_id === sent.question_option_id &&
                    Boolean(current.is_doubtful) === Boolean(sent.is_doubtful)
                ) {
                    delete pendingQueue[k];
                }
            });
            writeQueue(pendingQueue);

            if (Object.keys(pendingQueue).length === 0) {
                setSyncState('saved', 'Tersimpan');
                clearTimeout(retryTimer);
            } else {
                scheduleFlush(250);
            }
        } catch {
            setSyncState('offline', `Tertunda (${Object.keys(pendingQueue).length})`);
            clearTimeout(retryTimer);
            retryTimer = setTimeout(() => {
                flushQueue();
            }, 3500);
        } finally {
            isFlushing = false;
        }
    }

    async function submitExam(isAuto = false) {
        if (isSubmitting) return;
        isSubmitting = true;

        if (elConfirmSubmit) {
            elConfirmSubmit.disabled = true;
            elConfirmSubmit.textContent = isAuto ? 'Mengirim otomatis...' : 'Mengirim jawaban...';
        }

        // Attempt to flush any pending answers before final submit.
        clearTimeout(saveTimer);
        if (Object.keys(pendingQueue).length > 0 && navigator.onLine) {
            await flushQueue();
        }

        try {
            const response = await fetch(data.submitUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({}),
            });

            if (response.status === 401) {
                window.location.href = '/login';
                return;
            }

            const result = await response.json().catch(() => ({}));
            if (response.ok && result.redirect) {
                localStorage.removeItem(queueKey);
                window.location.href = result.redirect;
                return;
            }

            // On 422 (e.g. expired by milliseconds), navigate to result page where backend auto-finalizes.
            localStorage.removeItem(queueKey);
            window.location.href = result.redirect || data.resultUrl;
        } catch {
            isSubmitting = false;
            if (elConfirmSubmit) {
                elConfirmSubmit.disabled = false;
                elConfirmSubmit.textContent = 'Ya, Selesai & Kumpulkan';
            }
            if (!isAuto) {
                alert('Koneksi terputus saat mengumpulkan ujian. Silakan coba lagi.');
            } else {
                setTimeout(() => submitExam(true), 2500);
            }
        }
    }

    function formatDuration(ms) {
        const totalSec = Math.max(0, Math.floor(ms / 1000));
        const hours = Math.floor(totalSec / 3600);
        const mins = Math.floor((totalSec % 3600) / 60);
        const secs = totalSec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return `${pad(hours)}:${pad(mins)}:${pad(secs)}`;
    }

    async function sendPing() {
        if (!data.pingUrl || isSubmitting) return null;
        try {
            const response = await fetch(data.pingUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({}),
            });

            if (response.status === 401) {
                window.location.href = '/login';
                return null;
            }
            if (!response.ok) return null;

            const res = await response.json().catch(() => null);
            if (!res) return null;

            if (typeof res.server_time_ms === 'number') {
                serverOffsetMs = res.server_time_ms - Date.now();
            }
            if (typeof res.ends_at_ms === 'number') {
                endsAtMs = res.ends_at_ms;
            }
            if (res.is_finished || (res.status && res.status !== 'in_progress')) {
                localStorage.removeItem(queueKey);
                window.location.href = res.result_url || data.resultUrl;
                return res;
            }

            return res;
        } catch {
            // Silent retry on next ping cycle.
            return null;
        }
    }

    async function tickTimer() {
        const nowServerMs = Date.now() + serverOffsetMs;
        const remainingMs = endsAtMs - nowServerMs;

        if (elTimer) {
            elTimer.textContent = formatDuration(remainingMs);
        }

        if (elTimerBadge) {
            if (remainingMs <= 5 * 60 * 1000) {
                elTimerBadge.classList.add('bg-rose-600', 'text-white', 'border-rose-500');
                elTimerBadge.classList.remove('bg-white/10', 'text-white', 'border-white/20');
            }
        }

        if (remainingMs <= 0 && !autoSubmitTriggered) {
            autoSubmitTriggered = true;
            const pingRes = await sendPing();
            if (pingRes && !pingRes.is_finished && pingRes.status === 'in_progress') {
                const newRemaining = pingRes.ends_at_ms - pingRes.server_time_ms;
                if (newRemaining > 0) {
                    autoSubmitTriggered = false;
                    return;
                }
            }
            submitExam(true);
        }
    }

    function openSubmitModal() {
        if (!elSubmitModal) return;
        const { answered, doubtful, empty, total } = getCounts();
        if (elSubmitSummary) {
            elSubmitSummary.innerHTML = `
                <div class="grid grid-cols-3 gap-2.5 text-center">
                    <div class="rounded-2xl bg-sky-50 border border-sky-200 p-3">
                        <div class="text-xl font-bold text-[#0077E6]">${answered}</div>
                        <div class="text-xs font-medium text-slate-600">Terjawab</div>
                    </div>
                    <div class="rounded-2xl bg-amber-50 border border-amber-200 p-3">
                        <div class="text-xl font-bold text-amber-600">${doubtful}</div>
                        <div class="text-xs font-medium text-slate-600">Ragu-ragu</div>
                    </div>
                    <div class="rounded-2xl bg-slate-50 border border-slate-200 p-3">
                        <div class="text-xl font-bold text-slate-700">${empty}</div>
                        <div class="text-xs font-medium text-slate-600">Kosong</div>
                    </div>
                </div>
                <p class="text-xs text-slate-500 text-center mt-3">Total ${total} soal. Setelah dikumpulkan, Anda tidak dapat mengubah jawaban.</p>
            `;
        }
        elSubmitModal.classList.remove('hidden');
        elSubmitModal.classList.add('flex');
    }

    function closeSubmitModal() {
        if (!elSubmitModal) return;
        elSubmitModal.classList.add('hidden');
        elSubmitModal.classList.remove('flex');
    }

    // Bind events
    if (elDoubtful) {
        elDoubtful.addEventListener('change', () => {
            const q = questions[currentIndex];
            if (!q) return;
            const current = answers[String(q.id)] || { question_option_id: null, is_doubtful: false };
            queueAnswerChange(q.id, current.question_option_id, elDoubtful.checked);
        });
    }

    if (elPrev) elPrev.addEventListener('click', () => goToQuestion(currentIndex - 1));
    if (elNext) {
        elNext.addEventListener('click', () => {
            if (currentIndex >= questions.length - 1) {
                openSubmitModal();
                return;
            }
            goToQuestion(currentIndex + 1);
        });
    }

    if (elOpenDrawer && elMobileDrawer) {
        elOpenDrawer.addEventListener('click', () => elMobileDrawer.classList.remove('hidden'));
    }
    if (elCloseDrawer && elMobileDrawer) {
        elCloseDrawer.addEventListener('click', () => elMobileDrawer.classList.add('hidden'));
    }

    elOpenSubmitButtons.forEach((btn) => btn.addEventListener('click', openSubmitModal));
    if (elCancelSubmit) elCancelSubmit.addEventListener('click', closeSubmitModal);
    if (elConfirmSubmit) elConfirmSubmit.addEventListener('click', () => submitExam(false));

    if (elZoomOut) {
        elZoomOut.addEventListener('click', () => {
            const idx = ZOOM_STEPS.indexOf(currentZoomPct);
            if (idx > 0) {
                currentZoomPct = applyZoomScale(ZOOM_STEPS[idx - 1], true);
            }
        });
    }
    if (elZoomIn) {
        elZoomIn.addEventListener('click', () => {
            const idx = ZOOM_STEPS.indexOf(currentZoomPct);
            if (idx >= 0 && idx < ZOOM_STEPS.length - 1) {
                currentZoomPct = applyZoomScale(ZOOM_STEPS[idx + 1], true);
            }
        });
    }
    if (elZoomReset) {
        elZoomReset.addEventListener('click', () => {
            currentZoomPct = applyZoomScale(100, true);
        });
    }

    if (elQImage) {
        elQImage.addEventListener('click', () => {
            openLightbox(elQImage.src, elQImage.alt);
        });
    }
    if (elOptions) {
        elOptions.addEventListener('click', (e) => {
            const img = e.target instanceof Element ? e.target.closest('img') : null;
            if (img) {
                e.stopPropagation();
                openLightbox(img.src, img.alt);
            }
        });
    }
    if (elLightboxClose) {
        elLightboxClose.addEventListener('click', closeLightbox);
    }
    if (elLightbox) {
        elLightbox.addEventListener('click', (e) => {
            if (e.target === elLightbox) {
                closeLightbox();
            }
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && elLightbox && !elLightbox.classList.contains('hidden')) {
            closeLightbox();
        }
    });

    window.addEventListener('online', () => {
        setSyncState('saving', 'Kembali online, menyinkronkan...');
        flushQueue();
    });

    window.addEventListener('offline', () => {
        setSyncState('offline', 'Offline — jawaban disimpan lokal');
    });

    window.addEventListener('beforeunload', (e) => {
        if (!isSubmitting && Object.keys(pendingQueue).length > 0) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Boot
    buildNavGrid(elNavDesktop);
    buildNavGrid(elNavMobile);
    renderQuestion(0);
    tickTimer();
    setInterval(tickTimer, 1000);
    if (data.pingUrl) {
        const pingMs = Number(data.pingIntervalMs) > 0 ? Number(data.pingIntervalMs) : 25000;
        setInterval(sendPing, pingMs);
    }

    if (Object.keys(pendingQueue).length > 0) {
        scheduleFlush(500);
    } else {
        setSyncState('saved', 'Tersimpan');
    }
}

function initPreExamCountdowns() {
    const nodes = document.querySelectorAll('[data-countdown-target]');
    if (nodes.length === 0) return;

    const serverNowAttr = document.getElementById('osia-server-now')?.dataset.serverNowMs;
    const serverOffsetMs = serverNowAttr ? Number(serverNowAttr) - Date.now() : 0;

    function update() {
        const nowMs = Date.now() + serverOffsetMs;
        nodes.forEach((el) => {
            const targetMs = Number(el.dataset.countdownTarget);
            const diff = targetMs - nowMs;
            if (diff <= 0) {
                el.textContent = 'Jadwal telah dibuka — muat ulang halaman';
                const btn = document.getElementById(el.dataset.enableBtn || '');
                if (btn) {
                    btn.disabled = false;
                }
                return;
            }
            const totalSec = Math.floor(diff / 1000);
            const d = Math.floor(totalSec / 86400);
            const h = Math.floor((totalSec % 86400) / 3600);
            const m = Math.floor((totalSec % 3600) / 60);
            const s = totalSec % 60;
            const pad = (n) => String(n).padStart(2, '0');
            el.textContent = d > 0
                ? `${d}h ${pad(h)}:${pad(m)}:${pad(s)}`
                : `${pad(h)}:${pad(m)}:${pad(s)}`;
        });
    }

    update();
    setInterval(update, 1000);
}

document.addEventListener('DOMContentLoaded', () => {
    initOsiaCbt();
    initPreExamCountdowns();
});
