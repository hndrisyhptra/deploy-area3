<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Dokumentasi Endpoint HTTP IMPACT</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.36.0/swagger-ui.css">
    <style>
        body { margin: 0; background: #f1f5f9; color: #0f172a; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        .top { background: #0f172a; color: #fff; padding: 18px 24px; }
        .top-inner { max-width: 1200px; margin: auto; display: flex; gap: 16px; align-items: center; justify-content: space-between; }
        .top h1 { margin: 0; font-size: 20px; }
        .top p { margin: 5px 0 0; color: #cbd5e1; font-size: 13px; }
        .top a { color: #fff; font-size: 13px; text-decoration: none; border: 1px solid #475569; border-radius: 8px; padding: 8px 12px; white-space: nowrap; }
        #swagger-ui { max-width: 1200px; margin: 12px auto 48px; }
        .swagger-ui .topbar { display: none; }
        @media (max-width: 1240px) { #swagger-ui { margin: 12px; } }
        @media (max-width: 640px) { .top-inner { align-items: flex-start; } .top p { max-width: 240px; } }
    </style>
</head>
<body>
    <header class="top">
        <div class="top-inner">
            <div>
                <h1>Dokumentasi Endpoint HTTP IMPACT</h1>
                <p>Inventaris OpenAPI route HTTP aktif aplikasi.</p>
            </div>
            <a href="{{ route('dashboard') }}">Kembali ke aplikasi</a>
        </div>
    </header>
    <main id="swagger-ui" aria-label="Dokumentasi API interaktif"></main>
    <script src="https://unpkg.com/swagger-ui-dist@5.36.0/swagger-ui-bundle.js" crossorigin></script>
    <script src="https://unpkg.com/swagger-ui-dist@5.36.0/swagger-ui-standalone-preset.js" crossorigin></script>
    <script>
        window.ui = SwaggerUIBundle({
            url: @json(route('api-docs.spec')),
            dom_id: '#swagger-ui',
            deepLinking: true,
            displayRequestDuration: true,
            filter: true,
            docExpansion: 'none',
            persistAuthorization: false,
            validatorUrl: null,
            presets: [SwaggerUIBundle.presets.apis, SwaggerUIStandalonePreset],
            layout: 'StandaloneLayout',
            requestInterceptor: (request) => {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
                if (csrf && !request.url.includes('/api/webhook/')) {
                    request.headers['X-CSRF-TOKEN'] = csrf;
                    request.headers['X-Requested-With'] = 'XMLHttpRequest';
                }
                return request;
            }
        });
    </script>
</body>
</html>
