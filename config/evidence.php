<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Eviden foto wajib dari Kamera Live
    |--------------------------------------------------------------------------
    |
    | Bila aktif, foto eviden yang diunggah Mitra/Teknisi lewat route
    | lapangan (middleware `live.camera`) harus dihasilkan kamera aplikasi
    | IMPACT (resources/js/live-camera.js): EXIF Software "IMPACT Live
    | Camera" dan metadata capture (UserComment JSON). Berkas non-gambar
    | (PDF, .sor) tidak terpengaruh. Set false untuk rollback cepat tanpa
    | mengubah kode.
    |
    */

    'live_camera_required' => (bool) env('EVIDENCE_LIVE_CAMERA_REQUIRED', true),

];
