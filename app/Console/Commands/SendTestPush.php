<?php

namespace App\Console\Commands;

use App\Models\PushMessage;
use App\Models\User;
use App\Services\Push\PushNotifier;
use Illuminate\Console\Command;

class SendTestPush extends Command
{
    protected $signature = 'push:test {user : username atau id_user}';

    protected $description = 'Kirim push notification uji ke semua perangkat aktif seorang user';

    public function handle(PushNotifier $notifier): int
    {
        $value = (string) $this->argument('user');
        $user = User::where('username', $value)->orWhere('id_user', ctype_digit($value) ? (int) $value : 0)->first();
        if (! $user) {
            $this->error('User tidak ditemukan.');

            return self::FAILURE;
        }

        $message = $notifier->notify([$user], [
            'category' => PushMessage::CATEGORY_TEST,
            'event_type' => 'test',
            'title' => 'Tes notifikasi IMPACT',
            'body' => 'Jika pesan ini muncul, push notification di perangkat Anda sudah aktif.',
            'url' => url('/dashboard'),
        ])->first();

        $this->info($message
            ? "Pesan #{$message->getKey()} dicatat untuk {$user->name} (status: {$message->status}). Pantau di menu Log Push."
            : 'Pesan tidak tercatat. Periksa log aplikasi.');

        return self::SUCCESS;
    }
}
