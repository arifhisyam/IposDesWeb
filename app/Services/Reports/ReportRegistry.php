<?php

namespace App\Services\Reports;

use App\Services\Reports\Definitions\CommissionReport;
use App\Services\Reports\Definitions\CustomerPointReport;
use App\Services\Reports\Definitions\ItemMultiPriceReport;
use App\Services\Reports\Definitions\ItemReport;
use App\Services\Reports\Definitions\PartnerListReport;
use App\Services\Reports\Definitions\PaymentMethodReport;
use App\Services\Reports\Definitions\PurchaseItemReport;
use App\Services\Reports\Definitions\PurchaseOrderReport;
use App\Services\Reports\Definitions\PurchaseReport;
use App\Services\Reports\Definitions\PurchaseReturnReport;
use App\Services\Reports\Definitions\SaleItemReport;
use App\Services\Reports\Definitions\SaleRegionReport;
use App\Services\Reports\Definitions\SaleReport;
use App\Services\Reports\Definitions\SaleReturnItemReport;
use App\Services\Reports\Definitions\SaleReturnReport;
use App\Services\Reports\Definitions\SalesChartReport;
use App\Services\Reports\Definitions\SalesOrderReport;

/** Daftar seluruh laporan. Fase 7B/7C menambah definisi baru di sini. */
class ReportRegistry
{
    /** @return array<string,ReportDefinition> */
    public function all(): array
    {
        static $all = null;
        if ($all === null) {
            $all = [];
            foreach ([
                new ItemReport, new ItemMultiPriceReport,
                new PartnerListReport('supplier'), new PartnerListReport('customer'), new PartnerListReport('sales'),
                new PurchaseOrderReport, new PurchaseReport, new PurchaseReturnReport, new PurchaseItemReport,
                new SalesOrderReport, new SaleReport, new SaleReturnReport, new SaleItemReport, new SaleReturnItemReport,
                new SaleRegionReport(false), new SaleRegionReport(true), new CommissionReport,
                new PaymentMethodReport(false), new PaymentMethodReport(true), new CustomerPointReport,
                new SalesChartReport(SalesChartReport::ITEM), new SalesChartReport(SalesChartReport::HARIAN),
                new SalesChartReport(SalesChartReport::BULANAN), new SalesChartReport(SalesChartReport::KEDATANGAN),
            ] as $def) {
                $all[$def->key()] = $def;
            }
        }

        return $all;
    }

    public function find(string $key): ?ReportDefinition
    {
        return $this->all()[$key] ?? null;
    }
}
