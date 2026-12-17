<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Push notification (FCM Web Push) + log pengiriman.
 *
 * - push_devices    : token FCM per perangkat/browser yang mengizinkan notifikasi.
 * - push_messages   : satu baris per penerima per notifikasi (tugas, reminder
 *                     SLA, eskalasi L1–L4) — sekaligus log yang dipantau.
 * - push_deliveries : hasil kirim ke tiap perangkat (FCM message id / error).
 *
 * Semua tabel aditif.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['push_devices', 'push_messages', 'push_deliveries'] as $table) {
            if (Schema::hasTable($table)) {
                throw new RuntimeException("Tabel {$table} sudah ada. Periksa ledger migrasi sebelum melanjutkan.");
            }
        }

        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->text('token');
            $table->char('token_hash', 64)->unique();
            $table->string('platform', 20)->nullable();
            $table->boolean('standalone')->default(false);
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 120)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at'], 'push_devices_user_active');
        });

        Schema::create('push_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('category', 20);
            $table->string('event_type', 60);
            $table->string('level', 4)->nullable();
            $table->string('title', 160);
            $table->string('body', 500);
            $table->string('url', 500)->nullable();
            $table->string('lop_type', 4)->nullable();
            $table->unsignedBigInteger('lop_id')->nullable();
            $table->string('dedupe_key', 190)->nullable()->unique();
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('devices_total')->default(0);
            $table->unsignedSmallInteger('devices_sent')->default(0);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'push_messages_status_created');
            $table->index(['user_id', 'created_at'], 'push_messages_user_created');
            $table->index(['lop_type', 'lop_id'], 'push_messages_lop');
            $table->index(['category', 'level', 'created_at'], 'push_messages_category_level');
        });

        Schema::create('push_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('push_message_id');
            $table->unsignedBigInteger('push_device_id');
            $table->string('status', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('provider_message_id', 190)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('attempted_at');

            $table->index('push_message_id', 'push_deliveries_message');
            $table->index(['push_device_id', 'attempted_at'], 'push_deliveries_device');
        });
    }

    public function down(): void
    {
        if (DB::table('push_messages')->exists()) {
            throw new RuntimeException('Log push sudah berisi data. Ekspor/backup log sebelum rollback.');
        }

        Schema::dropIfExists('push_deliveries');
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_devices');
    }
};
