// Status koneksi untuk pita "Tidak ada koneksi" (komponen x-offline-banner).
// navigator.onLine saja tidak cukup (Wi-Fi tanpa internet tetap dianggap online), jadi status dipastikan dengan mengetuk /up.
const PING_URL = '/up';
const PING_TIMEOUT = 8000;
const RETRY_DELAYS = [5000, 10000, 20000, 30000];

// Aksi otomatis quiz punya pemberitahuan sendiri di bilah atas halaman quiz.
const SILENT_ACTIONS = ['autosave', 'tabSwitched'];

let leaving = false;
let lastInput = 0;

async function ping() {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), PING_TIMEOUT);
    try {
        await fetch(PING_URL, { method: 'HEAD', cache: 'no-store', signal: controller.signal });

        return true;
    } catch {
        return false;
    } finally {
        clearTimeout(timer);
    }
}

export function networkStore() {
    return {
        offline: false,
        restored: false,
        checking: false,
        failedText: '',
        attempts: 0,
        retryTimer: null,
        restoredTimer: null,

        async check() {
            if (this.checking || leaving) {
                return;
            }
            this.checking = true;
            const connected = await ping();
            this.checking = false;

            if (connected) {
                this.markOnline();
            } else if (!leaving) {
                this.markOffline();
            }
        },

        markOffline() {
            this.offline = true;
            this.restored = false;
            clearTimeout(this.retryTimer);
            this.retryTimer = setTimeout(() => this.check(), RETRY_DELAYS[Math.min(this.attempts++, RETRY_DELAYS.length - 1)]);
        },

        markOnline() {
            clearTimeout(this.retryTimer);
            this.attempts = 0;
            if (!this.offline) {
                return;
            }
            this.offline = false;
            this.restored = true;
            clearTimeout(this.restoredTimer);
            this.restoredTimer = setTimeout(() => (this.restored = false), 4000);
            window.dispatchEvent(new CustomEvent('network-restored'));
        },

        // Permintaan Livewire gagal terkirim. Pita sudah cukup memberi tahu; toast hanya bila pengguna baru menekan
        // sesuatu dan pita tidak terlihat (tertutup jendela form, atau server ternyata masih terjangkau).
        async requestFailed(actions) {
            if (leaving) {
                return;
            }
            const byUser = Date.now() - lastInput < 15000 && actions.some((name) => !SILENT_ACTIONS.includes(name));
            lastInput = 0;
            await this.check();
            const bannerVisible = this.offline && !document.querySelector('dialog[open]');
            if (byUser && !bannerVisible && !leaving && this.failedText) {
                window.Flux?.toast({ text: this.failedText, variant: 'danger' });
            }
        },
    };
}

export function watchNetwork(store) {
    window.addEventListener('offline', () => store.check());
    window.addEventListener('online', () => store.check());

    // Permintaan yang batal karena halaman ditinggalkan bukan tanda koneksi putus.
    window.addEventListener('pagehide', () => (leaving = true));
    window.addEventListener('pageshow', () => (leaving = false));

    for (const type of ['pointerup', 'keydown', 'change']) {
        window.addEventListener(type, () => (lastInput = Date.now()), { capture: true, passive: true });
    }

    // Pindah halaman lewat wire:navigate tidak melapor bila gagal: periksa koneksi bila belum selesai.
    let navigation = null;
    document.addEventListener('livewire:navigate', () => {
        clearTimeout(navigation);
        navigation = setTimeout(() => store.check(), 3000);
    });
    document.addEventListener('livewire:navigated', () => clearTimeout(navigation));

    window.Livewire.interceptRequest(({ request, onFailure, onResponse }) => {
        onFailure(() => {
            const actions = [...request.messages].flatMap((message) => [...message.actions].map((action) => action.name));
            store.requestFailed(actions);
        });
        onResponse(() => store.markOnline());
    });

    if (!navigator.onLine) {
        store.check();
    }
}
