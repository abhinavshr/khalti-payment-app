<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('pidx')->unique()->nullable();
            $table->string('transaction_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->decimal('fee', 10, 2)->nullable();
            $table->string('status'); // initiated, completed, failed, refunded
            $table->string('purchase_order_id');
            $table->string('purchase_order_name');
            $table->json('customer_info')->nullable();
            $table->json('khalti_response')->nullable();
            $table->string('refund_pidx')->nullable();
            $table->text('refund_remarks')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
