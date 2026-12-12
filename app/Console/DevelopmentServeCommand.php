<?php

namespace App\Console;

use Illuminate\Foundation\Console\ServeCommand;

class DevelopmentServeCommand extends ServeCommand
{
    protected function serverCommand(): array
    {
        $command = parent::serverCommand();
        $options = [];

        // PHP menerapkan batas multipart sebelum request diteruskan ke Laravel.
        // Permintaan PT2 dapat berisi 16 foto redaman berukuran penuh.
        foreach (['upload_max_filesize' => 64, 'post_max_size' => 384] as $key => $minimumMiB) {
            $currentBytes = ini_parse_quantity((string) ini_get($key));
            if ($currentBytes > 0 && $currentBytes < $minimumMiB * 1048576) {
                $options[] = '-d';
                $options[] = $key.'='.$minimumMiB.'M';
            }
        }

        array_splice($command, 1, 0, $options);

        return $command;
    }
}
