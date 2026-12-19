<?php

namespace Tests\Unit;

use App\Http\Controllers\FinanceController;
use App\Models\User;
use App\Services\Finance\PaymentImportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PaymentImportServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createSchema();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT ANTASARI'],
            ['id' => 2, 'name' => 'SAHABAT PMI'],
        ]);
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Tester',
            'username' => 'tester',
            'pharmacy_id' => 1,
        ]);
        $this->actingAs(User::find(1));

        DB::table('finance_accounts')->insert([
            'id' => 10,
            'code' => 'BCA-01',
            'name' => 'BCA Antasari',
            'category' => 'Kas & Bank',
            'account_number' => '1234567890',
            'balance' => 1000000,
            'is_active' => true,
            'pharmacy_id' => 1,
        ]);
    }

    protected function createSchema(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('username')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('ppn_type')->default('TANPA');
            $table->timestamps();
        });
        Schema::create('debtors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('category')->default('Kas & Bank');
            $table->string('account_type')->nullable();
            $table->string('account_number')->nullable();
            $table->decimal('balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });
        Schema::create('finance_opening_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('type');
            $table->string('invoice_number');
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_date')->nullable();
            $table->string('due_date')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_submitted')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('finance_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->unsignedBigInteger('receiving_detail_id')->nullable();
            $table->unsignedBigInteger('medicine_transaction_id')->nullable();
            $table->unsignedBigInteger('opening_invoice_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('payment_type');
            $table->date('payment_date')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('reference_number')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->string('transaction_type')->nullable();
            $table->string('payment_method')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('paid', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->boolean('is_submitted')->default(false);
            $table->timestamps();
        });
        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->decimal('quantity', 15, 2)->default(1);
            $table->decimal('item_price', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('final_price', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        Schema::create('retur', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->decimal('total_retur', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->decimal('price', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(2);
            $table->timestamps();
        });
        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->string('receiving_details_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_date')->nullable();
            $table->string('invoice_due')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->boolean('is_submitted')->default(false);
            $table->timestamps();
        });
        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->decimal('qty_received', 15, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('extra_discount', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('status')->default('diajukan');
            $table->timestamps();
        });
        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('status')->default('diajukan');
            $table->timestamps();
        });
    }

    private function makeCsvUpload(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pay_imp_') . '.csv';
        file_put_contents($path, $content);

        return new UploadedFile($path, 'import.csv', 'text/csv', null, true);
    }

    public function test_piutang_preview_diagnoses_errors_and_partial_import_settles_only_valid_rows(): void
    {
        $debtorId = DB::table('debtors')->insertGetId(['code' => 'DEB1', 'name' => 'RELASI TEST']);
        DB::table('creditors')->insert(['code' => 'PBF1', 'name' => 'PT PBF', 'ppn_type' => 'TANPA']);

        // Valid invoice with transaction discount (500k - 100k = 400k)
        $validId = DB::table('medicine_transactions')->insertGetId([
            'transaction_code' => '0175332',
            'transaction_type' => 'KREDIT',
            'debtor_id' => $debtorId,
            'pharmacy_id' => 1,
            'subtotal' => 500000,
            'discount' => 100000,
            'paid' => 0,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Already settled invoice
        DB::table('medicine_transactions')->insert([
            'transaction_code' => 'LUNAS01',
            'transaction_type' => 'KREDIT',
            'debtor_id' => $debtorId,
            'pharmacy_id' => 1,
            'subtotal' => 250000,
            'discount' => 0,
            'paid' => 250000,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Invoice in another branch (SAHABAT PMI)
        DB::table('medicine_transactions')->insert([
            'transaction_code' => '3026012601',
            'transaction_type' => 'KREDIT',
            'debtor_id' => $debtorId,
            'pharmacy_id' => 2,
            'subtotal' => 100000,
            'discount' => 0,
            'paid' => 0,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Invoice actually in Hutang Dagang
        $recId = DB::table('receiving')->insertGetId(['code' => 'RCV-H', 'pharmacy_id' => 1, 'status' => 2]);
        DB::table('receiving_details')->insert([
            'receiving_id' => $recId,
            'creditor_code' => 'PBF1',
            'invoice_number' => 'INV-HUTANG-99',
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'TANPA',
        ]);

        // Numeric invoice for leading-zero mismatch test
        DB::table('medicine_transactions')->insert([
            'transaction_code' => '0852570',
            'transaction_type' => 'KREDIT',
            'debtor_id' => $debtorId,
            'pharmacy_id' => 1,
            'subtotal' => 75000,
            'discount' => 0,
            'paid' => 0,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $csv = implode("\n", [
            'No. Faktur,Tanggal Bayar,Kode Bank',
            '="0175332",19-12-2026,BCA-01',
            '0175332,19/12/2026,BCA-01',
            'LUNAS01,2026-12-19,BCA-01',
            '3026012601,2026-12-19,BCA-01',
            'INV-HUTANG-99,2026-12-19,BCA-01',
            '852570,2026-12-19,BCA-01',
        ]);
        $upload = $this->makeCsvUpload($csv);
        $accounts = DB::table('finance_accounts')->get();
        $service = app(PaymentImportService::class);

        try {
            $preview = $service->preview('piutang', $upload, [1], $accounts, false);
            $this->assertSame(6, $preview['summary']['total_rows']);
            $this->assertSame(1, $preview['summary']['valid_count']);
            $this->assertSame(2, $preview['summary']['skipped_count']);
            $this->assertSame(3, $preview['summary']['error_count']);
            $this->assertSame(400000.0, (float) $preview['summary']['total_valid_amount']);

            $byLine = collect($preview['rows'])->keyBy('line');
            $this->assertSame('valid', $byLine[2]['status']);
            $this->assertSame('0175332', $byLine[2]['invoice']);
            $this->assertSame('2026-12-19', $byLine[2]['payment_date']);
            $this->assertSame('duplicate', $byLine[3]['reason_code']);
            $this->assertSame('already_settled', $byLine[4]['reason_code']);
            $this->assertSame('wrong_branch', $byLine[5]['reason_code']);
            $this->assertStringContainsString('SAHABAT PMI', $byLine[5]['reason']);
            $this->assertSame('wrong_module', $byLine[6]['reason_code']);
            $this->assertSame('leading_zero_mismatch', $byLine[7]['reason_code']);
            $this->assertStringContainsString('0852570', $byLine[7]['suggestion']);

            // Partial import settles ONLY valid row without throwing
            $result = $service->execute('piutang', $upload, [1], $accounts, false, true);
            $this->assertSame(1, $result['processed_count']);
            $this->assertSame(2, $result['skipped_count']);
            $this->assertSame(3, $result['error_count']);
            $this->assertSame(400000.0, (float) $result['total_amount']);
            $this->assertCount(5, $result['failed_rows']);

            $this->assertSame(400000.0, (float) DB::table('finance_payments')->where('medicine_transaction_id', $validId)->sum('amount'));
            $this->assertSame(1400000.0, (float) DB::table('finance_accounts')->where('id', 10)->value('balance'));

            // Strict mode (skip_invalid = false) still throws ValidationException
            $this->expectException(ValidationException::class);
            $service->execute('piutang', $upload, [1], $accounts, false, false);
        } finally {
            @unlink($upload->getRealPath());
        }
    }

    public function test_hutang_preview_diagnoses_errors_and_partial_import_settles_only_valid_rows(): void
    {
        DB::table('creditors')->insert(['code' => 'PBF1', 'name' => 'PT ANTARES', 'ppn_type' => 'TANPA']);

        // Valid posted KREDIT invoice
        $recValid = DB::table('receiving')->insertGetId(['code' => 'RCV-1', 'pharmacy_id' => 1, 'status' => 2]);
        $rdValid = DB::table('receiving_details')->insertGetId([
            'receiving_id' => $recValid,
            'creditor_code' => 'PBF1',
            'invoice_number' => 'HUT-VALID-01',
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'TANPA',
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => $rdValid,
            'batches_id' => 1,
            'qty_received' => 5,
            'raw_price' => 20000,
            'total' => 100000,
        ]);

        // Unposted draft invoice
        $recDraft = DB::table('receiving')->insertGetId(['code' => 'RCV-2', 'pharmacy_id' => 1, 'status' => 0]);
        $rdDraft = DB::table('receiving_details')->insertGetId([
            'receiving_id' => $recDraft,
            'creditor_code' => 'PBF1',
            'invoice_number' => 'HUT-DRAFT-01',
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'TANPA',
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => $rdDraft,
            'batches_id' => null,
            'qty_received' => 1,
            'raw_price' => 50000,
            'total' => 50000,
        ]);

        // Invoice in another branch
        $recOther = DB::table('receiving')->insertGetId(['code' => 'RCV-3', 'pharmacy_id' => 2, 'status' => 2]);
        $rdOther = DB::table('receiving_details')->insertGetId([
            'receiving_id' => $recOther,
            'creditor_code' => 'PBF1',
            'invoice_number' => 'HUT-OTHER-01',
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'TANPA',
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => $rdOther,
            'batches_id' => 2,
            'qty_received' => 1,
            'raw_price' => 50000,
            'total' => 50000,
        ]);

        // Exists in Piutang instead of Hutang
        DB::table('medicine_transactions')->insert([
            'transaction_code' => 'TRX-PIU-01',
            'transaction_type' => 'KREDIT',
            'pharmacy_id' => 1,
            'subtotal' => 80000,
            'status' => 1,
        ]);

        $csv = implode("\n", [
            'No. Faktur,Tanggal Bayar,Kode Bank',
            'HUT-VALID-01,2026-12-19,BCA-01',
            'HUT-DRAFT-01,2026-12-19,BCA-01',
            'HUT-OTHER-01,2026-12-19,BCA-01',
            'TRX-PIU-01,2026-12-19,BCA-01',
        ]);
        $upload = $this->makeCsvUpload($csv);
        $accounts = DB::table('finance_accounts')->get();
        $service = app(PaymentImportService::class);

        try {
            $preview = $service->preview('hutang', $upload, [1], $accounts, false);
            $byLine = collect($preview['rows'])->keyBy('line');
            $this->assertSame('valid', $byLine[2]['status']);
            $this->assertSame(100000.0, (float) $byLine[2]['amount']);
            $this->assertSame('not_posted', $byLine[3]['reason_code']);
            $this->assertSame('wrong_branch', $byLine[4]['reason_code']);
            $this->assertStringContainsString('SAHABAT PMI', $byLine[4]['reason']);
            $this->assertSame('wrong_module', $byLine[5]['reason_code']);

            $result = $service->execute('hutang', $upload, [1], $accounts, false, true);
            $this->assertSame(1, $result['processed_count']);
            $this->assertSame(3, $result['error_count']);
            $this->assertSame(100000.0, (float) $result['total_amount']);
            $this->assertSame(900000.0, (float) DB::table('finance_accounts')->where('id', 10)->value('balance'));
        } finally {
            @unlink($upload->getRealPath());
        }
    }

    public function test_unpaid_template_preserves_leading_zeros_and_reads_first_sheet_even_if_bank_sheet_active(): void
    {
        $debtorId = DB::table('debtors')->insertGetId(['code' => 'D1', 'name' => 'RELASI']);
        DB::table('medicine_transactions')->insert([
            [
                'transaction_code' => '0175332',
                'transaction_type' => 'KREDIT',
                'debtor_id' => $debtorId,
                'pharmacy_id' => 1,
                'subtotal' => 200000,
                'discount' => 0,
                'paid' => 0,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'transaction_code' => 'ALREADY-PAID',
                'transaction_type' => 'KREDIT',
                'debtor_id' => $debtorId,
                'pharmacy_id' => 1,
                'subtotal' => 100000,
                'discount' => 0,
                'paid' => 100000,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $accounts = DB::table('finance_accounts')->get();
        $service = app(PaymentImportService::class);
        $response = $service->buildUnpaidTemplateResponse('piutang', [1], $accounts);

        $xlsxPath = tempnam(sys_get_temp_dir(), 'tpl_') . '.xlsx';
        ob_start();
        $response->sendContent();
        file_put_contents($xlsxPath, ob_get_clean());

        try {
            $spreadsheet = IOFactory::load($xlsxPath);
            $this->assertSame('Belum Lunas', $spreadsheet->getSheet(0)->getTitle());
            $this->assertSame('Daftar Kode Bank', $spreadsheet->getSheet(1)->getTitle());
            $this->assertSame('0175332', (string) $spreadsheet->getSheet(0)->getCell('A2')->getValue());
            $this->assertNull($spreadsheet->getSheet(0)->getCell('A3')->getValue());

            // Fill B2 and C2, then save with Sheet 2 active — reader must still read Sheet 1!
            $spreadsheet->getSheet(0)->setCellValue('B2', '2026-12-19');
            $spreadsheet->getSheet(0)->setCellValue('C2', 'BCA-01');
            $spreadsheet->setActiveSheetIndex(1);
            (new Xlsx($spreadsheet))->save($xlsxPath);

            $upload = new UploadedFile($xlsxPath, 'filled.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $preview = $service->preview('piutang', $upload, [1], $accounts, false);
            $this->assertSame(1, $preview['summary']['valid_count']);
            $this->assertSame('0175332', $preview['rows'][0]['invoice']);
            $this->assertSame(200000.0, (float) $preview['rows'][0]['amount']);
        } finally {
            @unlink($xlsxPath);
        }
    }

    public function test_controller_preview_and_partial_import_return_json_summary(): void
    {
        $debtorId = DB::table('debtors')->insertGetId(['code' => 'D2', 'name' => 'RELASI 2']);
        DB::table('medicine_transactions')->insert([
            'transaction_code' => 'TX-JSON-1',
            'transaction_type' => 'KREDIT',
            'debtor_id' => $debtorId,
            'pharmacy_id' => 1,
            'subtotal' => 300000,
            'discount' => 50000,
            'paid' => 0,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $csv = "No. Faktur,Tanggal Bayar,Kode Bank\nTX-JSON-1,2026-12-19,BCA-01\nNO-SUCH-TX,2026-12-19,BCA-01\n";
        $upload = $this->makeCsvUpload($csv);
        $controller = app(FinanceController::class);

        try {
            $previewReq = Request::create('/finance/piutang/import-payments/preview', 'POST', [], [], ['file' => $upload]);
            $previewReq->headers->set('Accept', 'application/json');
            $previewRes = $controller->previewImportPiutangPayments($previewReq);
            $this->assertSame(200, $previewRes->getStatusCode());
            $previewJson = $previewRes->getData(true);
            $this->assertSame(1, $previewJson['summary']['valid_count']);
            $this->assertSame(1, $previewJson['summary']['error_count']);
            $this->assertSame(250000.0, (float) $previewJson['summary']['total_valid_amount']);

            $execReq = Request::create('/finance/piutang/import-payments', 'POST', ['skip_invalid' => '1'], [], ['file' => $upload]);
            $execReq->headers->set('Accept', 'application/json');
            $execRes = $controller->importPiutangPayments($execReq);
            $this->assertSame(200, $execRes->getStatusCode());
            $execJson = $execRes->getData(true);
            $this->assertSame(1, $execJson['processed_count']);
            $this->assertSame(1, $execJson['error_count']);
            $this->assertSame(250000.0, (float) $execJson['total_amount']);
            $this->assertCount(1, $execJson['failed_rows']);
        } finally {
            @unlink($upload->getRealPath());
        }
    }
}
