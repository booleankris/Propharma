<?php

namespace Tests\Unit;

use App\Exports\Report\BankSalesExport;
use App\Exports\Report\BankSalesSheetExport;
use PHPUnit\Framework\TestCase;

class BankSalesReconciliationTest extends TestCase
{
    public function test_recap_and_detail_sheets_reconcile_with_transaction_discounts(): void
    {
        // Mock transactions for QRIS BNI
        $item1 = (object) [
            'id' => 1,
            'quantity' => 10,
            'item_price' => 7453.44, // raw HNA
            'total_price' => 100000,
            'discount' => 10000,
            'final_price' => 90000, // 90,000 net after item discount
            'status' => 1,
            'cart_type' => null,
            'medicine' => (object) ['code' => 'MED001', 'name' => 'OBAT A'],
        ];

        $item2 = (object) [
            'id' => 2,
            'quantity' => 5,
            'item_price' => 20000,
            'total_price' => 120000,
            'discount' => 0,
            'final_price' => 120000,
            'status' => 1,
            'cart_type' => null,
            'medicine' => (object) ['code' => 'MED002', 'name' => 'OBAT B'],
        ];

        // Trx 1: Subtotal items = 90k + 120k = 210k. Trx discount = 15k. Net = 195k.
        $trx1 = (object) [
            'id' => 101,
            'pharmacy_id' => 1,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'transaction_code' => 'TRX001',
            'transaction_type' => 'UPDS',
            'payment_method' => 'qris',
            'transfer_bank_name' => 'BNI',
            'subtotal' => 210000,
            'discount' => 15000,
            'paid' => 195000,
            'patients' => (object) ['name' => 'Pasien 1'],
            'doctors' => (object) ['name' => 'Dokter 1'],
            'user' => (object) ['name' => 'Kasir 1'],
            'shift_logs' => (object) ['shift_name' => 'Pagi'],
            'shift_logs_id' => 1,
            'transactions' => collect([$item1, $item2]),
        ];

        $item3 = (object) [
            'id' => 3,
            'quantity' => 2,
            'item_price' => 25000,
            'total_price' => 60000,
            'discount' => 5000,
            'final_price' => 55000,
            'status' => 1,
            'cart_type' => null,
            'medicine' => (object) ['code' => 'MED003', 'name' => 'OBAT C'],
        ];

        // Trx 2: Subtotal items = 55k. Trx discount = 0. Net = 55k.
        $trx2 = (object) [
            'id' => 102,
            'pharmacy_id' => 1,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'transaction_code' => 'TRX002',
            'transaction_type' => 'HV/OTC',
            'payment_method' => 'qris',
            'transfer_bank_name' => 'BNI',
            'subtotal' => 55000,
            'discount' => 0,
            'paid' => 55000,
            'patients' => (object) ['name' => 'Pasien 2'],
            'doctors' => (object) ['name' => 'Dokter 2'],
            'user' => (object) ['name' => 'Kasir 1'],
            'shift_logs' => (object) ['shift_name' => 'Pagi'],
            'shift_logs_id' => 1,
            'transactions' => collect([$item3]),
        ];

        $transactions = collect([$trx1, $trx2]);

        // 1. Test summarizeTransactions (used by Recap Sheet)
        $refMethod = new \ReflectionMethod(BankSalesExport::class, 'summarizeTransactions');
        $refMethod->setAccessible(true);
        $summary = $refMethod->invoke(null, $transactions);

        // Expected figures:
        // Item totals: 90,000 + 120,000 + 55,000 = 265,000
        // Trx discounts: 15,000 + 0 = 15,000
        // Net: 265,000 - 15,000 = 250,000
        // Total Qty: 10 + 5 + 2 = 17
        $this->assertSame(2, $summary['struk_count']);
        $this->assertEquals(17, $summary['qty_sum']);
        $this->assertSame(265000, $summary['gross_sum']);
        $this->assertSame(15000, $summary['discount_sum']);
        $this->assertSame(250000, $summary['net_sum']);
        $this->assertSame($summary['gross_sum'] - $summary['discount_sum'], $summary['net_sum']);

        // 2. Test Detail Sheet buildDetailRows
        $detailSheet = new BankSalesSheetExport(
            1,
            '2026-10-16',
            '2026-10-16',
            'SAHABAT PMI',
            '',
            null,
            'semua',
            'QRIS BNI',
            false,
            [],
            $transactions
        );

        $buildMethod = new \ReflectionMethod(BankSalesSheetExport::class, 'buildDetailRows');
        $buildMethod->setAccessible(true);
        $detailRows = $buildMethod->invoke($detailSheet);

        // Header: row 0
        // Trx1 items: row 1 (OBAT A), row 2 (OBAT B)
        // Trx1 discount: row 3 ([DISKON TRANSAKSI])
        // Trx2 items: row 4 (OBAT C)
        // Summary row 1: row 5 (SUBTOTAL ITEM QRIS BNI)
        // Summary row 2: row 6 (TOTAL DISKON TRANSAKSI)
        // Summary row 3: row 7 (TOTAL NETTO QRIS BNI)

        $this->assertCount(8, $detailRows);

        // Check [DISKON TRANSAKSI] row
        $discRow = $detailRows[3];
        $this->assertSame('[DISKON TRANSAKSI]', $discRow[5]);
        $this->assertSame(0, $discRow[6]); // Qty
        $this->assertSame(-15000, $discRow[9]); // Total Item

        // Check footer rows
        $subtotalItemRow = $detailRows[5];
        $this->assertSame('SUBTOTAL ITEM QRIS BNI', $subtotalItemRow[1]);
        $this->assertEquals(17, $subtotalItemRow[6]); // Qty
        $this->assertSame(15000, $subtotalItemRow[8]); // Item discounts (10k + 5k)
        $this->assertSame(265000, $subtotalItemRow[9]); // Matches summary gross_sum!

        $totalTrxDiscRow = $detailRows[6];
        $this->assertSame('TOTAL DISKON TRANSAKSI', $totalTrxDiscRow[1]);
        $this->assertSame(-15000, $totalTrxDiscRow[9]); // Matches summary discount_sum!

        $totalNettoRow = $detailRows[7];
        $this->assertSame('TOTAL NETTO QRIS BNI', $totalNettoRow[1]);
        $this->assertEquals(17, $totalNettoRow[6]); // Qty
        $this->assertSame(30000, $totalNettoRow[8]); // Total discounts (15k item + 15k trx)
        $this->assertSame(250000, $totalNettoRow[9]); // Matches summary net_sum!

        // Assert exact reconciliation between recap and detail:
        $this->assertSame($summary['gross_sum'], $subtotalItemRow[9]);
        $this->assertSame($summary['discount_sum'], abs($totalTrxDiscRow[9]));
        $this->assertSame($summary['net_sum'], $totalNettoRow[9]);
    }

    public function test_recap_sheet_includes_total_kas_total_bank_and_total_keseluruhan(): void
    {
        $allBanksData = [
            'CASH' => [
                'struk_count' => 50,
                'qty_sum' => 120,
                'gross_sum' => 1500000,
                'discount_sum' => 50000,
                'net_sum' => 1450000,
            ],
            'KREDIT' => [
                'struk_count' => 10,
                'qty_sum' => 30,
                'gross_sum' => 500000,
                'discount_sum' => 0,
                'net_sum' => 500000,
            ],
            'TRANSFER BCA' => [
                'struk_count' => 5,
                'qty_sum' => 15,
                'gross_sum' => 350000,
                'discount_sum' => 10000,
                'net_sum' => 340000,
            ],
            'QRIS MANDIRI' => [
                'struk_count' => 8,
                'qty_sum' => 20,
                'gross_sum' => 200000,
                'discount_sum' => 5000,
                'net_sum' => 195000,
            ],
            'DEBIT BRI' => [
                'struk_count' => 2,
                'qty_sum' => 5,
                'gross_sum' => 100000,
                'discount_sum' => 0,
                'net_sum' => 100000,
            ],
            'BELUM BAYAR' => [
                'struk_count' => 1,
                'qty_sum' => 2,
                'gross_sum' => 25000,
                'discount_sum' => 0,
                'net_sum' => 25000,
            ],
        ];

        $sheet = new BankSalesSheetExport(
            1,
            '2026-10-16',
            '2026-10-16',
            'SAHABAT PMI',
            '',
            null,
            'semua',
            null,
            true, // isRecap
            $allBanksData,
            []
        );

        $buildMethod = new \ReflectionMethod(BankSalesSheetExport::class, 'buildRecapRows');
        $buildMethod->setAccessible(true);
        $rows = $buildMethod->invoke($sheet);

        // Header: row 0
        // Data: row 1 (CASH), row 2 (KREDIT), row 3 (TRANSFER BCA), row 4 (QRIS MANDIRI), row 5 (DEBIT BRI), row 6 (BELUM BAYAR)
        // Summary row 1: row 7 (TOTAL KAS)
        // Summary row 2: row 8 (TOTAL MANDIRI)
        // Summary row 3: row 9 (TOTAL BCA)
        // Summary row 4: row 10 (TOTAL BRI)
        // Summary row 5: row 11 (TOTAL BANK)
        // Summary row 6: row 12 (TOTAL KESELURUHAN)
        // Summary row 7: row 13 (TOTAL JASA & ONGKIR)
        $this->assertCount(14, $rows);

        $totalKasRow = $rows[7];
        $this->assertSame('', $totalKasRow[0]);
        $this->assertSame('TOTAL KAS', $totalKasRow[1]);
        $this->assertSame(50, $totalKasRow[2]); // Struk
        $this->assertEquals(120, $totalKasRow[3]); // Qty
        $this->assertSame(1500000, $totalKasRow[4]); // Gross
        $this->assertSame(50000, $totalKasRow[5]); // Discount
        $this->assertSame(1450000, $totalKasRow[6]); // Net
        // 100% same as CASH data
        $this->assertSame($allBanksData['CASH']['struk_count'], $totalKasRow[2]);
        $this->assertSame($allBanksData['CASH']['net_sum'], $totalKasRow[6]);

        // Total per jenis bank (QRIS MANDIRI)
        $totalMandiriRow = $rows[8];
        $this->assertSame('', $totalMandiriRow[0]);
        $this->assertSame('TOTAL MANDIRI', $totalMandiriRow[1]);
        $this->assertSame($allBanksData['QRIS MANDIRI']['struk_count'], $totalMandiriRow[2]);
        $this->assertEquals($allBanksData['QRIS MANDIRI']['qty_sum'], $totalMandiriRow[3]);
        $this->assertSame($allBanksData['QRIS MANDIRI']['gross_sum'], $totalMandiriRow[4]);
        $this->assertSame($allBanksData['QRIS MANDIRI']['discount_sum'], $totalMandiriRow[5]);
        $this->assertSame($allBanksData['QRIS MANDIRI']['net_sum'], $totalMandiriRow[6]);

        // Total per jenis bank (TRANSFER BCA)
        $totalBcaRow = $rows[9];
        $this->assertSame('TOTAL BCA', $totalBcaRow[1]);
        $this->assertSame($allBanksData['TRANSFER BCA']['struk_count'], $totalBcaRow[2]);
        $this->assertSame($allBanksData['TRANSFER BCA']['gross_sum'], $totalBcaRow[4]);
        $this->assertSame($allBanksData['TRANSFER BCA']['net_sum'], $totalBcaRow[6]);

        // Total per jenis bank (DEBIT BRI)
        $totalBriRow = $rows[10];
        $this->assertSame('TOTAL BRI', $totalBriRow[1]);
        $this->assertSame($allBanksData['DEBIT BRI']['struk_count'], $totalBriRow[2]);
        $this->assertSame($allBanksData['DEBIT BRI']['gross_sum'], $totalBriRow[4]);
        $this->assertSame($allBanksData['DEBIT BRI']['net_sum'], $totalBriRow[6]);

        // Urutan baris total & jenis bank tanpa transaksi (BNI, BTN) tidak ditampilkan
        $summaryLabels = array_map(fn ($row) => $row[1], array_slice($rows, 7));
        $this->assertSame([
            'TOTAL KAS',
            'TOTAL MANDIRI',
            'TOTAL BCA',
            'TOTAL BRI',
            'TOTAL BANK',
            'TOTAL KESELURUHAN',
            'TOTAL JASA & ONGKIR',
        ], $summaryLabels);

        $totalBankRow = $rows[11];
        $this->assertSame('', $totalBankRow[0]);
        $this->assertSame('TOTAL BANK', $totalBankRow[1]);
        // Bank = TRANSFER BCA (5) + QRIS MANDIRI (8) + DEBIT BRI (2) = 15 struk
        $this->assertSame(15, $totalBankRow[2]);
        $this->assertEquals(40, $totalBankRow[3]); // Qty: 15 + 20 + 5 = 40
        $this->assertSame(650000, $totalBankRow[4]); // Gross: 350k + 200k + 100k
        $this->assertSame(15000, $totalBankRow[5]); // Discount: 10k + 5k + 0
        $this->assertSame(635000, $totalBankRow[6]); // Net: 340k + 195k + 100k

        // Total Bank wajib sama dengan penjumlahan seluruh Total per jenis bank
        $bankRows = [$totalMandiriRow, $totalBcaRow, $totalBriRow];
        for ($col = 2; $col <= 6; $col++) {
            $this->assertSame(
                $totalBankRow[$col],
                array_sum(array_column($bankRows, $col)),
                "Kolom {$col}: Total per jenis bank harus sama dengan TOTAL BANK"
            );
        }

        $totalKeseluruhanRow = $rows[12];
        $this->assertSame('', $totalKeseluruhanRow[0]);
        $this->assertSame('TOTAL KESELURUHAN', $totalKeseluruhanRow[1]);
        // Total Kas + Total Bank = Total Keseluruhan
        $this->assertSame($totalKasRow[2] + $totalBankRow[2], $totalKeseluruhanRow[2]);
        $this->assertEquals($totalKasRow[3] + $totalBankRow[3], $totalKeseluruhanRow[3]);
        $this->assertSame($totalKasRow[4] + $totalBankRow[4], $totalKeseluruhanRow[4]);
        $this->assertSame($totalKasRow[5] + $totalBankRow[5], $totalKeseluruhanRow[5]);
        $this->assertSame($totalKasRow[6] + $totalBankRow[6], $totalKeseluruhanRow[6]);
        $this->assertSame(2085000, $totalKeseluruhanRow[6]); // 1,450,000 + 635,000
    }

    public function test_recap_bank_totals_group_all_payment_methods_of_the_same_bank(): void
    {
        $allBanksData = [
            'CASH' => [
                'struk_count' => 4, 'qty_sum' => 10, 'gross_sum' => 400000, 'discount_sum' => 0, 'net_sum' => 400000,
            ],
            'KREDIT' => [
                'struk_count' => 3, 'qty_sum' => 9, 'gross_sum' => 300000, 'discount_sum' => 0, 'net_sum' => 300000,
            ],
            'BELUM BAYAR' => [
                'struk_count' => 1, 'qty_sum' => 2, 'gross_sum' => 25000, 'discount_sum' => 0, 'net_sum' => 25000,
            ],
            'TRANSFER MANDIRI' => [
                'struk_count' => 2, 'qty_sum' => 4, 'gross_sum' => 100000, 'discount_sum' => 1000, 'net_sum' => 99000,
            ],
            'DEBIT MANDIRI' => [
                'struk_count' => 3, 'qty_sum' => 6, 'gross_sum' => 150000, 'discount_sum' => 2000, 'net_sum' => 148000,
            ],
            'QRIS MANDIRI' => [
                'struk_count' => 5, 'qty_sum' => 10, 'gross_sum' => 250000, 'discount_sum' => 3000, 'net_sum' => 247000,
            ],
            'TRANSFER BNI' => [
                'struk_count' => 0, 'qty_sum' => 0, 'gross_sum' => 0, 'discount_sum' => 0, 'net_sum' => 0,
            ],
            'QRIS BTN' => [
                'struk_count' => 1, 'qty_sum' => 2, 'gross_sum' => 50000, 'discount_sum' => 0, 'net_sum' => 50000,
            ],
        ];

        $sheet = new BankSalesSheetExport(
            1,
            '2026-10-16',
            '2026-10-16',
            'SAHABAT PMI',
            '',
            null,
            'semua',
            null,
            true, // isRecap
            $allBanksData,
            []
        );

        $buildMethod = new \ReflectionMethod(BankSalesSheetExport::class, 'buildRecapRows');
        $buildMethod->setAccessible(true);
        $rows = $buildMethod->invoke($sheet);

        // MANDIRI digabung dari TRANSFER + DEBIT + QRIS, BNI tanpa transaksi tidak ditampilkan.
        $summaryLabels = array_map(fn ($row) => $row[1], array_slice($rows, 9));
        $this->assertSame([
            'TOTAL KAS',
            'TOTAL MANDIRI',
            'TOTAL BTN',
            'TOTAL BANK',
            'TOTAL KESELURUHAN',
            'TOTAL JASA & ONGKIR',
        ], $summaryLabels);

        $totalKasRow = $rows[9];
        $this->assertSame('TOTAL KAS', $totalKasRow[1]);
        $this->assertSame(4, $totalKasRow[2]);

        $totalMandiriRow = $rows[10];
        $this->assertSame(10, $totalMandiriRow[2]); // 2 + 3 + 5 struk
        $this->assertEquals(20, $totalMandiriRow[3]); // 4 + 6 + 10 qty
        $this->assertSame(500000, $totalMandiriRow[4]); // 100k + 150k + 250k
        $this->assertSame(6000, $totalMandiriRow[5]); // 1k + 2k + 3k
        $this->assertSame(494000, $totalMandiriRow[6]); // 99k + 148k + 247k

        $totalBtnRow = $rows[11];
        $this->assertSame(1, $totalBtnRow[2]);
        $this->assertEquals(2, $totalBtnRow[3]);
        $this->assertSame(50000, $totalBtnRow[4]);
        $this->assertSame(0, $totalBtnRow[5]);
        $this->assertSame(50000, $totalBtnRow[6]);

        // Total Bank = TOTAL MANDIRI + TOTAL BTN (KREDIT & BELUM BAYAR tidak ikut)
        $totalBankRow = $rows[12];
        $this->assertSame('TOTAL BANK', $totalBankRow[1]);
        $this->assertSame($totalMandiriRow[2] + $totalBtnRow[2], $totalBankRow[2]);
        $this->assertEquals($totalMandiriRow[3] + $totalBtnRow[3], $totalBankRow[3]);
        $this->assertSame($totalMandiriRow[4] + $totalBtnRow[4], $totalBankRow[4]);
        $this->assertSame($totalMandiriRow[5] + $totalBtnRow[5], $totalBankRow[5]);
        $this->assertSame($totalMandiriRow[6] + $totalBtnRow[6], $totalBankRow[6]);
        $this->assertSame(544000, $totalBankRow[6]);

        // Total keseluruhan = kas + bank
        $totalKeseluruhanRow = $rows[13];
        $this->assertSame(944000, $totalKeseluruhanRow[6]); // 400k + 544k
    }

    public function test_resolve_bank_bucket_maps_payment_label_to_bank_name(): void
    {
        $this->assertSame('MANDIRI', BankSalesSheetExport::resolveBankBucket('TRANSFER MANDIRI'));
        $this->assertSame('MANDIRI', BankSalesSheetExport::resolveBankBucket('DEBIT MANDIRI'));
        $this->assertSame('MANDIRI', BankSalesSheetExport::resolveBankBucket('QRIS MANDIRI'));
        $this->assertSame('MANDIRI', BankSalesSheetExport::resolveBankBucket('METODE TIDAK TERCATAT MANDIRI'));
        $this->assertSame('BCA', BankSalesSheetExport::resolveBankBucket('qris bca'));
        $this->assertSame('BNI', BankSalesSheetExport::resolveBankBucket('TRANSFER BNI'));
        $this->assertSame('BRI', BankSalesSheetExport::resolveBankBucket('DEBIT BRI'));
        $this->assertSame('BTN', BankSalesSheetExport::resolveBankBucket('TRANSFER BTN'));
        $this->assertSame('LAINNYA', BankSalesSheetExport::resolveBankBucket('TRANSFER LAINNYA'));
        $this->assertSame('LAINNYA', BankSalesSheetExport::resolveBankBucket('TRANSFER'));
    }

    public function test_kinerja_omzet_calculation_matches_bank_sales_export_cash_and_bank(): void
    {
        // Sample transactions simulating Shift 2 on 2026-11-05
        $trxCash = (object) [
            'id' => 201,
            'transaction_code' => 'TRX201',
            'transaction_type' => 'HV/OTC',
            'payment_method' => 'cash',
            'transfer_bank_name' => null,
            'subtotal' => 16140000,
            'discount' => 0,
            'created_at' => \Illuminate\Support\Carbon::parse('2026-11-05 10:00:00'),
            'updated_at' => \Illuminate\Support\Carbon::parse('2026-11-05 10:00:00'),
            'transactions' => collect([
                (object) [
                    'quantity' => 10,
                    'item_price' => 1614000,
                    'discount' => 0,
                    'final_price' => 16140000,
                    'status' => 1,
                    'cart_type' => null,
                ]
            ]),
        ];

        $trxQris = (object) [
            'id' => 202,
            'transaction_code' => 'TRX202',
            'transaction_type' => 'UPDS',
            'payment_method' => 'qris',
            'transfer_bank_name' => 'BNI',
            'subtotal' => 28585000,
            'discount' => 66000,
            'created_at' => \Illuminate\Support\Carbon::parse('2026-11-05 11:00:00'),
            'updated_at' => \Illuminate\Support\Carbon::parse('2026-11-05 11:00:00'),
            'transactions' => collect([
                (object) [
                    'quantity' => 5,
                    'item_price' => 5717000,
                    'discount' => 0,
                    'final_price' => 28585000,
                    'status' => 1,
                    'cart_type' => null,
                ]
            ]),
        ];

        $trxTransfer = (object) [
            'id' => 203,
            'transaction_code' => 'TRX203',
            'transaction_type' => 'RESEP TUNAI',
            'payment_method' => 'transfer',
            'transfer_bank_name' => 'BNI',
            'subtotal' => 11989000,
            'discount' => 4000,
            'created_at' => \Illuminate\Support\Carbon::parse('2026-11-05 12:00:00'),
            'updated_at' => \Illuminate\Support\Carbon::parse('2026-11-05 12:00:00'),
            'transactions' => collect([
                (object) [
                    'quantity' => 2,
                    'item_price' => 5994500,
                    'discount' => 0,
                    'final_price' => 11989000,
                    'status' => 1,
                    'cart_type' => null,
                ]
            ]),
        ];

        $trxKredit = (object) [
            'id' => 204,
            'transaction_code' => 'TRX204',
            'transaction_type' => 'RESEP KREDIT',
            'debtor_id' => 10,
            'payment_method' => 'cash',
            'transfer_bank_name' => null,
            'subtotal' => 5094499,
            'discount' => 0,
            'created_at' => \Illuminate\Support\Carbon::parse('2026-11-05 13:00:00'),
            'updated_at' => \Illuminate\Support\Carbon::parse('2026-11-05 13:00:00'),
            'transactions' => collect([
                (object) [
                    'quantity' => 1,
                    'item_price' => 5094499,
                    'discount' => 0,
                    'final_price' => 5094499,
                    'status' => 1,
                    'cart_type' => null,
                ]
            ]),
        ];

        $transactions = collect([$trxCash, $trxQris, $trxTransfer, $trxKredit]);

        // 1. Calculate using BankSalesExport
        $bankExportCash = 0;
        $bankExportBank = 0;
        $bankExportKredit = 0;

        foreach ($transactions as $trx) {
            $cat = BankSalesExport::resolveCategory($trx);
            $typeGroup = \App\Exports\Report\LiphExport::TYPE_MAP[$trx->transaction_type][0] ?? 'tunai';
            $amt = BankSalesExport::calculateTransactionAmount($trx);

            if ($typeGroup === 'kredit') {
                $bankExportKredit += $amt;
            } elseif ($cat === 'CASH') {
                $bankExportCash += $amt;
            } elseif ($cat !== 'BELUM BAYAR') {
                $bankExportBank += $amt;
            }
        }

        $this->assertEquals(16140000, $bankExportCash);
        // Bank = (28,585,000 - 66,000) + (11,989,000 - 4,000) = 28,519,000 + 11,985,000 = 40,504,000
        $this->assertEquals(40504000, $bankExportBank);
        $this->assertEquals(5094499, $bankExportKredit);

        // 2. Simulate KinerjaOmzetService processing
        $days = [
            '2026-11-05' => [
                'sales' => [
                    'cash' => ['morning' => 0, 'evening' => 0],
                    'bank' => ['morning' => 0, 'evening' => 0],
                    'credit' => ['morning' => [], 'evening' => []],
                    'returns' => ['morning' => 0, 'evening' => 0],
                ],
            ],
        ];

        foreach ($transactions as $transaction) {
            $effectiveAt = $transaction->created_at;
            $date = \App\Support\FinanceShift::operationalDate($effectiveAt);
            $shift = \App\Support\FinanceShift::key($effectiveAt);
            $amount = BankSalesExport::calculateTransactionAmount($transaction);
            $typeGroup = \App\Exports\Report\LiphExport::TYPE_MAP[$transaction->transaction_type][0] ?? 'tunai';

            if ($typeGroup === 'kredit') {
                $debtorId = (int) ($transaction->debtor_id ?? 0);
                $days[$date]['sales']['credit'][$shift][$debtorId] = ($days[$date]['sales']['credit'][$shift][$debtorId] ?? 0) + $amount;
            } else {
                $category = BankSalesExport::resolveCategory($transaction);
                $catUpper = strtoupper(trim((string) $category));

                if (in_array($catUpper, ['CASH', 'TUNAI'], true)) {
                    $days[$date]['sales']['cash'][$shift] += $amount;
                } elseif ($catUpper !== 'BELUM BAYAR' && $catUpper !== 'KREDIT') {
                    $days[$date]['sales']['bank'][$shift] += $amount;
                }
            }
        }

        // Verify Kinerja Omzet matches BankSalesExport 100%
        $this->assertEquals($bankExportCash, $days['2026-11-05']['sales']['cash']['morning']);
        $this->assertEquals($bankExportBank, $days['2026-11-05']['sales']['bank']['morning']);
        $this->assertEquals($bankExportKredit, $days['2026-11-05']['sales']['credit']['morning'][10]);
    }

    public function test_recap_sheet_displays_jasa_and_ongkir_as_non_accumulated_notes(): void
    {
        $allBanksData = [
            'CASH' => [
                'struk_count' => 3,
                'qty_sum' => 17,
                'gross_sum' => 42000,
                'discount_sum' => 0,
                'net_sum' => 42000,
                'jasa_note_sum' => 250000,
                'shipping_note_sum' => 0,
            ],
            'QRIS BNI' => [
                'struk_count' => 1,
                'qty_sum' => 11,
                'gross_sum' => 27000,
                'discount_sum' => 0,
                'net_sum' => 27000,
                'jasa_note_sum' => 0,
                'shipping_note_sum' => 15000,
            ],
        ];

        $sheet = new BankSalesSheetExport(
            1,
            '2026-11-26',
            '2026-11-26',
            'SAHABAT MULAWARMAN',
            '',
            null,
            'semua',
            null,
            true,
            $allBanksData,
            []
        );

        $buildMethod = new \ReflectionMethod(BankSalesSheetExport::class, 'buildRecapRows');
        $buildMethod->setAccessible(true);
        $rows = $buildMethod->invoke($sheet);

        $this->assertSame(['No', 'Pembayaran', 'Jumlah Struk', 'Total Qty Obat', 'Subtotal Kotor', 'Diskon Transaksi', 'Total Netto'], $rows[0]);
        $this->assertCount(7, $rows[1]);
        $this->assertSame(42000, $rows[1][6]);
        $this->assertSame(27000, $rows[2][6]);

        $totalKeseluruhan = $rows[count($rows) - 2];
        $this->assertSame('TOTAL KESELURUHAN', $totalKeseluruhan[1]);
        $this->assertSame(69000, $totalKeseluruhan[6]);

        // Baris paling bawah adalah TOTAL JASA & ONGKIR (terpisah & tidak mengubah Total Keseluruhan)
        $noteRow = end($rows);
        $this->assertSame('TOTAL JASA & ONGKIR', $noteRow[1]);
        $this->assertSame('Jasa: 250.000', $noteRow[5]);
        $this->assertSame('Ongkir: 15.000', $noteRow[6]);
    }

    public function test_detail_sheet_shows_ongkir_in_total_item_column_without_accumulating_into_total(): void
    {
        $item = (object) [
            'id' => 1,
            'quantity' => 1,
            'item_price' => 50000,
            'total_price' => 50000,
            'discount' => 0,
            'final_price' => 50000,
            'status' => 1,
            'cart_type' => null,
            'medicine' => (object) ['code' => 'MED010', 'name' => 'OBAT MANDIRI'],
        ];

        $trx = (object) [
            'id' => 201,
            'pharmacy_id' => 1,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'transaction_code' => '26112230602',
            'transaction_type' => 'UPDS',
            'payment_method' => 'transfer',
            'transfer_bank_name' => 'Mandiri',
            'subtotal' => 50000,
            'discount' => 0,
            'paid' => 50000,
            'has_doctor_shipping_fee' => 1,
            'doctor_shipping_fee' => 11000,
            'doctor_shipping_payment_method' => 'transfer',
            'doctor_shipping_bank_name' => 'Mandiri',
            'patients' => (object) ['name' => 'NY. DINA'],
            'doctors' => null,
            'user' => (object) ['name' => 'Kasir 1'],
            'shift_logs' => (object) ['shift_name' => 'Pagi'],
            'shift_logs_id' => 1,
            'transactions' => collect([$item]),
        ];

        $detailSheet = new BankSalesSheetExport(
            1,
            '2026-11-30',
            '2026-11-30',
            'SAHABAT',
            '',
            null,
            'semua',
            'TRANSFER MANDIRI',
            false,
            [],
            collect([$trx]),
            [$trx]
        );

        $buildMethod = new \ReflectionMethod(BankSalesSheetExport::class, 'buildDetailRows');
        $buildMethod->setAccessible(true);
        $detailRows = $buildMethod->invoke($detailSheet);

        $ongkirRow = collect($detailRows)->first(
            fn ($row) => is_array($row) && ($row[5] ?? '') === '[CATATAN ONGKIR - Tidak Diakumulasikan]'
        );

        $this->assertNotNull($ongkirRow);
        $this->assertSame(0, $ongkirRow[6]);
        $this->assertSame(11000, $ongkirRow[7]);
        $this->assertSame(11000, $ongkirRow[9]);

        $totalRow = end($detailRows);
        $this->assertSame('TOTAL TRANSFER MANDIRI', $totalRow[1]);
        $this->assertSame(50000, $totalRow[9]);
    }
}
