export const num = (v) => {
    const n = parseFloat(String(v ?? '').replace(',', '.'));
    return Number.isNaN(n) ? 0 : n;
};
export const rp = (v) =>
    new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num(v));
export const discountFactor = (expr) =>
    String(expr || '')
        .split('+')
        .map((s) => num(s))
        .filter(Boolean)
        .reduce((f, p) => f * (1 - p / 100), 1);
export const lineTotal = (l) => Math.round(num(l.qty) * num(l.harga) * discountFactor(l.diskon) * 100) / 100;
export const tgl = (v) => (v ? String(v).slice(0, 10).split('-').reverse().join('/') : '');
export const today = () => new Date().toISOString().slice(0, 10);
