// Util bersama layar Kasir POS, struk, dan Customer Display.

export const round2 = (v) => Math.round((Number(v) || 0) * 100) / 100;

export const todayLocal = () => {
    const d = new Date();
    const p = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
};

const read = (key, defaults) => {
    try {
        const v = JSON.parse(window.localStorage.getItem(key));
        return v && typeof v === 'object' ? { ...defaults, ...v } : { ...defaults };
    } catch {
        return { ...defaults };
    }
};
const write = (key, value) => {
    try {
        window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
        /* storage penuh / diblokir: pengaturan tidak tersimpan, aplikasi tetap jalan */
    }
};

// Pengaturan disimpan per komputer kasir (localStorage), mengikuti dialog "Customer Display" & "Pengaturan Mini Printer".
export const DISPLAY_DEFAULTS = { aktif: true, terminal: 'KASIR1', baris1: 'Selamat Berbelanja', baris2: 'Di Toko Kami' };
export const RECEIPT_DEFAULTS = {
    lebar: 58, // mm: 58 atau 80
    autoPrint: true,
    footer: 'Terima kasih atas kunjungan Anda',
    catatan: 'Barang yang telah dibeli tidak dapat dikembalikan kecuali ada perjanjian',
    tampilSales: true,
    tampilPoin: true,
};
export const loadDisplaySettings = () => read('pos.display.settings', DISPLAY_DEFAULTS);
export const saveDisplaySettings = (s) => write('pos.display.settings', s);
export const loadReceiptSettings = () => read('pos.receipt.settings', RECEIPT_DEFAULTS);
export const saveReceiptSettings = (s) => write('pos.receipt.settings', s);

export const cleanTerminal = (t) => (String(t || 'KASIR1').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 30) || 'KASIR1');
export const displayChannelName = (t) => `pos-display-${cleanTerminal(t)}`;
export const displayStorageKey = (t) => `pos.display.state.${cleanTerminal(t)}`;

const readCookie = (name) => {
    const m = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
    return m ? decodeURIComponent(m[1]) : '';
};

let pushTimer = null;
let pendingServer = null;

/**
 * Kirim state ke layar pelanggan lewat tiga jalur:
 *  1) BroadcastChannel (tab/jendela lain, browser yang sama, instan)
 *  2) localStorage (event "storage", cadangan bila BroadcastChannel tidak ada)
 *  3) server (polling) - untuk layar kedua di komputer/browser lain
 */
export function publishDisplay(terminal, state) {
    const t = cleanTerminal(terminal);
    const payload = { ...state, ts: Date.now() };
    try {
        const ch = new BroadcastChannel(displayChannelName(t));
        ch.postMessage(payload);
        ch.close();
    } catch {
        /* BroadcastChannel tidak tersedia */
    }
    write(displayStorageKey(t), payload);

    pendingServer = { terminal: t, state: payload };
    if (pushTimer) return;
    pushTimer = window.setTimeout(() => {
        pushTimer = null;
        const job = pendingServer;
        pendingServer = null;
        if (!job) return;
        fetch('/pos/customer-display/state', {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
            },
            body: JSON.stringify({ terminal: job.terminal, state: job.state }),
        }).catch(() => {});
    }, 400);
}

export const METODE = [
    { value: 'TUNAI', label: 'Tunai' },
    { value: 'DEBIT', label: 'Kartu Debit' },
    { value: 'KREDIT', label: 'Kartu Kredit' },
    { value: 'EMONEY', label: 'E-Money' },
    { value: 'TRANSFER', label: 'Transfer' },
];
export const metodeLabel = (m) => METODE.find((x) => x.value === m)?.label || m;

/** Hitung sisa/kembalian split payment: non-tunai tidak boleh melebihi tagihan, tunai menutup sisa. */
export function calcPayments(rows, total, kredit = 0) {
    let cash = 0;
    let nonCash = 0;
    rows.forEach((r) => {
        const v = round2(r.jumlah);
        if (v <= 0) return;
        if (r.metode === 'TUNAI') cash += v;
        else nonCash += v;
    });
    cash = round2(cash);
    nonCash = round2(nonCash);
    kredit = Math.max(0, round2(kredit));
    const cashNeeded = Math.max(0, round2(total - nonCash - kredit));
    const over = nonCash + kredit > total + 0.005;
    const kurang = over ? 0 : Math.max(0, round2(cashNeeded - cash));
    const kembalian = over ? 0 : Math.max(0, round2(cash - cashNeeded));
    return { cash, nonCash, kredit, dibayar: round2(cash + nonCash + kredit), kurang, kembalian, over, cashNeeded, valid: !over && kurang <= 0.005 };
}
