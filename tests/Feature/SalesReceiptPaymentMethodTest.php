<?php

namespace Tests\Feature;

use App\Http\Controllers\PrintController;
use App\Http\Controllers\SalesController;
use App\Models\MedicineCart;
use App\Models\MedicineTransactions;
use App\Models\Medicines;
use App\Models\Patients;
use App\Models\Pharmacies;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesReceiptPaymentMethodTest extends TestCase
{
    private int $userId;
    private int $pharmacyId;
    private int $patientId;
    private int $medicineId;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('transaction_type');
            $table->string('service_invoice_type')->nullable();
            $table->string('transaction_code')->nullable();
            $table->decimal('subtotal', 15, 2)->nullable();
            $table->decimal('discount', 15, 2)->nullable();
            $table->decimal('paid', 15, 2)->nullable();
            $table->decimal('changes', 15, 2)->nullable();
            $table->string('payment_method')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->boolean('has_doctor_shipping_fee')->default(false);
            $table->decimal('doctor_shipping_fee', 15, 2)->nullable();
            $table->string('doctor_shipping_payment_method')->nullable();
            $table->string('doctor_shipping_bank_name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('transaction_id');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('item_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('embalase', 15, 2)->default(0);
            $table->decimal('raw_total', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('final_price', 15, 2)->default(0);
            $table->string('recipe_number')->nullable();
            $table->string('status')->default('1');
            $table->timestamps();
        });

        Schema::create('transaction_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transaction_id');
            $table->string('service_name');
            $table->decimal('price', 15, 2)->default(0);
            $table->timestamps();
        });

        $pharmacy = Pharmacies::create([
            'name' => 'SAHABAT PUSAT',
            'address' => 'Jl. Palang Merah Ind No.16',
            'phone' => '081257586688',
        ]);
        $user = User::create([
            'pharmacy_id' => $pharmacy->id,
            'name' => 'Kasir Test',
            'username' => 'kasirtest',
            'password' => bcrypt('secret'),
        ]);
        $patient = Patients::create([
            'name' => 'Budi Santoso',
            'address' => 'Jl. Antasari',
            'phone' => '08123456789',
        ]);
        $medicine = Medicines::create(['name' => 'PARACETAMOL 500MG']);

        $this->pharmacyId = $pharmacy->id;
        $this->userId = $user->id;
        $this->patientId = $patient->id;
        $this->medicineId = $medicine->id;
    }

    private function createTransactionWithCart(string $paymentMethod, ?string $bankName, string $type = 'HV/OTC'): MedicineTransactions
    {
        $tx = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => $type,
            'transaction_code' => '2611300001',
            'subtotal' => 25000,
            'discount' => 0,
            'paid' => 25000,
            'changes' => 0,
            'payment_method' => $paymentMethod,
            'transfer_bank_name' => $bankName,
            'status' => 1,
        ]);

        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medicineId,
            'transaction_id' => $tx->id,
            'quantity' => 1,
            'item_price' => 25000,
            'discount' => 0,
            'embalase' => 0,
            'raw_total' => 25000,
            'total_price' => 25000,
            'final_price' => 25000,
            'status' => '1',
        ]);

        return $tx;
    }

    public function test_receipt_and_full_receipt_display_compact_payment_method(): void
    {
        $tx = $this->createTransactionWithCart('TRANSFER', 'Transfer Bank Mandiri', 'RESEP TUNAI');

        $controller = new PrintController();
        $receiptHtml = $controller->receipt($tx->id)->render();
        $fullReceiptHtml = $controller->fullReceipt($tx->id)->render();

        foreach ([$receiptHtml, $fullReceiptHtml] as $html) {
            $this->assertStringContainsString('summary-table', $html);
            $this->assertStringContainsString('Metode', $html);
            $this->assertStringContainsString('TRANSFER MANDIRI', $html);
            $this->assertStringNotContainsString('Transfer Bank Mandiri', $html);
        }

        // Verifikasi juga cabang ongkir + metode CASH agar tidak bertabrakan layout-nya.
        $cashShippingTx = $this->createTransactionWithCart('CASH', null, 'HV/OTC');
        $cashShippingTx->update([
            'has_doctor_shipping_fee' => true,
            'doctor_shipping_fee' => 15000,
            'doctor_shipping_payment_method' => 'QRIS',
            'doctor_shipping_bank_name' => 'Bank BCA',
        ]);

        $shippingReceiptHtml = $controller->receipt($cashShippingTx->id)->render();
        $this->assertStringContainsString('Ongkir (QRIS BCA)', $shippingReceiptHtml);
        $this->assertStringContainsString('<td class="summary-label nowrap">Metode</td>', $shippingReceiptHtml);
        $this->assertStringContainsString('CASH', $shippingReceiptHtml);
    }

    public function test_escpos_commands_include_compact_32_char_payment_method_row(): void
    {
        $tx = $this->createTransactionWithCart('QRIS', 'BCA');
        $tx->load(['transactions.medicine', 'patients', 'doctors', 'user']);

        $controller = new SalesController();
        $method = new \ReflectionMethod($controller, 'buildEscPos');
        $method->setAccessible(true);

        $commands = $method->invoke($controller, $tx);
        $joined = implode('', $commands);

        $this->assertStringContainsString("Metode                  QRIS BCA\n", $joined);
    }

    public function test_full_receipt_handles_jasa_and_legacy_string_amounts_without_error(): void
    {
        $controller = new PrintController();

        // 1. Transaksi JASA dengan obat & embalase string kosong serta dokter null
        $jasaWithMed = $this->createTransactionWithCart('CASH', null, 'JASA');
        DB::table('medicine_transactions')->where('id', $jasaWithMed->id)->update([
            'service_invoice_type' => 'UPDS',
            'paid' => '-',
            'changes' => '-',
        ]);
        DB::table('medicine_cart')->where('transaction_id', $jasaWithMed->id)->update([
            'embalase' => '',
        ]);
        DB::table('transaction_services')->insert([
            'medicine_transaction_id' => $jasaWithMed->id,
            'service_name' => 'Cek Tensi',
            'price' => 15000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $jasaReceiptHtml = $controller->receipt($jasaWithMed->id)->render();
        $jasaHtml = $controller->fullReceipt($jasaWithMed->id)->render();
        $this->assertStringContainsString('PARACETAMOL 500MG', $jasaReceiptHtml);
        $this->assertStringContainsString('Cek Tensi', $jasaReceiptHtml);
        $this->assertStringContainsString('PARACETAMOL 500MG', $jasaHtml);
        $this->assertStringContainsString('Cek Tensi', $jasaHtml);
        $this->assertStringContainsString('40,000', $jasaHtml);

        // 2. Transaksi JASA murni (tanpa obat sama sekali)
        $jasaOnly = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'JASA',
            'service_invoice_type' => 'UPDS',
            'transaction_code' => '2611500099',
            'subtotal' => 20000,
            'discount' => 0,
            'paid' => 20000,
            'changes' => 0,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        DB::table('transaction_services')->insert([
            'medicine_transaction_id' => $jasaOnly->id,
            'service_name' => 'Konsultasi Apoteker',
            'price' => 20000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $jasaOnlyReceipt = $controller->receipt($jasaOnly->id)->render();
        $jasaOnlyFull = $controller->fullReceipt($jasaOnly->id)->render();
        $this->assertStringContainsString('Konsultasi Apoteker', $jasaOnlyReceipt);
        $this->assertStringContainsString('Konsultasi Apoteker', $jasaOnlyFull);
    }
}
