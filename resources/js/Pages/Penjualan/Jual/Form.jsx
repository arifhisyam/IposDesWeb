import React from 'react';
import SalesDocForm from '../Shared/SalesDocForm';

export default function SaleForm(props) {
    return <SalesDocForm {...props} mode="jual" title="Faktur Penjualan" basePath="/penjualan/jual" ribbonTab="penjualan" />;
}
