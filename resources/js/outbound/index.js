import './style.css';
import { currentScan, duplicateSource } from './scan-status.js';
import { cameraRequest, cameraSession, profileName } from './camera.js';
import { receiptBatch, stampTickets } from './receipts.js';
import { sendWhenFree } from './retry.js';
import paham from './paham.mp3?inline';
import { soundStore, soundChoice, validateSound } from './sounds.js';
import { cacheSound, loadSound, stopCue, playCue, prepareCue } from './cues.js';
import hihu from './hihu.mp3?inline';
import { watchTorch } from './torch.js';
import {
    dailyCounts,
    suggestStore,
    milestones,
    collectFrame,
} from './warehouse.js';
import template from './outbound.html?raw';
const root = document.querySelector('#app').dataset;
import { prepareOffline, refreshSession } from './offline.js';
import { restoreDevice, rememberDevice, savedDevice } from './device.js';
const trusted = restoreDevice(root);
let installer;
let verifySession = !!root.offline;
const pages = [
    'scanner',
    'dashboard',
    'history',
    'settings',
    'monitoring',
    'closing',
    'reports',
];
const titles = [
    'Scanner',
    'Dashboard',
    'Riwayat',
    'Pengaturan',
    'Monitoring',
    'Closing',
    'Laporan',
];
const logKey = 'outbound-log-' + root.user;
import { deviceQueue } from './queue.js';
const queue = deviceQueue(localStorage, logKey);
const sounds = soundStore(root.user);
const configKey = 'outbound-config-' + root.user;
import { createApp, h, toRaw } from 'vue/dist/vue.esm-bundler.js';
import { sweep, scan } from './scanner.js';
import {
    Maximize,
    Minimize,
    Store,
    ChartColumn,
    Sun,
    Printer,
    Truck,
    ArrowUpRight,
    PackageOpen,
    Sheet,
    Clock3,
    ScanLine,
    Settings,
    LayoutDashboard,
    History,
    RefreshCw,
    Keyboard,
    Zap,
    ZapOff,
    ScanBarcode,
} from 'lucide';
const icons = {
    Maximize,
    Minimize,
    Store,
    ChartColumn,
    Sun,
    Printer,
    Truck,
    ArrowUpRight,
    PackageOpen,
    Sheet,
    Clock3,
    ScanLine,
    Settings,
    LayoutDashboard,
    History,
    RefreshCw,
    Keyboard,
    Zap,
    ZapOff,
    ScanBarcode,
};
const today = () =>
    new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' });
const clock = () =>
    new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta' });
let screenLock;
let syncTimer,
    nextSend = 0;
let controls,
    ctx,
    session = 0;
const blank = () => Array.from({ length: 4 }, () => ({ scan: [], online: [] }));
const app = createApp({
    template,
    data: () => ({
        date: today(),
        root,
        titles,
        pages,
        sheets: root.sheets === '1',
        page: pages.indexOf(root.page),
        shop: 0,
        names: ['SS', 'Shopee Niia', 'MR Shopee', 'TikTok Grosir'],
        cfg: JSON.parse(localStorage.getItem(configKey) || 'null') || {
            folders: ['SHOPEE.SS', 'SHOPEE.NIIA', 'MR SHOPEE', 'TIKTOK GROSIR'],
            sound: true,
            vibrate: true,
        },
        rows: queue.read(),
        cache: {},
        trusted,
        installed: !!(
            window.matchMedia?.('(display-mode: standalone)').matches ||
            navigator.standalone
        ),
        guide: false,
        disconnected: !!root.offline || navigator.onLine === false,
        offlineState: root.offline ? 'ready' : 'loading',
        updated: '',
        error: '',
        msg: '',
        latestScan: null,
        latestGroup: [],
        syncAlerts: [],
        busy: false,
        syncWait: '',
        starting: false,
        cameraInfo: '',
        spx: true,
        multi: false,
        reviewing: false,
        frame: null,
        ignored: [],
        lastSeen: '',
        batch: [],
        selectedCodes: [],
        customSounds: [],
        soundNotice: '',
        soundBusy: false,
        soundFields: [
            { key: 'successSound', label: 'Resi masuk', test: 'Tes masuk' },
            {
                key: 'duplicateSound',
                label: 'Resi duplikat',
                test: 'Tes duplikat',
            },
        ],
        voiceStatus: '',
        canSpeak: !!(window.speechSynthesis && window.SpeechSynthesisUtterance),
        active: false,
        light: false,
        autoLight: false,
        changingLight: false,
        expanded: false,
        awake: false,
        choosing: null,
        chart: [],
        chartError: '',
        chartLoading: false,
        manual: false,
        input: '',
        query: '',
    }),
    computed: {
        performanceMode() {
            return profileName(this.cfg.cameraMode, navigator.userAgent);
        },
        totals() {
            return this.summary.reduce(
                (acc, d) => ({
                    scan: acc.scan + d.scan,
                    online: acc.online + d.online,
                    match: acc.match + d.match,
                }),
                { scan: 0, online: 0, match: 0 },
            );
        },
        monthTotal() {
            return this.chart.reduce((sum, d) => sum + d.count, 0);
        },
        peak() {
            return Math.max(1, ...this.chart.map((d) => d.count));
        },
        candidates() {
            return this.batch.map((code) => {
                const known =
                    this.rows.some(
                        (r) => r.date === this.day && r.code === code,
                    ) ||
                    this.cache[this.day]?.some((store) =>
                        store.scan.includes(code),
                    );
                const other = suggestStore(
                    this.cache[this.day],
                    code,
                    this.shop,
                );
                return {
                    code,
                    reason: known
                        ? 'Duplikat'
                        : other !== null
                          ? 'Cek ' + this.names[other]
                          : '',
                };
            });
        },
        approved() {
            return this.candidates
                .filter((r) => !r.reason && this.selectedCodes.includes(r.code))
                .map((r) => r.code);
        },
        summary() {
            return (this.cache[this.day] || blank()).map((d, i) => {
                const scan = new Set(d.scan),
                    online = new Set(d.online);
                const match = [...online].filter((c) => scan.has(c)).length;
                return {
                    name: this.names[i],
                    scan: scan.size,
                    online: online.size,
                    match,
                };
            });
        },
        day() {
            return this.date.split('-').reverse().join('');
        },
        history() {
            return this.rows.filter(
                (r) => r.date === this.day && r.shop === this.shop,
            );
        },
        visibleHistory() {
            return this.history.filter((r) =>
                r.code.includes(this.query.trim().toUpperCase()),
            );
        },
        clearable() {
            return this.visibleHistory.filter((r) =>
                [
                    'Tersimpan',
                    'Sudah ada',
                    'Cek toko lain',
                    'Ada setelah cek ulang',
                ].includes(r.state),
            );
        },
        pending() {
            return this.rows.filter((r) =>
                ['Antre', 'Antre server'].includes(r.state),
            );
        },
        localPending() {
            return this.pending.filter((r) => r.state === 'Antre').length;
        },
        serverPending() {
            return this.pending.length - this.localPending;
        },
        retrying() {
            return this.pending.some((r) => r.retrying);
        },
        current() {
            return (this.cache[this.day] || blank())[this.shop];
        },
        scans() {
            return new Set(this.current.scan);
        },
        online() {
            return new Set(this.current.online);
        },
        matched() {
            return [...this.online].filter((c) => this.scans.has(c)).length;
        },
        lists() {
            return this.online.size
                ? [
                      [
                          'Belum discan',
                          [...this.online].filter((c) => !this.scans.has(c)),
                      ],
                      [
                          'Di luar daftar online',
                          [...this.scans].filter((c) => !this.online.has(c)),
                      ],
                  ]
                : [];
        },
    },
    watch: {
        cfg: {
            deep: true,
            handler(v) {
                localStorage.setItem(configKey, JSON.stringify(v));
            },
        },
        date() {
            this.stop();
            if (this.page === 6) this.loadChart();
            this.updated = '';
            this.msg = '';
            this.sync();
        },
    },
    mounted() {
        sounds
            .list()
            .then((list) => {
                this.customSounds = list;
            })
            .catch(() => {
                this.soundNotice =
                    'Penyimpanan audio tidak tersedia. Suara bawaan tetap bisa dipakai.';
            });
        window.addEventListener('popstate', () =>
            this.go(pages.indexOf(location.pathname.split('/').pop()), false),
        );
        if (this.page === 6) this.loadChart();
        document.addEventListener('fullscreenchange', () => {
            if (!document.fullscreenElement && this.expanded) this.collapse();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.expanded) this.collapse();
        });
        window.addEventListener('storage', (event) => {
            if (event.key === logKey && !this.busy && queue.changed())
                this.rows = queue.read();
        });
        window.addEventListener('pagehide', () => this.stop());
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            installer = event;
        });
        window.addEventListener('appinstalled', () => {
            installer = null;
            this.installed = true;
            this.guide = false;
        });
        if (!root.offline) this.setupOffline();
        window.addEventListener('offline', () => {
            this.disconnected = true;
            verifySession = true;
        });
        window.addEventListener('online', () => {
            if (this.offlineState === 'unavailable') this.setupOffline();
            verifySession = true;
            this.sync();
        });
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) this.stop();
            else this.sync();
        });
        setInterval(() => {
            if (
                !document.hidden &&
                (this.disconnected ||
                    this.pending.length ||
                    [1, 4, 5].includes(this.page))
            )
                this.sync();
        }, 15000);
        this.sync();
    },
    methods: {
        async setupOffline() {
            this.offlineState = 'loading';
            try {
                this.offlineState = (await prepareOffline(import.meta.url))
                    ? 'ready'
                    : 'unavailable';
            } catch {
                this.offlineState = 'unavailable';
            }
        },
        trustDevice(enable) {
            if (
                savedDevice()?.user !== root.user ||
                (enable && this.disconnected)
            ) {
                this.error =
                    'Buka ulang scanner saat online dengan akun yang sama.';
                return;
            }
            try {
                rememberDevice(root, enable);
                this.trusted = enable;
                if (enable) navigator.storage?.persist?.().catch(() => {});
            } catch {
                this.error =
                    'Gagal menyimpan pilihan. Periksa penyimpanan browser.';
            }
        },
        async install() {
            if (!installer) {
                this.guide = true;
                return;
            }
            const prompt = installer;
            installer = null;
            try {
                await prompt.prompt();
                const choice = await prompt.userChoice;
                this.guide = choice.outcome !== 'accepted';
            } catch {
                this.guide = true;
            }
        },
        speak(shop, count, test = false) {
            if (this.cfg.voice === false || !this.cfg.sound || !this.canSpeak)
                return;
            try {
                const speech = new SpeechSynthesisUtterance(
                    this.names[shop] + '. ' + count + ' paket tersimpan.',
                );
                speech.lang = 'id-ID';
                speech.volume = (this.cfg.volume ?? 100) / 100;
                speech.onerror = () => {
                    this.voiceStatus =
                        'Suara belum tersedia. Cek mesin suara bahasa Indonesia di HP.';
                };
                this.voiceStatus = test
                    ? 'Memutar contoh suara…'
                    : this.names[shop] + ' · ' + count + ' paket tersimpan';
                if (test)
                    speech.onend = () => {
                        this.voiceStatus = 'Tes suara selesai.';
                    };
                window.speechSynthesis.speak(speech);
            } catch {
                this.voiceStatus = 'Notifikasi suara tidak tersedia.';
            }
        },
        changeMode(multi) {
            if (this.multi === multi) return;
            this.stop();
            this.multi = multi;
            this.manual = false;
            this.msg = '';
        },
        previewFrame(frame) {
            this.ignored = this.ignored.filter((code) =>
                frame.codes.includes(code),
            );
            const fresh = collectFrame(this.batch, frame.codes, this.ignored);
            this.frame = frame;
            if (!fresh.length) return;
            this.latestGroup = [];
            this.batch.push(...fresh);
            const available = this.candidates.filter(
                (r) => fresh.includes(r.code) && !r.reason,
            );
            this.selectedCodes.push(...available.map((r) => r.code));
            this.lastSeen = available.at(-1)?.code ?? fresh.at(-1);
            if (
                !available.length &&
                this.candidates.some(
                    (r) => fresh.includes(r.code) && r.reason === 'Duplikat',
                )
            )
                this.feedback(false, true);
            else if (this.cfg.vibrate) navigator.vibrate?.(25);
            if (this.batch.length >= 30) this.reviewBatch();
        },
        reviewBatch() {
            if (!this.batch.length) return;
            this.unlock();
            this.reviewing = true;
            this.frame = null;
            this.$nextTick(() =>
                this.$refs.review?.scrollIntoView?.({ block: 'nearest' }),
            );
        },
        clearBatch() {
            this.batch = [];
            this.selectedCodes = [];
            this.frame = null;
            this.reviewing = false;
            this.lastSeen = '';
        },
        finishSweep() {
            if (
                this.batch.length &&
                !confirm(
                    'Hentikan kamera dan buang daftar yang belum disimpan?',
                )
            )
                return;
            this.stop();
        },
        saveBatch() {
            const codes = this.approved;
            if (!codes.length || !this.validTarget()) return;
            const items = codes.map((code) => ({
                date: this.day,
                time: clock(),
                shop: this.shop,
                folder: this.cfg.folders[this.shop],
                code,
                state: 'Antre',
            }));
            this.rows.unshift(...items);
            try {
                this.save();
            } catch {
                if (queue.changed()) {
                    this.rows = queue.read();
                    this.msg =
                        'Antrean berubah. Tinjau kembali sebelum menyimpan.';
                    return;
                }
                this.rows.splice(0, items.length);
                this.msg = 'Penyimpanan HP penuh. Resi belum disimpan.';
                return;
            }
            this.latestScan = null;
            this.latestGroup = this.rows.slice(0, items.length);
            this.ignored = [...this.batch];
            this.clearBatch();
            this.msg = items.length + ' resi · Masuk antrean HP';
            this.feedback(true);
            this.sync();
        },
        async loadChart() {
            const month = this.date.slice(0, 7);
            this.chart = [];
            this.chartError = '';
            if (!month) {
                this.chartLoading = false;
                return;
            }
            this.chartLoading = true;
            try {
                const res = await fetch(root.base + '/reports/' + month, {
                    headers: { Accept: 'text/csv' },
                });
                if (
                    !res.ok ||
                    !res.headers.get('content-type')?.includes('text/csv')
                )
                    throw Error();
                const text = await res.text();
                if (month !== this.date.slice(0, 7)) return;
                this.chart = dailyCounts(text, month);
            } catch {
                if (month === this.date.slice(0, 7))
                    this.chartError = 'Grafik tidak dapat dimuat. Coba lagi.';
            } finally {
                if (month === this.date.slice(0, 7)) this.chartLoading = false;
            }
        },
        printClosing() {
            window.print();
        },
        async stayAwake(id) {
            if (
                this.cfg.keepAwake === false ||
                !navigator.wakeLock ||
                document.hidden
            )
                return;
            try {
                const lock = await navigator.wakeLock.request('screen');
                if (id !== session || !this.active) {
                    await lock.release();
                    return;
                }
                screenLock = lock;
                this.awake = !lock.released;
                lock.addEventListener('release', () => {
                    if (screenLock === lock) {
                        this.awake = false;
                        screenLock = null;
                    }
                });
            } catch {
                if (id === session) this.awake = false;
            }
        },
        expand() {
            this.expanded = true;
            document.body.classList.add('scanning');
            const pane = this.$refs.pane;
            try {
                pane.requestFullscreen?.().catch(() => {});
            } catch {}
            this.$nextTick(() =>
                this.$refs.toggle?.focus({ preventScroll: true }),
            );
        },
        collapse() {
            this.expanded = false;
            document.body.classList.remove('scanning');
            if (document.fullscreenElement === this.$refs.pane)
                document.exitFullscreen?.().catch(() => {});
        },
        resolveStore(shop) {
            const code = this.choosing.code;
            this.choosing = null;
            if (shop !== null) {
                this.shop = shop;
                this.add(code, true);
            } else this.msg = 'Scan dibatalkan';
        },
        go(i, push = true) {
            if (i < 0) return;
            this.stop();
            this.query = '';
            this.page = i;
            if (i === 6) this.loadChart();
            this.msg = '';
            window.scrollTo(0, 0);
            if (
                !this.disconnected &&
                push &&
                location.pathname.split('/').pop() !== pages[i]
            )
                window.history.pushState({}, '', root.base + '/' + pages[i]);
            this.sync();
        },
        async api(body, path = 'sync') {
            const response = await sendWhenFree(
                async () => {
                    if (navigator.onLine === false)
                        throw Error('Offline. Antrean tetap di HP.');
                    if (verifySession) {
                        await refreshSession(root);
                        verifySession = false;
                    }
                    if (
                        ['add', 'undo'].includes(body.action) &&
                        queue.changed()
                    )
                        throw Error(
                            'Antrean berubah di tab lain. Memuat ulang antrean.',
                        );
                    return fetch(root.base + '/' + path, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector(
                                'meta[name=csrf-token]',
                            ).content,
                        },
                        body: JSON.stringify(body),
                        signal: AbortSignal.timeout(45000),
                    });
                },
                (message) => {
                    this.syncWait = message;
                },
            );
            if ([401, 419].includes(response.status)) {
                verifySession = true;
                throw Error(
                    'Sesi habis. Masuk kembali dengan akun yang sama untuk mengirim antrean.',
                );
            }
            if (
                !response.ok &&
                response.status !== 422 &&
                response.status !== 409
            )
                throw Error(
                    'Permintaan gagal (' +
                        response.status +
                        '). Periksa akses dan jaringan.',
                );
            const j = await response.json();
            if (!j.ok)
                throw Error(j.error || j.message || 'Sinkronisasi gagal');
            return j;
        },
        async loadExcel(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file || this.busy) return;
            const shop = this.shop,
                date = this.day;
            this.busy = true;
            this.error = '';
            try {
                let codes = [];
                if (file.size > 10 * 1024 * 1024)
                    throw Error('Ukuran maksimum 10 MB.');
                const { default: read } = await import('read-excel-file');
                const rows = await read(file);
                const header = rows[0] || [];
                const col = header.findIndex((c) =>
                    [
                        'noresi',
                        'nomorresi',
                        'trackingnumber',
                        'trackingno',
                    ].includes(
                        String(c)
                            .toLowerCase()
                            .replace(/[^a-z]/g, ''),
                    ),
                );
                if (col < 0)
                    throw Error(
                        'Kolom No. Resi tidak ditemukan di baris pertama.',
                    );
                const values = rows
                    .slice(1)
                    .map((r) => r[col])
                    .filter(
                        (v) =>
                            v != null &&
                            String(v).trim() &&
                            String(v).trim() !== '-',
                    );
                if (values.some((v) => typeof v === 'number'))
                    throw Error(
                        'Ubah kolom resi ke teks agar nol di depan tetap utuh.',
                    );
                codes = [
                    ...new Set(
                        values.map((v) => String(v).trim().toUpperCase()),
                    ),
                ];
                if (
                    !codes.length ||
                    codes.some((c) => !/^[A-Z0-9][A-Z0-9._-]{4,59}$/.test(c))
                )
                    throw Error('Periksa nomor resi pada file.');
                await this.applyOnline(shop, date, codes);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
        async applyOnline(shop, date, codes) {
            const action = codes.length
                ? 'Gunakan ' +
                  codes.length +
                  ' resi unik dari Excel menggantikan daftar online di dashboard'
                : 'Hapus daftar impor dashboard dan kembali ke sumber awal';
            if (
                !confirm(
                    action +
                        ' untuk ' +
                        this.names[shop] +
                        ' · ' +
                        date +
                        '? Google Sheets tidak berubah.',
                )
            )
                return;
            this.busy = true;
            try {
                const j = await this.api({ date, shop, codes }, 'import');
                this.cache[date] = j.data;
                this.updated = clock();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
        save() {
            queue.write(toRaw(this.rows));
        },
        scheduleSync(delay) {
            clearTimeout(syncTimer);
            syncTimer = setTimeout(() => this.sync(), delay);
        },
        async sync(create = false) {
            if (this.busy || !this.day || navigator.onLine === false) return;
            clearTimeout(syncTimer);
            if (queue.changed()) this.rows = queue.read();
            if (
                create === false &&
                this.pending.length &&
                Date.now() < nextSend
            )
                return this.scheduleSync(nextSend - Date.now());
            this.busy = true;
            this.error = '';
            const selected = this.day;
            try {
                const dates = [
                    ...new Set([
                        ...this.pending
                            .filter((r) => r.state === 'Antre')
                            .map((r) => r.date),
                        ...this.pending.map((r) => r.date),
                        selected,
                    ]),
                ];
                for (const date of dates) {
                    try {
                        if (create === true && date === this.day)
                            await this.api({ action: 'create', date });
                        const items = receiptBatch(this.pending, date);
                        let tickets;
                        if (items.length) {
                            tickets = stampTickets(items);
                            this.save();
                            nextSend = Date.now() + 850;
                        }
                        const j = await this.api({
                            action: items.length ? 'add' : 'read',
                            tickets,
                            monitor:
                                !items.length &&
                                create === false &&
                                [0, 1, 4].includes(this.page),
                            date,
                            items: items.map(({ code, shop, folder }) => ({
                                code,
                                shop,
                                folder,
                            })),
                        });
                        if (
                            items.length &&
                            (!Array.isArray(j.result) ||
                                j.result.length !== items.length ||
                                !j.result.every((status) =>
                                    [
                                        'ok',
                                        'exists',
                                        'other',
                                        'queued',
                                    ].includes(status),
                                ))
                        ) {
                            throw Error(
                                'Konfirmasi server belum lengkap. Antrean tetap di HP.',
                            );
                        }
                        this.disconnected = false;
                        items.forEach((r, i) => {
                            r.state =
                                {
                                    queued: 'Antre server',
                                    ok: 'Tersimpan',
                                    exists: 'Sudah ada',
                                    other: 'Cek toko lain',
                                }[j.result[i]] || 'Antre';
                            r.retrying =
                                j.result[i] === 'queued' && !!j.retrying;
                            const latest = currentScan(
                                r,
                                this.latestScan,
                                this.day,
                                this.shop,
                            );
                            const status = j.result[i];
                            if (status === 'exists' && j.rechecked?.[i]) {
                                r.state = 'Ada setelah cek ulang';
                                if (latest) this.msg = r.code + ' · ' + r.state;
                                else this.noteSync(r, r.state);
                            } else if (
                                status === 'exists' ||
                                status === 'other'
                            ) {
                                const index =
                                    j.data?.findIndex((store) =>
                                        store.scan.includes(r.code),
                                    ) ?? -1;
                                const source =
                                    index >= 0 ? this.names[index] : 'server';
                                if (latest) {
                                    this.msg =
                                        'Duplikat · ' + r.code + ' · ' + source;
                                    this.feedback(false, true);
                                } else {
                                    this.noteSync(r, 'Duplikat · ' + source);
                                }
                            } else if (latest) {
                                this.msg = r.code + ' · ' + r.state;
                            }
                        });
                        if (date === this.day && items.length && j.data) {
                            const group = this.latestGroup;
                            if (
                                group.length &&
                                group[0].date === date &&
                                group[0].shop === this.shop &&
                                group.some((row) => items.includes(row)) &&
                                group.every(
                                    (row) => !row.state.startsWith('Antre'),
                                )
                            ) {
                                const saved = group.filter(
                                    (row) => row.state === 'Tersimpan',
                                ).length;
                                this.msg =
                                    saved === group.length
                                        ? saved + ' resi · Tersimpan'
                                        : saved +
                                          ' tersimpan · ' +
                                          (group.length - saved) +
                                          ' perlu dicek';
                                this.latestGroup = [];
                            }
                            for (const { shop, count } of milestones(
                                j.data,
                                items,
                                j.result,
                                this.cfg.voiceStep ?? 50,
                            )) {
                                this.speak(shop, count);
                            }
                        }
                        if (j.data) this.cache[date] = j.data;
                        if (items.length) this.save();
                        if (date === this.day && j.data) this.updated = clock();
                    } catch (e) {
                        if (
                            navigator.onLine === false ||
                            e instanceof TypeError ||
                            e.name === 'TimeoutError'
                        ) {
                            this.disconnected = true;
                            verifySession = true;
                            this.error =
                                'Server belum terhubung. Antrean tetap di HP.';
                            break;
                        }
                        this.error = e.message;
                        // One bad date must not prevent other dates reaching the queue.
                        continue;
                    }
                }
            } finally {
                this.busy = false;
            }
            if (queue.changed()) this.rows = queue.read();
            if (selected !== this.day) return this.sync();
            if (!this.error && this.pending.length)
                this.scheduleSync(
                    this.localPending
                        ? Math.max(50, nextSend - Date.now())
                        : this.retrying
                          ? 8000
                          : 2400,
                );
        },
        noteSync(row, text) {
            const day = row.date.replace(/(\d{2})(\d{2})(\d{4})/, '$1/$2/$3');
            this.syncAlerts.unshift(
                day + ' · ' + row.time + ' · ' + row.code + ' · ' + text,
            );
            this.syncAlerts.length = Math.min(5, this.syncAlerts.length);
        },
        clearHistory() {
            const remove = new Set(this.clearable);
            if (this.busy || !remove.size) return;
            const scope = this.query.trim()
                ? ' yang cocok dengan pencarian'
                : '';
            const note =
                'Data server dan antrean tetap ada. Scan yang dihapus tidak bisa diurungkan dari HP.';
            if (
                !confirm(
                    'Hapus ' +
                        remove.size +
                        ' riwayat' +
                        scope +
                        ' dari HP ini?\n' +
                        this.names[this.shop] +
                        ' · ' +
                        this.date.split('-').reverse().join('/') +
                        '\n' +
                        note,
                )
            )
                return;
            const next = this.rows.filter((r) => !remove.has(r));
            try {
                queue.write(next);
            } catch {
                this.msg = 'Riwayat gagal dihapus. Cek penyimpanan browser.';
                return;
            }
            this.rows = next;
            this.msg = remove.size + ' riwayat dihapus dari HP ini.';
        },
        async undo(r) {
            if (!confirm('Urungkan ' + r.code + '?')) return;
            this.busy = true;
            try {
                if (r.state === 'Tersimpan') {
                    const j = await this.api({
                        action: 'undo',
                        items: [
                            { shop: r.shop, folder: r.folder, code: r.code },
                        ],
                        date: r.date,
                    });
                    this.cache[r.date] = j.data;
                }
                this.rows.splice(this.rows.indexOf(r), 1);
                this.save();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
        soundChoice,
        chooseSound(key, choice) {
            stopCue();
            this.cfg[key] = choice;
            this.soundNotice = '';
            this.unlock();
            if (ctx && choice.startsWith('file-'))
                loadSound(ctx, choice, () => sounds.load(choice));
        },
        async addSound(event, key) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file || this.soundBusy) return;
            this.soundBusy = true;
            this.unlock();
            try {
                const buffer = await validateSound(ctx, file);
                const id = 'file-' + crypto.randomUUID();
                await sounds.save(id, file);
                this.customSounds.push({ id, name: file.name });
                cacheSound(id, buffer);
                this.chooseSound(key, id);
                this.soundNotice =
                    file.name + ' dipilih. Tekan tombol tes untuk mendengar.';
            } catch (e) {
                this.soundNotice =
                    e.name === 'Error'
                        ? e.message
                        : 'Gagal menyimpan audio. Periksa ruang penyimpanan HP.';
            } finally {
                this.soundBusy = false;
            }
        },
        async removeSound(id) {
            if (
                !id.startsWith('file-') ||
                !confirm(
                    'Hapus suara ini dari HP? Pilihan yang menggunakannya akan kembali ke suara bawaan.',
                )
            )
                return;
            this.soundBusy = true;
            try {
                await sounds.remove(id);
                stopCue();
                cacheSound(id, null);
                this.customSounds = this.customSounds.filter(
                    (item) => item.id !== id,
                );
                for (const { key } of this.soundFields)
                    if (this.cfg[key] === id) delete this.cfg[key];
                this.soundNotice = 'Suara dihapus dari HP.';
            } catch {
                this.soundNotice = 'Suara gagal dihapus.';
            } finally {
                this.soundBusy = false;
            }
        },
        unlock() {
            try {
                const Audio = window.AudioContext || window.webkitAudioContext;
                if (!Audio) return;
                if (ctx?.state === 'running') return;
                ctx ??= new Audio({ latencyHint: 'interactive' });
                prepareCue(ctx, true, hihu);
                prepareCue(ctx, false, paham);
                for (const { key } of this.soundFields) {
                    const id = soundChoice(this.cfg, key);
                    if (id.startsWith('file-'))
                        loadSound(ctx, id, () => sounds.load(id));
                }
                ctx.resume().catch(() => {});
                const source = ctx.createBufferSource();
                source.buffer = ctx.createBuffer(1, 1, ctx.sampleRate);
                source.connect(ctx.destination);
                source.start();
            } catch {}
        },
        feedback(ok, duplicate = false) {
            if (this.cfg.vibrate) navigator.vibrate?.(ok ? 20 : [95, 75, 95]);
            if (!this.cfg.sound) return;
            this.unlock();
            if (!ctx) return;
            const volume =
                Math.max(0, Math.min(100, this.cfg.volume ?? 100)) / 100;
            if (!volume) return;
            const choice =
                ok || duplicate
                    ? soundChoice(
                          this.cfg,
                          ok ? 'successSound' : 'duplicateSound',
                      )
                    : 'beep';
            if (choice !== 'beep') {
                const key =
                    choice === 'hihu'
                        ? true
                        : choice === 'paham'
                          ? false
                          : choice;
                if (playCue(ctx, ok, volume, key)) return;
            }
            stopCue();
            for (let i = 0; i < (ok ? 1 : 2); i++) {
                const t = ctx.currentTime + i * 0.205,
                    o = ctx.createOscillator(),
                    g = ctx.createGain();
                o.type = 'triangle';
                o.frequency.value = ok ? 1480 : 560;
                g.gain.setValueAtTime(0, t);
                g.gain.linearRampToValueAtTime(0.96 * volume, t + 0.004);
                g.gain.setValueAtTime(0.9 * volume, t + (ok ? 0.044 : 0.115));
                g.gain.linearRampToValueAtTime(0, t + (ok ? 0.064 : 0.15));
                o.connect(g);
                g.connect(ctx.destination);
                o.start(t);
                o.stop(t + (ok ? 0.07 : 0.16));
            }
        },
        validTarget() {
            const folder = this.cfg.folders[this.shop];
            if (
                !/^\d{8}$/.test(this.day) ||
                (this.sheets && !this.day.endsWith('2026')) ||
                !/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,39}$/.test(folder)
            ) {
                this.msg = this.sheets
                    ? 'Cek tanggal tahun 2026 dan nama folder'
                    : 'Cek tanggal dan nama folder';
                return false;
            }
            return true;
        },
        add(raw, confirmed = false) {
            if (this.choosing) return;
            this.latestScan = null;
            this.latestGroup = [];
            const code = raw.trim().toUpperCase(),
                folder = this.cfg.folders[this.shop];
            if (!this.validTarget()) return;
            if (!/^[A-Z0-9][A-Z0-9._-]{4,59}$/.test(code)) {
                this.msg = 'Format bukan nomor resi. Coba barcode lain.';
                this.feedback(false);
                return;
            }
            const source = duplicateSource(
                toRaw(this.rows),
                this.cache[this.day],
                this.day,
                code,
                this.names,
            );
            if (source) {
                this.msg = 'Duplikat · ' + code + ' · ' + source;
                this.feedback(false, true);
                return;
            }
            // Never silently change the destination when an export is partial.
            if (!confirmed && this.cfg.checkStore !== false) {
                const suggestion = suggestStore(
                    this.cache[this.day],
                    code,
                    this.shop,
                );
                if (suggestion !== null) {
                    this.choosing = { code, shop: suggestion };
                    this.manual = false;
                    this.msg = '';
                    this.feedback(false);
                    return;
                }
            }
            const previous = toRaw(this.rows);
            this.rows = [
                {
                    date: this.day,
                    time: clock(),
                    shop: this.shop,
                    folder,
                    code,
                    state: 'Antre',
                },
                ...previous,
            ];
            try {
                this.save();
            } catch {
                if (queue.changed()) {
                    this.rows = queue.read();
                    this.msg = 'Antrean berubah. Scan ulang resi ini.';
                    this.feedback(false);
                    return;
                }
                this.rows = previous;
                this.stop();
                this.error = 'Penyimpanan HP penuh. Scan gagal.';
                return;
            }
            this.latestScan = this.rows[0];
            this.msg = code + ' · Masuk antrean HP';
            this.feedback(true);
            this.sync();
        },
        async start() {
            const id = ++session;
            this.starting = true;
            this.msg = '';
            this.unlock();
            let stream;
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: cameraRequest(this.performanceMode, this.multi),
                });
                const track = stream.getVideoTracks()[0],
                    cap = track.getCapabilities?.() || {};
                if (cap.focusMode?.includes('continuous'))
                    await track
                        .applyConstraints({
                            advanced: [{ focusMode: 'continuous' }],
                        })
                        .catch(() => {});
                if (id !== session) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }
                const video = this.$refs.video;
                video.srcObject = stream;
                await video.play();
                if (id !== session) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }
                this.active = true;
                if (this.multi)
                    this.$nextTick(() =>
                        this.$refs.review?.scrollIntoView?.({
                            block: 'nearest',
                        }),
                    );
                this.stayAwake(id);
                track.addEventListener?.('ended', () => {
                    if (id === session) this.stop();
                });
                const camera = cameraSession(
                    track,
                    video,
                    cap,
                    this.performanceMode,
                    this.multi,
                    (info) => {
                        if (id === session) this.cameraInfo = info;
                    },
                );
                const cancel = this.multi
                    ? sweep(
                          video,
                          this.spx,
                          () => this.reviewing,
                          (frame) => this.previewFrame(frame),
                          () => {
                              this.msg =
                                  'Kamera sulit membaca resi. Coba mulai ulang atau pilih Scan biasa.';
                          },
                          camera,
                      )
                    : scan(
                          video,
                          this.spx,
                          (code) => this.add(code),
                          camera,
                          (code) =>
                              this.cache[this.day]?.some((store) =>
                                  store.scan.includes(code),
                              ) &&
                              !this.rows.some(
                                  (row) =>
                                      row.date === this.day &&
                                      row.code === code,
                              ),
                      );
                this.autoLight = !!cap.torch && this.cfg.autoFlash !== false;
                const stopMeter = this.autoLight
                    ? watchTorch(
                          video,
                          () => this.light,
                          (value) => this.torch(value),
                          () =>
                              !this.autoLight ||
                              this.reviewing ||
                              id !== session,
                      )
                    : null;
                controls = {
                    stopMeter,
                    stop() {
                        stopMeter?.();
                        camera.close();
                        cancel();
                        stream.getTracks().forEach((t) => t.stop());
                        video.srcObject = null;
                    },
                    switchTorch: cap.torch
                        ? (value) =>
                              track.applyConstraints({
                                  advanced: [{ torch: value }],
                              })
                        : null,
                };
            } catch {
                stream?.getTracks().forEach((t) => t.stop());
                this.active = false;
                this.msg =
                    'Kamera belum bisa dibuka. Izinkan akses kamera atau gunakan Manual.';
            } finally {
                this.starting = false;
            }
        },
        stop() {
            session++;
            this.latestScan = null;
            this.latestGroup = [];
            this.cameraInfo = '';
            this.ignored = [];
            this.clearBatch();
            this.voiceStatus = '';
            this.choosing = null;
            if (this.expanded) this.collapse();
            this.awake = false;
            screenLock?.release().catch(() => {});
            screenLock = null;
            controls?.stop();
            controls = null;
            this.active =
                this.light =
                this.autoLight =
                this.changingLight =
                    false;
        },
        async torch(value) {
            if (this.changingLight) return;
            const id = session;
            const automatic = typeof value === 'boolean';
            const next = automatic ? value : !this.light;
            if (!automatic) {
                this.autoLight = false;
                controls?.stopMeter?.();
            }
            this.changingLight = true;
            try {
                if (!controls?.switchTorch) throw Error();
                await controls.switchTorch(next);
                if (id === session) this.light = next;
            } catch {
                if (id !== session) return;
                this.autoLight = false;
                controls?.stopMeter?.();
                this.msg = 'Senter tidak tersedia. Periksa dukungan kamera HP.';
            } finally {
                if (id === session) this.changingLight = false;
            }
        },
    },
});
app.component('i-c', {
    props: ['n'],
    render() {
        return h(
            'svg',
            {
                width: 21,
                height: 21,
                viewBox: '0 0 24 24',
                fill: 'none',
                stroke: 'currentColor',
                'stroke-width': 1.9,
                'stroke-linecap': 'round',
                'stroke-linejoin': 'round',
            },
            icons[this.n].map(([tag, a]) => h(tag, a)),
        );
    },
});
app.mount('#app');
