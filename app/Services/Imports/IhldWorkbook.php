<?php

namespace App\Services\Imports;

use App\Models\IhldLocation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IhldWorkbook
{
    public const HEADERS = [
        'Status Order' => 'status_order',
        'Tipe Desain' => 'tipe_desain',
        'Nama Proyek' => 'project_name',
        'iHLD LoP ID' => 'id_ihld',
        'Nama CFU' => 'nama_cfu',
        'Jenis Program' => 'jenis_program',
        'Batch Program' => 'batch',
        'Regional' => 'regional',
        'Witel' => 'witel',
        'Witel Lama' => 'witel_lama',
        'STO' => 'sto',
        'Capex per Port' => 'capex_per_port',
        'Port Plan' => 'port_plan',
        'Telkomsel Area' => 'telkomsel_area',
        'Telkomsel Regional' => 'telkomsel_regional',
        'Telkomsel Branch' => 'telkomsel_branch',
    ];

    private const TEXT_LIMITS = [
        'status_order' => 100, 'tipe_desain' => 150, 'nama_cfu' => 100,
        'jenis_program' => 255, 'regional' => 100, 'witel' => 100, 'witel_lama' => 100,
    ];

    private array $locations = [];

    public function __construct()
    {
        foreach (IhldLocation::all(['id', 'area_id', 'region', 'branch']) as $location) {
            $this->locations[IhldLocation::locationKey($location->area_id, $location->region, $location->branch)] = $location;
        }
    }

    public static function projectColumns(array $headers): ?array
    {
        if (array_intersect($headers, ['ihld lop id', 'telkomsel area', 'telkomsel regional', 'telkomsel branch']) === []) {
            return null;
        }

        $columns = array_change_key_case(self::HEADERS);

        return array_map(fn (string $heading) => $columns[$heading], array_intersect($headers, array_keys($columns)));
    }

    public function decode(array $row, bool $isPt2): array
    {
        $row = array_map(static function ($value): ?string {
            $text = trim((string) $value);

            return $text === '' || $text === '-' ? null : $text;
        }, $row);
        $location = $this->locations[IhldLocation::locationKey(
            $row['telkomsel_area'], $row['telkomsel_regional'], $row['telkomsel_branch'],
        )] ?? null;
        $errors = [];
        if (! $location) {
            $errors[] = 'Kombinasi Telkomsel Area, Telkomsel Regional, dan Telkomsel Branch tidak ditemukan di master wilayah.';
        }

        $design = $row['tipe_desain'] ?? '';
        if (preg_match('/^PT\s*([23])(?:[-\s]|$)/i', $design, $match) && $match[1] !== ($isPt2 ? '2' : '3')) {
            $errors[] = 'Tipe Desain berbeda dengan kategori project yang dipilih.';
        }

        $metadata = ['ihld_location_id' => $location?->id];
        foreach (self::TEXT_LIMITS as $column => $limit) {
            $metadata[$column] = $row[$column];
            if (mb_strlen((string) $metadata[$column]) > $limit) {
                $errors[] = array_search($column, self::HEADERS, true)." maksimal {$limit} karakter.";
            }
        }
        $metadata['capex_per_port'] = $row['capex_per_port'];
        if ($metadata['capex_per_port'] !== null && ! preg_match('/^\d{1,18}(\.\d{1,2})?$/D', $metadata['capex_per_port'])) {
            $errors[] = 'Capex per Port harus berupa angka nonnegatif dengan maksimal 2 desimal.';
        }
        $port = $row['port_plan'];
        $metadata['port_plan'] = $port === null ? null : (int) $port;
        if ($port !== null && (! ctype_digit($port) || $metadata['port_plan'] > 2147483647)) {
            $errors[] = 'Port Plan harus berupa bilangan bulat nonnegatif.';
        }
        foreach (['batch' => $isPt2 ? 100 : 255, 'sto' => 50] as $column => $limit) {
            if (mb_strlen((string) $row[$column]) > $limit) {
                $errors[] = array_search($column, self::HEADERS, true)." maksimal {$limit} karakter.";
            }
        }

        return [[
            'id_ihld' => $row['id_ihld'],
            'nama_lop' => $row['project_name'],
            'project_name' => $row['project_name'],
            'branch' => $location?->branch,
            'sto' => $row['sto'],
            'batch' => $row['batch'],
        ], $metadata, $errors];
    }

    public static function download(string $filename): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Import IHLD');
            $sheet->fromArray(array_keys(self::HEADERS), null, 'A1');
            $sheet->getStyle('A1:P1')->getFont()->setBold(true);
            $sheet->getStyle('D:D')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getDefaultColumnDimension()->setWidth(20);
            $sheet->freezePane('A2');
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
