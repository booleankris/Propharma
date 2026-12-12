<?php

namespace Tests\Unit;

use App\Models\Creditor;
use App\Models\Medicines;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\Pharmacies;
use App\Models\ReceivingItems;
use App\Services\SuratPesananFormatter;
use Illuminate\Support\Collection;
use Tests\TestCase;

class SuratPesananUnitTest extends TestCase
{
    private function makeOrderItem(array $overrides = [], ?bool $receiptIsPack = null): OrderItems
    {
        $creditor = new Creditor([
            'code' => 'PBF-001',
            'name' => 'FERTOMULIA PRATAMA, PT',
            'address' => 'BALIKPAPAN',
            'phone' => '0542-123456',
        ]);

        $medicine = new Medicines([
            'id' => $overrides['medicine_id'] ?? 10,
            'name' => $overrides['medicine_name'] ?? '-BALSEM LANG 20G',
            'type' => $overrides['type'] ?? 'REGULER',
            'packaging' => $overrides['packaging'] ?? 'BOX',
            'unit' => $overrides['unit'] ?? 'PCS',
            'component' => $overrides['component'] ?? '-',
            'dosage' => $overrides['dosage'] ?? '',
        ]);
        $medicine->setRelation('creditors', collect());
        $medicine->setRelation('composition', (object) ['name' => $overrides['composition_name'] ?? '-']);

        $item = new OrderItems([
            'id' => $overrides['id'] ?? 1,
            'order_items_code' => $overrides['order_items_code'] ?? 'SP-R-2612/000263-9',
            'creditor_code' => 'PBF-001',
            'pack' => $overrides['pack'] ?? 0,
            'quantity' => $overrides['quantity'] ?? 1,
        ]);
        $item->setRelation('medicines', $medicine);
        $item->setRelation('creditors', $creditor);

        $receivingItems = collect();
        if ($receiptIsPack !== null) {
            $receivingItems = collect([
                new ReceivingItems([
                    'qty_received' => $overrides['quantity'] ?? 1,
                    'receipt_is_pack' => $receiptIsPack,
                ]),
            ]);
        }
        $item->setRelation('receivingItems', $receivingItems);

        return $item;
    }

    private function makePharmacy(): Pharmacies
    {
        return new Pharmacies([
            'name' => 'SAHABAT PMI',
            'address' => 'Jl. Palang Merah No.16 B',
            'phone' => '081257586588',
            'pharmacist' => 'apt. Nurlina Muliani, S.Farm., M. Farm',
            'pharmacist_permit' => '12440004111020004',
            'permit' => '503/15.7/100/SIPA/100.20',
            'city' => 'Samarinda',
        ]);
    }

    public function test_resolved_unit_label_follows_ordered_pack_flag_and_receipt_override(): void
    {
        $eceranItem = $this->makeOrderItem(['pack' => 0, 'packaging' => 'BOX', 'unit' => 'PCS']);
        $utuhItem = $this->makeOrderItem(['pack' => 1, 'packaging' => 'BOX', 'unit' => 'PCS']);
        $fallbackUnitOnly = $this->makeOrderItem(['pack' => 1, 'packaging' => '', 'unit' => 'PCS']);
        $fallbackPackOnly = $this->makeOrderItem(['pack' => 0, 'packaging' => 'BOTOL', 'unit' => '']);

        $this->assertSame('PCS', $eceranItem->resolvedUnitLabel());
        $this->assertSame('BOX', $utuhItem->resolvedUnitLabel());
        $this->assertSame('PCS', $fallbackUnitOnly->resolvedUnitLabel());
        $this->assertSame('BOTOL', $fallbackPackOnly->resolvedUnitLabel());

        $receivedUtuhFromEceranOrder = $this->makeOrderItem(['pack' => 0, 'packaging' => 'BOX', 'unit' => 'PCS'], true);
        $this->assertSame('BOX', $receivedUtuhFromEceranOrder->resolvedReceiptUnitLabel());
    }

    public function test_print_spb_and_final_views_display_unit_instead_of_packaging_when_pack_is_zero(): void
    {
        $pharmacy = $this->makePharmacy();
        $order = new Order(['code' => '2612OR0001']);

        $grouped = new Collection([
            'REGULER' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['id' => 1, 'pack' => 0, 'medicine_name' => '-BALSEM LANG 20G', 'packaging' => 'BOX', 'unit' => 'PCS'], false),
                    $this->makeOrderItem(['id' => 2, 'pack' => 1, 'medicine_name' => 'AMOXICILLIN 500MG', 'packaging' => 'BOX', 'unit' => 'TAB'], true),
                ]),
            ]),
            'PREKURSOR' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['id' => 3, 'type' => 'PREKURSOR', 'pack' => 0, 'medicine_name' => 'PSEUDOEFEDRIN', 'packaging' => 'BOX', 'unit' => 'STRIP'], false),
                ]),
            ]),
            'OBAT-OBAT TERTENTU (OOT)' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['id' => 4, 'type' => 'OBAT-OBAT TERTENTU (OOT)', 'pack' => 0, 'medicine_name' => 'TRAMADOL', 'packaging' => 'BOX', 'unit' => 'AMP'], false),
                ]),
            ]),
            'NARKOTIKA_5' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['id' => 5, 'type' => 'NARKOTIKA', 'pack' => 0, 'medicine_name' => 'MST CONTINUS', 'packaging' => 'BOX', 'unit' => 'TAB'], false),
                ]),
            ]),
            'PSIKOTROPIKA' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['id' => 6, 'type' => 'PSIKOTROPIKA', 'pack' => 0, 'medicine_name' => 'ALPRAZOLAM', 'packaging' => 'BOX', 'unit' => 'TAB'], false),
                ]),
            ]),
        ]);

        $spbHtml = view('orders.printSPB', [
            'order' => $order,
            'date' => '12 Desember 2026',
            'grouped' => $grouped,
            'pharmacy' => $pharmacy,
            'logoBase64' => 'data:image/png;base64,iVBORw0KGgo=',
            'signatureBase64' => null,
        ])->render();

        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?-BALSEM LANG 20G(?:(?!<\/tr>).)*?1\s*\(Satu\)(?:(?!<\/tr>).)*?<td[^>]*>\s*PCS\s*<\/td>/s', $spbHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?AMOXICILLIN 500MG(?:(?!<\/tr>).)*?1\s*\(Satu\)(?:(?!<\/tr>).)*?<td[^>]*>\s*BOX\s*<\/td>/s', $spbHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?PSEUDOEFEDRIN(?:(?!<\/tr>).)*?<td[^>]*>\s*STRIP\s*<\/td>/s', $spbHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?TRAMADOL(?:(?!<\/tr>).)*?1\s*\(satu\)\s*AMP<\/td>/s', $spbHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?MST CONTINUS(?:(?!<\/tr>).)*?1\s*\(satu\)\s*TAB<\/td>/s', $spbHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?ALPRAZOLAM(?:(?!<\/tr>).)*?1\s*\(satu\)\s*TAB<\/td>/s', $spbHtml);

        $spbFinalHtml = view('orders.printSPBFinal', [
            'order' => $order,
            'date' => '12 Desember 2026',
            'grouped' => $grouped,
            'pharmacy' => $pharmacy,
            'logoBase64' => 'data:image/png;base64,iVBORw0KGgo=',
            'signatureBase64' => null,
        ])->render();

        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?-BALSEM LANG 20G(?:(?!<\/tr>).)*?1\s*\(Satu\)(?:(?!<\/tr>).)*?<td[^>]*>\s*PCS\s*<\/td>/s', $spbFinalHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?AMOXICILLIN 500MG(?:(?!<\/tr>).)*?1\s*\(Satu\)(?:(?!<\/tr>).)*?<td[^>]*>\s*BOX\s*<\/td>/s', $spbFinalHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?PSEUDOEFEDRIN(?:(?!<\/tr>).)*?<td[^>]*>\s*STRIP\s*<\/td>/s', $spbFinalHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?TRAMADOL(?:(?!<\/tr>).)*?1\s*\(satu\)\s*AMP<\/td>/s', $spbFinalHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?MST CONTINUS(?:(?!<\/tr>).)*?1\s*\(satu\)\s*TAB<\/td>/s', $spbFinalHtml);
        $this->assertMatchesRegularExpression('/<tr>(?:(?!<\/tr>).)*?ALPRAZOLAM(?:(?!<\/tr>).)*?1\s*\(satu\)\s*TAB<\/td>/s', $spbFinalHtml);
    }

    public function test_dot_matrix_formatter_uses_unit_when_pack_is_zero(): void
    {
        $pharmacy = $this->makePharmacy();
        $order = new Order(['code' => '2612OR0001']);

        $grouped = new Collection([
            'REGULER' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['pack' => 0, 'medicine_name' => '-BALSEM LANG 20G', 'packaging' => 'BOX', 'unit' => 'PCS']),
                ]),
            ]),
            'PREKURSOR' => new Collection([
                'PBF-001' => new Collection([
                    $this->makeOrderItem(['type' => 'PREKURSOR', 'pack' => 0, 'medicine_name' => 'PSEUDOEFEDRIN', 'packaging' => 'BOX', 'unit' => 'STRIP']),
                ]),
            ]),
        ]);

        $output = SuratPesananFormatter::build($order, $pharmacy, $grouped, '12 Desember 2026');

        $this->assertStringContainsString('1 (Satu) PCS', $output);
        $this->assertStringContainsString('STRIP', $output);
        $this->assertStringNotContainsString('1 (Satu) BOX', $output);
    }
}
