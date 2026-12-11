import React from 'react';
import SalesDocForm from '../Shared/SalesDocForm';

export default function SaleReturnForm(props) {
    return <SalesDocForm {...props} mode="retur" title="Retur Penjualan" basePath="/penjualan/retur" ribbonTab="penjualan" />;
}
