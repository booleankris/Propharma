<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReceivingInvoiceRevision extends Model
{
    use HasFactory;

    protected $table = 'receiving_invoice_revisions';

    protected $fillable = [
        'receiving_details_id',
        'receiving_id',
        'order_id',
        'pharmacy_id',
        'creditor_code',
        'old_invoice_number',
        'new_invoice_number',
        'reason',
        'had_finance_payment',
        'synced_purchase_returns_count',
        'revised_by',
    ];

    protected $casts = [
        'had_finance_payment' => 'boolean',
        'synced_purchase_returns_count' => 'integer',
    ];

    public function receivingDetail()
    {
        return $this->belongsTo(ReceivingDetails::class, 'receiving_details_id');
    }

    public function reviser()
    {
        return $this->belongsTo(User::class, 'revised_by');
    }
}
