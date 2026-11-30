<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('receiving_invoice_revisions')) {
            return;
        }

        Schema::create('receiving_invoice_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->index();
            $table->unsignedBigInteger('receiving_id')->nullable()->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('pharmacy_id')->nullable()->index();
            $table->string('creditor_code', 50)->nullable()->index();
            $table->string('old_invoice_number', 150)->nullable();
            $table->string('new_invoice_number', 150);
            $table->string('reason', 255);
            $table->boolean('had_finance_payment')->default(false);
            $table->unsignedInteger('synced_purchase_returns_count')->default(0);
            $table->unsignedBigInteger('revised_by')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receiving_invoice_revisions');
    }
};
