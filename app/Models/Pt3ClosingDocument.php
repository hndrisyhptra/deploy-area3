<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Pt3ClosingDocument extends Model
{
    public const TITLES = [
        'baut' => 'Berita Acara Uji Terima',
        'lact' => 'Laporan Commissioning Test',
    ];

    public const FIELDS = [
        'project' => 'Nama proyek / pekerjaan',
        'contract' => 'Nomor dan tanggal kontrak',
        'order' => 'Nomor dan tanggal surat pesanan',
        'mitra' => 'Perusahaan pelaksana',
        'number' => 'Nomor dokumen',
        'place' => 'Tempat penandatanganan',
        'date' => 'Tanggal dokumen',
        'signer_tif' => 'Nama penanda tangan InfraNexia',
        'position_tif' => 'Jabatan / NIK penanda tangan InfraNexia',
        'signer_mitra' => 'Nama penanda tangan Mitra',
        'position_mitra' => 'Jabatan / NIK penanda tangan Mitra',
        'notes' => 'Catatan hasil pemeriksaan',
        'changes' => 'Kronologi tambah / kurang pekerjaan',
        'redesign' => 'Catatan redesign',
    ];

    public const LACT_FIELDS = [
        'nik_waspang' => 'NIK Waspang',
        'ct_specification' => 'Pelaksanaan sesuai spesifikasi',
        'ct_ut' => 'Kelayakan diajukan Uji Terima',
        'redesign_date' => 'Tanggal berita acara redesign',
        'redesign_order_value' => 'Nilai BOQ Order',
        'redesign_initial_ports' => 'Port awal',
        'redesign_initial_cpp' => 'CPP awal',
        'redesign_value' => 'Nilai BOQ Redesign (termasuk prelim)',
        'redesign_ports' => 'Port redesign',
        'redesign_prelim' => 'Nilai prelim',
        'redesign_cpp' => 'CPP redesign',
        'signer_telkomsel' => 'Nama penanda tangan Telkomsel',
        'position_telkomsel' => 'Jabatan penanda tangan Telkomsel',
    ];

    public const LACT_CHOICES = [
        'ct_specification' => ['completed' => 'Telah selesai sesuai spesifikasi', 'incomplete' => 'Belum selesai sesuai spesifikasi'],
        'ct_ut' => ['eligible' => 'Dapat diterima dan layak', 'ineligible' => 'Tidak dapat diterima dan tidak layak'],
    ];

    public const ATTACHMENTS = [
        'ut' => 'Eviden Hasil Uji Terima',
        'work' => 'Eviden Pekerjaan',
        'odc' => 'ODC / ODP',
        'pole' => 'Eviden Tiang',
        'accessories' => 'Eviden Aksesori dan Pelabelan',
        'otdr' => 'Hasil Ukur OTDR',
        'opm' => 'Hasil Ukur OPM',
        'opm_form' => 'Form Data Pengukuran OPM',
        'abd' => 'As Built Drawing (ABD)',
        'mancore' => 'Mancore',
        'kml' => 'Peta KML',
        'redesign' => 'BOQ / Peta Redesign',
        'other' => 'Dokumen Pendukung Lainnya',
    ];

    public const MAX_PHOTOS = 60;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'field_values' => 'array',
            'photos' => 'array',
            'generated_photos' => 'array',
            'generated_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function lop(): BelongsTo
    {
        return $this->belongsTo(Lop::class, 'lop_id');
    }

    public static function actions(int $lopId, bool $canEdit, Collection $documents): array
    {
        $actions = [];
        $documents = $documents->keyBy('kind');
        foreach (self::TITLES as $kind => $title) {
            $generatedAt = $documents->get($kind)?->generated_at;
            if ($canEdit || $generatedAt) {
                $actions[] = [
                    'kind' => strtoupper($kind),
                    'title' => $title,
                    'editUrl' => $canEdit ? route('closing.pt3.word.edit', [$lopId, $kind]) : null,
                    'downloadUrl' => $generatedAt ? route('closing.pt3.word.download', [$lopId, $kind]) : null,
                    'generatedAt' => $generatedAt?->format('d M Y H:i'),
                ];
            }
        }

        return $actions;
    }
}
