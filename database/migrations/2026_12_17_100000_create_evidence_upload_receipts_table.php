<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda terima unggahan eviden dari antrean offline (PWA).
 *
 * Setiap permintaan antrean membawa X-Idempotency-Key. Bila HP mengirim
 * ulang permintaan yang sama (respons hilang, app crash, sinyal putus),
 * server mengembalikan hasil yang tersimpan alih-alih membuat eviden ganda.
 * Tabel aditif; tidak mengubah tabel eviden yang ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evidence_upload_receipts')) {
            throw new RuntimeException('Tabel evidence_upload_receipts sudah ada. Periksa ledger migrasi sebelum melanjutkan.');
        }

        Schema::create('evidence_upload_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('idempotency_key', 64);
            $table->string('route_name', 120)->nullable();
            $table->string('status', 20)->default('processing');
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'evidence_upload_receipts_user_key_unique');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('evidence_upload_receipts')->where('created_at', '>=', now()->subDays(7))->exists()) {
            throw new RuntimeException('Masih ada tanda terima unggahan 7 hari terakhir. Rollback dapat membuat unggahan ulang dari HP tercatat ganda.');
        }

        Schema::dropIfExists('evidence_upload_receipts');
    }
};
