<?php

namespace App\Jobs;

use App\Exports\Stocks\StockDataExport;
use App\Models\ExportJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class ProcessStockDataExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;

    protected $exportJobId;
    protected $requestData;

    public function __construct($exportJobId, $requestData = [])
    {
        $this->exportJobId = $exportJobId;
        $this->requestData = $requestData;
    }

    public function handle()
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(600);

        $job = ExportJob::find($this->exportJobId);
        if (!$job) return;

        $job->update([
            'status'   => 'processing',
            'progress' => 15,
            'started_at' => now(),
        ]);

        $requestObj = new \Illuminate\Http\Request($this->requestData);
        $pharmacyId = $this->requestData['active_pharmacy_id'] ?? null;
        $exportMode = in_array($this->requestData['export_mode'] ?? null, ['item', 'batch_available', 'batch_all'], true)
            ? $this->requestData['export_mode']
            : 'item';
        $suffix = $pharmacyId ? "Cabang_{$pharmacyId}_" : "Gudang_PMI_";
        $prefix = match ($exportMode) {
            'batch_available' => 'Data_Stok_Batch_Tersedia_',
            'batch_all' => 'Data_Stok_Semua_Batch_',
            default => 'Data_Stok_Barang_',
        };
        $fileName = $prefix . $suffix . date('Ymd_His') . '.xlsx';
        $path = 'exports/' . $fileName;

        try {
            // Ensure directory exists
            if (!is_dir(storage_path('app/public/exports'))) {
                mkdir(storage_path('app/public/exports'), 0777, true);
            }

            $job->update(['progress' => 40]);

            Excel::store(
                new StockDataExport($requestObj, $pharmacyId, $exportMode),
                $path,
                'public'
            );

            $job->update([
                'status'      => 'completed',
                'file_path'   => $path,
                'progress'    => 100,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $job->update([
                'status'        => 'failed',
                'progress'      => 0,
                'error_message' => $e->getMessage(),
            ]);
            Log::error("Stock Data Export Failed: " . $e->getMessage());
        }
    }
}
