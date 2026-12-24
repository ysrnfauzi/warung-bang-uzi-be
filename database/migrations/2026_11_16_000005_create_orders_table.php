<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 20)->unique();
            $table->foreignId('dining_table_id')->nullable()->constrained('dining_tables');
            $table->foreignId('cashier_id')->nullable()->constrained('users');
            $table->enum('channel', ['qr_meja', 'kasir']);
            $table->enum('order_type', ['makan_ditempat', 'bungkus']);
            $table->string('customer_name', 100);
            $table->string('customer_phone', 20)->nullable();
            $table->enum('status', [
                'menunggu_pembayaran', 'dibayar', 'diproses', 'siap', 'selesai', 'dibatalkan', 'kedaluwarsa',
            ]);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('total', 12, 2);
            $table->string('notes', 255)->nullable();
            $table->char('device_token', 32)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'paid_at']);   // layar dapur
            $table->index('created_at');            // laporan harian & daftar order kasir
        });

        // Counter nomor urut harian untuk order_code (UZIYYMMDD-NNNN), aman dari race condition
        // dengan SELECT ... FOR UPDATE di dalam transaksi.
        Schema::create('order_sequences', function (Blueprint $table) {
            $table->date('seq_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_sequences');
        Schema::dropIfExists('orders');
    }
};
