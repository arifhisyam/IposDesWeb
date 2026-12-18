<?php

namespace App\Services\Reports;

use App\Models\CashTransaction;
use App\Services\Reports\Definitions\AccountListReport;
use App\Services\Reports\Definitions\CashReport;
use App\Services\Reports\Definitions\GrossProfitReport;
use App\Services\Reports\Definitions\JournalListReport;
use App\Services\Reports\Definitions\GeneralLedgerReport;
use App\Services\Reports\Definitions\TrialBalanceReport;
use App\Services\Reports\Definitions\FinancialStatementReport;
use App\Services\Reports\Definitions\AgingReport;
use App\Services\Reports\Definitions\DocumentLedgerReport;
use App\Services\Reports\Definitions\ItemMutationReport;
use App\Services\Reports\Definitions\ItemSerialReport;
use App\Services\Reports\Definitions\MutationReport;
use App\Services\Reports\Definitions\OutstandingReport;
use App\Services\Reports\Definitions\PaymentListReport;
use App\Services\Reports\Definitions\ReceivableBySalesReport;
use App\Services\Reports\Definitions\ReceivableRegionReport;
use App\Services\Reports\Definitions\SerialHistoryReport;
use App\Services\Reports\Definitions\StockDocumentReport;
use App\Services\Reports\Definitions\SubledgerReport;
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
use App\Services\Reports\Definitions\SaleSupplierReport;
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
                new SalesOrderReport, new SaleReport, new SaleReturnReport, new SaleItemReport, new SaleSupplierReport, new SaleReturnItemReport,
                new SaleRegionReport(false), new SaleRegionReport(true), new CommissionReport,
                new PaymentMethodReport(false), new PaymentMethodReport(true), new CustomerPointReport,
                new SalesChartReport(SalesChartReport::ITEM), new SalesChartReport(SalesChartReport::HARIAN),
                new SalesChartReport(SalesChartReport::BULANAN), new SalesChartReport(SalesChartReport::KEDATANGAN),
            ] as $def) {
                $all[$def->key()] = $def;
            }
            foreach ([Ledger::HUTANG, Ledger::PIUTANG] as $kind) {
                foreach ([new OutstandingReport($kind), new AgingReport($kind), new SubledgerReport($kind), new MutationReport($kind),
                    new DocumentLedgerReport($kind), new PaymentListReport($kind)] as $def) {
                    $all[$def->key()] = $def;
                }
            }
            foreach ([new ReceivableBySalesReport, new ReceivableRegionReport,
                new ItemMutationReport, new StockDocumentReport(StockDocumentReport::MASUK), new StockDocumentReport(StockDocumentReport::KELUAR),
                new StockDocumentReport(StockDocumentReport::OPNAME), new StockDocumentReport(StockDocumentReport::TRANSFER),
                new ItemSerialReport, new SerialHistoryReport,
                new AccountListReport, new CashReport(CashTransaction::MASUK), new CashReport(CashTransaction::KELUAR), new CashReport(CashTransaction::TRANSFER),
                new GrossProfitReport(GrossProfitReport::ITEM), new GrossProfitReport(GrossProfitReport::PENJUALAN),
                new JournalListReport, new JournalListReport(true), new GeneralLedgerReport, new TrialBalanceReport, new TrialBalanceReport(true),
                new FinancialStatementReport(FinancialStatementReport::NERACA), new FinancialStatementReport(FinancialStatementReport::LABA_RUGI),
                new FinancialStatementReport(FinancialStatementReport::YTD)] as $def) {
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
