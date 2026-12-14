<?php

use App\Support\BuildVersion;

require __DIR__.'/../app/Support/BuildVersion.php';

echo 'IMPACT Build '.BuildVersion::stamp(__DIR__.'/../bootstrap/cache').PHP_EOL;
