import React from 'react';
import SalesDocForm from '../Shared/SalesDocForm';

export default function SalesOrderForm(props) {
    return <SalesDocForm {...props} mode="so" title="Pesanan Penjualan" basePath="/penjualan/so" ribbonTab="penjualan" />;
}
