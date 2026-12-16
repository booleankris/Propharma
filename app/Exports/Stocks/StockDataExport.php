<?php

namespace App\Exports\Stocks;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StockDataExport implements WithMultipleSheets
{
    protected $request;
    protected int $pharmacyId;
    protected string $exportMode;

    public function __construct($request = null, $pharmacyId = null, ?string $exportMode = null)
    {
        $this->request = $request;
        $this->pharmacyId = (int) ($pharmacyId ?? getActivePharmacyId());
        $mode = $exportMode ?? ($request && method_exists($request, 'get') ? $request->get('export_mode') : null);
        $this->exportMode = in_array($mode, ['item', 'batch_available', 'batch_all'], true) ? $mode : 'item';
    }

    public function sheets(): array
    {
        [$medicines, $metricsMap] = StockDataSheetExport::fetchMedicinesAndMetrics(
            $this->request,
            $this->pharmacyId
        );

        if (in_array($this->exportMode, ['batch_available', 'batch_all'], true)) {
            return [
                new StockDataBatchSheetExport(
                    $this->request,
                    $this->pharmacyId,
                    $this->exportMode,
                    $medicines,
                    $metricsMap
                ),
            ];
        }

        return [
            new StockDataSheetExport($this->request, $this->pharmacyId, $medicines, $metricsMap),
            new FinanceStockReconciliationSheetExport($this->pharmacyId, $medicines, $metricsMap),
        ];
    }
}
