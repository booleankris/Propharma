<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItems extends Model
{
    use HasFactory;

    protected $table = 'order_items';

    public function outgoingMovements()
    {
        return $this->hasMany(OrderItemMovement::class, 'source_item_id');
    }

    public function incomingMovement()
    {
        return $this->hasOne(OrderItemMovement::class, 'target_item_id');
    }

    protected $fillable = [
        'order_items_code',
        'order_id',
        'medicine_id',
        'creditor_code',
        'branch_creditor_code',
        'creditor_updated_by',
        'creditor_set_by_role',
        'creditor_updated_at',
        'pack',
        'price',
        'quantity',
        'original_quantity',
        'total',
        'original_total',
        'note',
        'status'
    ];

    public function creditorUpdater()
    {
        return $this->belongsTo(User::class, 'creditor_updated_by');
    }

    public function branchCreditor()
    {
        return $this->belongsTo(Creditor::class, 'branch_creditor_code', 'code');
    }

    public function medicines()
    {
        return $this->belongsTo(Medicines::class, 'medicine_id');
    }

    public function orders()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function receivingItems()
    {
        return $this->hasMany(ReceivingItems::class, 'order_items_id');
    }

    public function receiving_items()
    {
        return $this->hasOne(ReceivingItems::class, 'order_items_id');
    }

    public function creditors()
    {
        return $this->belongsTo(Creditor::class, 'creditor_code', 'code');
    }

    /**
     * Resolve display unit for this order item based on ordered packaging mode (Utuh vs Eceran).
     */
    public function resolvedUnitLabel(?bool $isPackOverride = null): string
    {
        $isPack = $isPackOverride !== null ? $isPackOverride : ((int) ($this->pack ?? 0) === 1);
        $packaging = trim((string) ($this->medicines?->packaging ?? ''));
        $unit = trim((string) ($this->medicines?->unit ?? ''));

        if ($isPack) {
            return $packaging !== '' ? $packaging : ($unit !== '' ? $unit : '-');
        }

        return $unit !== '' ? $unit : ($packaging !== '' ? $packaging : '-');
    }

    /**
     * Resolve display unit for finalized/received SPB using the persisted receipt pack flag when available.
     */
    public function resolvedReceiptUnitLabel(): string
    {
        $firstReceipt = $this->relationLoaded('receivingItems')
            ? $this->receivingItems->first()
            : $this->receivingItems()->first();

        $override = ($firstReceipt && $firstReceipt->receipt_is_pack !== null)
            ? (bool) $firstReceipt->receipt_is_pack
            : null;

        return $this->resolvedUnitLabel($override);
    }
}
