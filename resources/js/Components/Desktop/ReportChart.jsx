import React from 'react';

const compact = (v) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });

/** Grafik batang (vertikal "bar" atau mendatar "hbar") dalam SVG, tanpa library tambahan. */
export default function ReportChart({ chart }) {
    if (!chart) {
        return null;
    }
    const labels = chart.labels || [];
    const data = (chart.series?.[0]?.data || []).map(Number);
    const max = Math.max(1, ...data);
    const empty = data.length === 0 || data.every((v) => v === 0);
    const BAR = '#3b82c4';

    if (chart.type === 'hbar') {
        const rowH = 26;
        const left = 170;
        const w = 760;
        const h = Math.max(1, labels.length) * rowH + 24;
        return (
            <figure className="rounded border border-[#c4d0de] bg-white p-3">
                <figcaption className="mb-2 text-[12px] font-semibold text-[#1e293b]">{chart.title}</figcaption>
                {empty ? <p className="py-8 text-center text-[#64748b]">Belum ada data untuk digrafikkan.</p> : (
                    <svg viewBox={`0 0 ${w} ${h}`} className="w-full" role="img" aria-label={chart.title}>
                        {labels.map((l, i) => {
                            const bw = Math.max(1, (data[i] / max) * (w - left - 80));
                            return (
                                <g key={i} transform={`translate(0 ${i * rowH + 8})`}>
                                    <text x={left - 8} y={14} textAnchor="end" fontSize="11" fill="#334155">{String(l).slice(0, 26)}</text>
                                    <rect x={left} y={2} width={bw} height={16} fill={BAR} rx="2" />
                                    <text x={left + bw + 6} y={14} fontSize="11" fill="#1e293b">{compact(data[i])}</text>
                                </g>
                            );
                        })}
                    </svg>
                )}
            </figure>
        );
    }

    const w = 760;
    const h = 300;
    const pad = { l: 56, r: 12, t: 12, b: 28 };
    const bw = (w - pad.l - pad.r) / Math.max(1, labels.length);
    const ticks = [0, 0.25, 0.5, 0.75, 1];
    return (
        <figure className="rounded border border-[#c4d0de] bg-white p-3">
            <figcaption className="mb-2 text-[12px] font-semibold text-[#1e293b]">{chart.title}</figcaption>
            {empty ? <p className="py-8 text-center text-[#64748b]">Belum ada data untuk digrafikkan.</p> : (
                <svg viewBox={`0 0 ${w} ${h}`} className="w-full" role="img" aria-label={chart.title}>
                    {ticks.map((t) => {
                        const y = pad.t + (1 - t) * (h - pad.t - pad.b);
                        return (
                            <g key={t}>
                                <line x1={pad.l} x2={w - pad.r} y1={y} y2={y} stroke="#e2e8f0" />
                                <text x={pad.l - 6} y={y + 4} textAnchor="end" fontSize="10" fill="#64748b">{compact(max * t)}</text>
                            </g>
                        );
                    })}
                    {labels.map((l, i) => {
                        const bh = (data[i] / max) * (h - pad.t - pad.b);
                        const x = pad.l + i * bw + bw * 0.15;
                        return (
                            <g key={i}>
                                <rect x={x} y={h - pad.b - bh} width={bw * 0.7} height={bh} fill={BAR} rx="1.5"><title>{`${l}: ${compact(data[i])}`}</title></rect>
                                {(labels.length <= 16 || i % 2 === 0) && <text x={x + bw * 0.35} y={h - 10} textAnchor="middle" fontSize="10" fill="#334155">{l}</text>}
                            </g>
                        );
                    })}
                </svg>
            )}
        </figure>
    );
}
