import React from 'react';
import { BITMAPS } from './AssetMap';

/**
 * Dense desktop grid matching iPos 4.0 list views (Master Item, Penjualan, Pembelian, etc.).
 */
export default function DataTable({
    columns = [],
    rows = [],
    rowKey = 'id',
    selectedKey = null,
    onSelectRow = null,
    onDoubleClickRow = null,
    sortBy = null,
    sortDir = 'asc',
    onSort = null,
    emptyText = 'Tidak ada data yang ditemukan.',
    className = '',
}) {
    return (
        <div className={`flex flex-1 flex-col overflow-auto border border-[#b6c4d4] bg-white ${className}`}>
            <table className="w-full border-collapse text-left text-[11.5px]">
                <thead className="sticky top-0 z-10">
                    <tr className="win-table-header">
                        {columns.map((col) => {
                            const isSorted = sortBy === col.key;
                            const clickable = Boolean(onSort && col.sortable !== false);
                            return (
                                <th
                                    key={col.key}
                                    onClick={clickable ? () => onSort(col.key) : undefined}
                                    style={col.width ? { width: col.width } : undefined}
                                    className={`border-r border-b border-[#cbd5e1] px-2 py-1 font-normal text-[#1e293b] whitespace-nowrap ${
                                        col.align === 'right'
                                            ? 'text-right'
                                            : col.align === 'center'
                                              ? 'text-center'
                                              : 'text-left'
                                    } ${clickable ? 'cursor-pointer hover:bg-[#e8f1fb]' : ''}`}
                                >
                                    <span className="inline-flex items-center gap-1">
                                        <span>{col.label}</span>
                                        {isSorted && (
                                            <img
                                                src={sortDir === 'asc' ? BITMAPS.sortAsc : BITMAPS.sortDesc}
                                                alt={sortDir}
                                                className="h-3 w-3 object-contain"
                                            />
                                        )}
                                    </span>
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={columns.length || 1} className="px-3 py-8 text-center text-[#64748b]">
                                {emptyText}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row, idx) => {
                            const key = row[rowKey] ?? idx;
                            const isSelected = selectedKey !== null && selectedKey === key;
                            return (
                                <tr
                                    key={key}
                                    onClick={() => onSelectRow?.(row)}
                                    onDoubleClick={() => onDoubleClickRow?.(row)}
                                    className={`cursor-default border-b border-[#eef2f6] ${
                                        isSelected
                                            ? 'bg-[#cce4ff] text-[#0f172a]'
                                            : idx % 2 === 1
                                              ? 'bg-[#f8fafc] hover:bg-[#eaf3ff]'
                                              : 'bg-white hover:bg-[#eaf3ff]'
                                    }`}
                                >
                                    {columns.map((col) => (
                                        <td
                                            key={col.key}
                                            className={`border-r border-[#eef2f6] px-2 py-1 whitespace-nowrap ${
                                                col.align === 'right'
                                                    ? 'text-right tabular-nums'
                                                    : col.align === 'center'
                                                      ? 'text-center'
                                                      : 'text-left'
                                            }`}
                                        >
                                            {col.render ? col.render(row) : row[col.key]}
                                        </td>
                                    ))}
                                </tr>
                            );
                        })
                    )}
                </tbody>
            </table>
        </div>
    );
}
