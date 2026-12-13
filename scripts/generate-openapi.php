<?php

/**
 * Build a route-complete OpenAPI inventory from `php artisan route:list --json`.
 * The output is JSON, which is also valid YAML 1.2 and can be served as
 * resources/docs/openapi.yaml.
 */

$input = stream_get_contents(STDIN);
$routes = json_decode($input, true);

if (!is_array($routes)) {
    fwrite(STDERR, "Input route:list JSON tidak valid.\n");
    exit(1);
}

$paths = [];
$excluded = [];
$routeCount = 0;

$labels = [
    'admin' => 'admin', 'approval' => 'persetujuan', 'assign' => 'penugasan', 'assignment' => 'penugasan',
    'baut' => 'BAUT', 'boq' => 'BOQ', 'cad' => 'CAD', 'category' => 'kategori', 'center' => 'pusat', 'closing' => 'closing',
    'dashboard' => 'dasbor', 'data' => 'data', 'delete' => 'hapus', 'designator' => 'designator',
    'document' => 'dokumen', 'download' => 'unduhan', 'evidence' => 'eviden', 'evidences' => 'eviden', 'eviden' => 'eviden',
    'export' => 'ekspor', 'file' => 'berkas', 'gis' => 'GIS', 'golive' => 'GoLive', 'history' => 'riwayat',
    'ihld' => 'IHLD', 'import' => 'impor', 'inbox' => 'kotak masuk', 'instalasi' => 'instalasi',
    'kendala' => 'kendala', 'kml' => 'KML', 'lact' => 'LACT', 'lop' => 'LOP', 'map' => 'peta',
    'matrix' => 'matriks', 'monitoring' => 'monitoring', 'notification' => 'notifikasi', 'notifications' => 'notifikasi',
    'package' => 'paket', 'password' => 'kata sandi', 'permission' => 'izin', 'pid' => 'PID',
    'project' => 'proyek', 'projects' => 'proyek', 'profile' => 'profil', 'pt2' => 'PT2', 'pt3' => 'PT3',
    'region' => 'wilayah', 'report' => 'laporan', 'review' => 'pemeriksaan', 'role' => 'peran', 'sdi' => 'SDI',
    'stage' => 'tahap', 'status' => 'status', 'survey' => 'survei', 'surveyor' => 'surveyor', 'template' => 'template',
    'teknisi' => 'teknisi', 'timeline' => 'linimasa', 'tracking' => 'pelacakan', 'user' => 'pengguna', 'users' => 'pengguna',
    'verification' => 'verifikasi', 'waspang' => 'Waspang', 'pt2-untsel' => 'PT2 UNTSEL', 'pt3-preparation' => 'persiapan PT3',
    'rekap' => 'rekap', 'progress' => 'progres', 'survey' => 'survei', 'bulk' => 'secara massal', 'untsel' => 'UNTSEL',
    'toggle' => 'ubah', 'active' => 'aktif', 'approval-center' => 'pusat persetujuan', 's-curve' => 'Kurva-S',
    'result' => 'hasil', 'files' => 'berkas', 'gis-cad' => 'GIS/CAD', 'map-monitoring' => 'peta monitoring',
    'material' => 'material', 'delivery' => 'pengiriman', 'preparation' => 'persiapan', 'finishing' => 'finishing',
    'measurement' => 'pengukuran', 'notification' => 'notifikasi', 'email' => 'email', 'auth' => 'autentikasi',
    'login' => 'login', 'logout' => 'logout', 'register' => 'registrasi', 'point' => 'titik', 'route' => 'rute',
    'boq' => 'BOQ', 'price' => 'harga', 'designators' => 'designator', 'packages' => 'paket', 'area' => 'area',
    'lop' => 'LOP', 'report-deployment' => 'laporan deployment', 'pm' => 'PM', 'tif' => 'TIF',
    'preview' => 'pratinjau', 'api-docs' => 'dokumentasi API', 'docs' => 'dokumentasi', 'confirm' => 'konfirmasi',
];

$actionLabels = [
    'index' => ['Menampilkan daftar', 'daftar'], 'show' => ['Menampilkan detail', 'detail'],
    'create' => ['Membuka formulir untuk membuat', 'formulir'], 'edit' => ['Membuka formulir untuk mengubah', 'formulir'],
    'store' => ['Menyimpan', 'data'], 'save' => ['Menyimpan', 'data'], 'update' => ['Memperbarui', 'data'],
    'destroy' => ['Menghapus', 'data'], 'delete' => ['Menghapus', 'data'], 'remove' => ['Menghapus', 'data'],
    'upload' => ['Mengunggah', 'berkas atau data'], 'import' => ['Mengimpor', 'data'], 'export' => ['Mengekspor', 'data'],
    'download' => ['Mengunduh', 'berkas'], 'approve' => ['Menyetujui', 'pengajuan atau data'],
    'reject' => ['Menolak', 'pengajuan atau data'], 'review' => ['Memeriksa', 'data atau pengajuan'],
    'verify' => ['Memverifikasi', 'data atau dokumen'], 'confirm' => ['Mengonfirmasi', 'data atau tindakan'],
    'assign' => ['Menetapkan penanggung jawab untuk', 'data'], 'reassign' => ['Mengganti penanggung jawab untuk', 'data'],
    'reset' => ['Mengatur ulang', 'data atau status'], 'toggle' => ['Mengubah status', 'data'], 'submit' => ['Mengirim', 'pengajuan atau data'],
    'generate' => ['Membuat', 'dokumen'], 'send' => ['Mengirim', 'data'], 'complete' => ['Menyelesaikan', 'proses'],
    'finish' => ['Menandai selesai', 'proses'], 'resume' => ['Melanjutkan', 'proses'], 'clear' => ['Mengosongkan', 'data'],
    'status' => ['Memeriksa status', 'proses'], 'timeline' => ['Melihat linimasa', 'proyek'], 'tracking' => ['Melihat progres', 'proyek'],
    'dashboard' => ['Menampilkan ringkasan', 'dasbor'], 'profile' => ['Melihat', 'profil'], 'history' => ['Melihat', 'riwayat'],
    'inbox' => ['Melihat', 'kotak masuk'], 'map' => ['Menampilkan', 'peta'],
    'template' => ['Mengunduh', 'template'], 'file' => ['Mengakses', 'berkas'], 'photo' => ['Melihat', 'foto'],
    'complete' => ['Menandai selesai', 'proses'], 'notifications' => ['Melihat', 'notifikasi'], 'destroy' => ['Menghapus', 'data'],
];

$splitWords = static function (string $value): array {
    $value = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $value);
    $value = strtolower(str_replace(['.', '/', '_', '-'], ' ', $value));
    return array_values(array_filter(preg_split('/[^a-z0-9-]+/', $value) ?: []));
};

$describeRoute = static function (string $method, string $name, string $uri, string $action) use ($labels, $actionLabels, $splitWords): array {
    $actionMethod = str_contains($action, '@') ? substr($action, strrpos($action, '@') + 1) : '';
    $actionWords = $splitWords($actionMethod);
    $nameWords = $splitWords($name);
    $pathWords = $splitWords(preg_replace('/\{[^}]+\}/', '', $uri));
    $allWords = array_values(array_unique(array_merge(array_reverse($nameWords), $actionWords, array_reverse($pathWords))));
    $special = match ([$uri, $method]) {
        ['login', 'get'] => ['Membuka halaman masuk', 'aplikasi', 'Buka halaman ini untuk masuk dengan akun Anda.'],
        ['login', 'post'] => ['Masuk ke', 'aplikasi', 'Kirim nama pengguna atau email dan kata sandi untuk memulai sesi.'],
        ['logout', 'post'] => ['Keluar dari', 'aplikasi', 'Gunakan operasi ini untuk mengakhiri sesi akun Anda.'],
        ['register', 'get'] => ['Membuka formulir pendaftaran', 'akun', 'Isi formulir ini untuk membuat akun baru.'],
        ['register', 'post'] => ['Mendaftarkan', 'akun baru', 'Kirim data pendaftaran yang diminta pada formulir.'],
        ['password', 'put'] => ['Mengubah', 'kata sandi', 'Kirim kata sandi saat ini dan kata sandi baru sesuai aturan pada halaman.'],
        ['', 'get'] => ['Membuka', 'halaman utama', 'Buka halaman utama aplikasi.'],
        default => null,
    };

    $verb = $special;

    foreach ($allWords as $word) {
        if ($verb !== null) {
            break;
        }
        if (isset($actionLabels[$word])) {
            $verb = $actionLabels[$word];
            break;
        }
    }

    if ($verb === null) {
        $verb = match ($method) {
            'get' => ['Menampilkan', 'informasi'], 'post' => ['Memproses', 'data'],
            'put', 'patch' => ['Memperbarui', 'data'], 'delete' => ['Menghapus', 'data'],
            default => ['Memproses', 'permintaan'],
        };
    }

    $subjectWords = array_values(array_filter($nameWords ?: $pathWords, static fn ($word) => !isset($actionLabels[$word]) && !in_array($word, ['api', 'web', 'admin'], true)));
    if ($subjectWords === []) {
        $subjectWords = array_values(array_filter($pathWords, static fn ($word) => !in_array($word, ['api', 'web', 'admin'], true)));
    }
    $contexts = array_values(array_filter($subjectWords, static fn ($word) => in_array($word, ['waspang', 'teknisi', 'surveyor', 'sdi', 'pm'], true)));
    $subjectWords = array_values(array_filter($subjectWords, static fn ($word) => !in_array($word, ['waspang', 'teknisi', 'surveyor', 'sdi', 'pm'], true)));
    $subjectWords = array_merge($subjectWords, $contexts);
    $subject = implode(' ', array_map(static fn ($word) => $labels[$word] ?? str_replace('-', ' ', $word), $subjectWords));
    if ($subject === '') {
        $subject = 'halaman utama';
    }

    [$verbText, $fallbackSubject] = $verb;
    if (isset($verb[2])) {
        $subject = $fallbackSubject;
    }
    $summary = ucfirst($verbText).' '.$subject;
    if (isset($verb[2])) {
        $description = $verb[2];
    } elseif (in_array($method, ['get', 'head'], true)) {
        $description = 'Gunakan operasi ini untuk '.mb_strtolower($verbText).' '.$subject.'. Aplikasi menampilkan informasi atau berkas yang dapat Anda akses.';
    } elseif ($method === 'delete') {
        $description = 'Gunakan operasi ini untuk '.mb_strtolower($verbText).' '.$subject.'. Pastikan data yang dipilih benar; izin dan keterkaitan data tetap diperiksa oleh aplikasi.';
    } else {
        $description = 'Gunakan operasi ini untuk '.mb_strtolower($verbText).' '.$subject.'. Aplikasi memeriksa data yang dikirim sebelum menjalankan tindakan.';
    }
    if (!isset($verb[2])) {
        $description .= ' Hak akses mengikuti peran, wilayah, dan penugasan akun Anda.';
    }

    return [$summary, $description];
};

foreach ($routes as $route) {
    $uri = trim((string) ($route['uri'] ?? ''), '/');
    if (str_contains($uri, 'telegram')) {
        $excluded[] = $uri;
        continue;
    }

    $path = $uri === '' ? '/' : '/'.$uri;
    $methods = explode('|', strtoupper((string) ($route['method'] ?? '')));
    $action = (string) ($route['action'] ?? '');
    $name = (string) ($route['name'] ?? '');
    $middleware = array_values(array_filter((array) ($route['middleware'] ?? [])));
    $parameters = [];

    preg_match_all('/\{([^}]+)\}/', $path, $matches);
    foreach ($matches[1] as $parameter) {
        $parameterName = rtrim($parameter, '?');
        $parameters[] = [
            'name' => $parameterName,
            'in' => 'path',
            'required' => true,
            'description' => 'Nilai parameter mengikuti identifier yang diterima route/controller.',
            'schema' => ['type' => 'string'],
        ];
    }

    foreach ($methods as $method) {
        $method = strtolower($method);
        // OpenAPI models HEAD through the corresponding GET operation.
        if ($method === 'head') {
            continue;
        }
        if (!in_array($method, ['get', 'post', 'put', 'patch', 'delete', 'options', 'trace'], true)) {
            continue;
        }

        $operationIdBase = $name !== '' ? $name : (trim($uri, '/') ?: 'root');
        $operationId = preg_replace('/[^A-Za-z0-9_]+/', '_', $method.'_'.$operationIdBase);
        $tag = match (true) {
            str_starts_with($uri, 'admin/') => 'Admin',
            str_starts_with($uri, 'auth/') || in_array($uri, ['login', 'logout', 'register', 'password', 'confirm-password', 'verify-email'], true) => 'Autentikasi dan profil',
            str_starts_with($uri, 'pm/') || str_starts_with($uri, 'sdi/') || str_contains($uri, 'dashboard') || str_contains($uri, 'monitoring') || str_contains($uri, 'report') || str_contains($uri, 'timeline') => 'Monitoring dan dashboard',
            str_starts_with($uri, 'waspang/') || str_starts_with($uri, 'teknisi/') || str_starts_with($uri, 'surveyor') || str_starts_with($uri, 'pt2') || str_starts_with($uri, 'pt3/') => 'Alur lapangan',
            str_contains($uri, 'closing') || str_contains($uri, 'baut') || str_contains($uri, 'lact') => 'Closing dan dokumen',
            str_contains($uri, 'gis-cad') || str_contains($uri, 'kml') => 'Integrasi GIS',
            default => 'Operasional dan data',
        };

        [$summary, $description] = $describeRoute($method, $name, $uri, $action);

        $operation = [
            'tags' => [$tag],
            'summary' => $summary,
            'description' => $description,
            'operationId' => $operationId,
            'x-laravel-route-name' => $name !== '' ? $name : null,
            'x-laravel-action' => $action,
            'x-laravel-middleware' => $middleware,
            'parameters' => $parameters,
            'responses' => [
                '200' => ['description' => 'Permintaan berhasil. Anda akan menerima halaman, data, berkas, atau hasil tindakan sesuai fungsi endpoint.'],
                'default' => ['description' => 'Jika permintaan tidak berhasil, aplikasi akan menampilkan pesan sesuai masalahnya, misalnya belum masuk, tidak memiliki akses, atau data belum sesuai.'],
            ],
        ];

        if (!in_array('guest', $middleware, true) && !in_array($uri, ['login', 'register'], true)) {
            $operation['security'] = [['WebSession' => []]];
        } else {
            $operation['security'] = [];
        }

        if (in_array($method, ['post', 'put', 'patch'], true)) {
            $operation['requestBody'] = [
                'required' => false,
                'description' => 'Kirim data yang diminta oleh formulir pada halaman terkait. Untuk unggah berkas, gunakan multipart/form-data. Permintaan dari browser juga perlu sesi login dan token CSRF yang valid.',
                'content' => [
                    'application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true]],
                    'application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'additionalProperties' => true]],
                    'multipart/form-data' => ['schema' => ['type' => 'object', 'additionalProperties' => true]],
                ],
            ];
        }

        $paths[$path][$method] = $operation;
        $routeCount++;
    }
}

ksort($paths);
foreach ($paths as &$operations) {
    ksort($operations);
}
unset($operations);

$spec = [
    'openapi' => '3.1.0',
    'info' => [
        'title' => 'IMPACT — Dokumentasi Endpoint HTTP',
        'version' => '1.1.0',
        'description' => 'Dokumentasi ini mencakup route halaman, formulir, unduhan, JSON/AJAX, dan endpoint internal aplikasi. Setiap operasi memakai ringkasan berbahasa Indonesia, disertai nama route, controller, middleware, serta parameter alamat. Empat route Telegram tidak dimasukkan sesuai ruang lingkup dokumentasi. Isian khusus setiap formulir mengikuti halaman dan aturan validasi endpoint tersebut.',
    ],
    'servers' => [['url' => '/', 'description' => 'Host aplikasi saat ini']],
    'tags' => array_map(static fn ($name) => ['name' => $name], [
        'Autentikasi dan profil', 'Admin', 'Operasional dan data', 'Alur lapangan',
        'Monitoring dan dashboard', 'Closing dan dokumen', 'Integrasi GIS',
    ]),
    'paths' => (object) $paths,
    'components' => [
        'securitySchemes' => [
            'WebSession' => [
                'type' => 'apiKey',
                'in' => 'cookie',
                'name' => 'laravel_session',
                'description' => 'Autentikasi memakai sesi web Laravel milik browser. Nama cookie dapat berbeda sesuai konfigurasi aplikasi.',
            ],
        ],
    ],
    'x-audit' => [
        'route-declarations' => count($routes),
        'documented-operations' => $routeCount,
        'excluded-telegram-route-declarations' => count($excluded),
        'generated-at' => gmdate(DATE_ATOM),
        'generator' => 'scripts/generate-openapi.php',
    ],
];

echo json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
