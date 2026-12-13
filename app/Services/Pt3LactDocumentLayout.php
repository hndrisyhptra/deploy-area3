<?php

namespace App\Services;

use App\Models\Lop;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use NumberFormatter;
use PhpOffice\PhpWord\Element\Cell;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Table;

final class Pt3LactDocumentLayout
{
    private const WIDTH = 10000;

    private const TITLE = ['bold' => true, 'size' => 12];

    private const CENTER = ['alignment' => Jc::CENTER, 'spaceAfter' => 110];

    private const GRID = ['borderSize' => 4, 'borderColor' => '535353', 'cellMargin' => 55, 'layout' => Table::LAYOUT_FIXED];

    private const WORK_EVIDENCE = [
        'work' => 'Eviden Pekerjaan',
        'ut' => 'Eviden Hasil Uji Terima',
        'odc' => 'Eviden ODC / ODP',
        'pole' => 'Eviden Tiang',
    ];

    public function write(PhpWord $word, Lop $lop, array $fields, Collection $boq, array $photos, Collection $redesignBoq, Closure $prepareImage): void
    {
        $section = $this->portrait($word, $fields);
        $this->cover($section, $lop, $fields);
        $this->heading($section, 'DAFTAR ISI', true);
        $section->addText('DOKUMEN LAPORAN COMMISSIONING TEST (LACT)', self::TITLE, self::CENTER);
        foreach ([
            'Laporan Commissioning Test',
            'Hasil Ukur OPM & OTDR (End to End Sesuai SOW)',
            'Lampiran Mancore',
            'Berita Acara Lapangan & Dokumen Pendukung Lainnya',
        ] as $index => $label) {
            $section->addText(($index + 1).'. '.$label, ['bold' => true], [
                'spaceBefore' => $index === 0 ? 760 : 0, 'spaceAfter' => 170, 'indentation' => ['left' => 500],
            ]);
        }

        $this->report($section, $lop, $fields);
        $this->heading($section, 'BOQ COMMISSIONING TEST', true);
        $this->identity($section, $lop, $fields);
        $this->boqTable($section, $lop, $boq, 'comparison');
        $this->waspangSignature($section, $fields);

        foreach (self::WORK_EVIDENCE as $key => $label) {
            $this->photoPages($section, $lop, $fields, $label, $photos[$key] ?? [], 3, 6, $prepareImage);
        }
        $this->photoPages($section, $lop, $fields, 'Eviden OTDR', $photos['otdr'] ?? [], 1, 1, $prepareImage);
        foreach ($this->accessoryGroups($photos['accessories'] ?? []) as [$label, $items]) {
            $this->photoPages($section, $lop, $fields, $label, $items, 3, 6, $prepareImage);
        }
        $this->photoPages($section, $lop, $fields, 'Eviden Hasil Ukur OPM', $photos['opm'] ?? [], 2, 4, $prepareImage);
        $this->photoPages($section, $lop, $fields, 'Data Pengukuran OPM', $photos['opm_form'] ?? [], 1, 1, $prepareImage,
            subtitle: 'PROJECT OUTSIDE PLANT FIBER OPTIC');

        // Drawings retain their own title blocks and use a full A3 landscape sheet.
        if (! empty($photos['abd'])) {
            foreach ($photos['abd'] as $drawing) {
                $sheet = $word->addSection([
                    'paperSize' => 'A3', 'orientation' => 'landscape',
                    'marginTop' => 450, 'marginBottom' => 450, 'marginLeft' => 450, 'marginRight' => 450,
                ]);
                // A blank header/footer prevents the previous portrait section from being inherited.
                $sheet->addHeader();
                $sheet->addFooter();
                $frame = $sheet->addTable(['layout' => Table::LAYOUT_FIXED])->addRow(null, ['cantSplit' => true]);
                $panel = $frame->addCell(22800);
                $panel->addText('AS BUILT DRAWING', self::TITLE, self::CENTER);
                $this->photo($panel, $drawing, 1080, 630, $prepareImage, 2800);
            }
            if ($this->hasSupportingPages($fields, $photos, $redesignBoq)) {
                $section = $this->portrait($word, $fields);
            }
        }

        $newPortrait = ! empty($photos['abd']);
        foreach (['mancore' => 'Mancore', 'kml' => 'KML'] as $key => $label) {
            if (! empty($photos[$key])) {
                $this->photoPages($section, $lop, $fields, $label, $photos[$key], 1, 1, $prepareImage, firstBreak: ! $newPortrait);
                $newPortrait = false;
            }
        }
        if ($this->hasRedesign($fields, $photos, $redesignBoq)) {
            $this->redesignMinutes($section, $lop, $fields, ! $newPortrait);
            [$planMaps, $redesignMaps] = collect($photos['redesign'] ?? [])->partition(fn (array $photo) =>
                preg_match('/\bplan\b/i', $photo['caption'] ?? '') && ! preg_match('/\bredesign\b/i', $photo['caption'] ?? ''));
            $this->designAppendix($section, $lop, 'plan', $boq, $planMaps->values(), $prepareImage);
            $this->designAppendix($section, $lop, 'redesign', $redesignBoq, $redesignMaps->values(), $prepareImage);
            $newPortrait = false;
        }
        if (filled($fields['changes'] ?? null)) {
            $this->heading($section, 'BERITA ACARA KRONOLOGI TAMBAH / KURANG PEKERJAAN', ! $newPortrait);
            $this->identity($section, $lop, $fields);
            $section->addText($fields['changes']);
            $this->waspangSignature($section, $fields);
            $newPortrait = false;
        }
        $this->photoPages($section, $lop, $fields, 'Dokumen Pendukung Lainnya', $photos['other'] ?? [],
            2, 4, $prepareImage, firstBreak: ! $newPortrait);
    }

    private function portrait(PhpWord $word, array $fields): Section
    {
        $section = $word->addSection([
            'paperSize' => 'A4', 'marginTop' => 1200, 'marginBottom' => 920,
            'marginLeft' => 950, 'marginRight' => 950, 'headerHeight' => 470,
        ]);
        $header = $section->addHeader()->addTable()->addRow();
        $header->addCell(5000)->addImage(resource_path('documents/pt3/infranexia.jpg'), ['width' => 94]);
        $right = $header->addCell(5000, ['valign' => 'center']);
        if (str_contains(mb_strtolower($fields['mitra']), 'telkom akses')) {
            $right->addImage(resource_path('documents/pt3/telkom-akses.png'), ['width' => 102, 'alignment' => Jc::RIGHT]);
        } else {
            $right->addText($fields['mitra'], ['bold' => true, 'size' => 9], ['alignment' => Jc::RIGHT]);
        }
        $section->addFooter()->addPreserveText('{PAGE}', ['size' => 9], ['alignment' => Jc::CENTER]);

        return $section;
    }

    private function cover(Section $section, Lop $lop, array $fields): void
    {
        $this->heading($section, 'LAPORAN COMMISSIONING TEST', false);
        $section->addText('(LACT)', self::TITLE, self::CENTER);
        $this->identity($section, $lop, $fields);
        $section->addTextBreak(5);
        $section->addImage(resource_path('documents/pt3/infranexia.jpg'), ['width' => 300, 'alignment' => Jc::CENTER]);
        $section->addText('ANTARA', ['bold' => true], ['spaceBefore' => 1460] + self::CENTER);
        foreach (['PT TELKOM INFRASTRUKTUR INDONESIA', 'DENGAN', $fields['mitra']] as $line) {
            $section->addText($line, ['bold' => true], ['spaceBefore' => 180] + self::CENTER);
        }
    }

    private function report(Section $section, Lop $lop, array $fields): void
    {
        $this->heading($section, 'LAPORAN COMMISSIONING TEST', true);
        $this->identity($section, $lop, $fields);
        $date = CarbonImmutable::parse($fields['date'])->locale('id');
        $section->addText('Pada hari ini '.$this->formalDate($date).', yang bertanda tangan di bawah ini:');
        $this->metadata($section, [
            'Nama' => $fields['signer_mitra'] ?? null,
            'NIK' => $fields['nik_waspang'] ?? null,
            'Jabatan' => $fields['position_mitra'] ?? ('WASPANG '.$fields['mitra']),
        ], false);
        $section->addText('Sehubungan dengan '.$fields['project'].', telah dilaksanakan pemeriksaan kesisteman dan fisik '
            .'pada lokasi '.$lop->lop_name.' dengan hasil sebagai berikut:');
        $completed = match ($fields['ct_specification'] ?? null) {
            'completed' => 'telah',
            'incomplete' => 'belum',
            default => 'telah / belum',
        };
        $readiness = match ($fields['ct_ut'] ?? null) {
            'eligible' => 'dapat diterima dan layak',
            'ineligible' => 'tidak dapat diterima dan tidak layak',
            default => 'dapat / tidak dapat diterima dan layak / tidak layak',
        };
        $section->addText('1. Pelaksanaan pekerjaan '.$completed.' diselesaikan sesuai spesifikasi teknis.');
        $section->addText('2. Hasil pekerjaan '.$readiness.' untuk diajukan Uji Terima (UT).');
        if (filled($fields['notes'] ?? null)) {
            $section->addText($fields['notes']);
        }
        $section->addText('Demikian laporan ini dibuat untuk dipergunakan sebagaimana mestinya.');
        $this->waspangSignature($section, $fields);
    }

    private function heading(Section $section, string $title, bool $onNewPage): void
    {
        $section->addText($title, self::TITLE, ['pageBreakBefore' => $onNewPage, 'keepNext' => true] + self::CENTER);
    }

    private function identity(Section $section, Lop $lop, array $fields): void
    {
        $this->metadata($section, array_filter([
            'PROYEK' => $fields['project'],
            'KONTRAK' => $fields['contract'] ?? '',
            'NO. SP' => $fields['order'] ?? '',
            'DISTRICT' => $lop->branch ?? '',
            'LOKASI' => $lop->lop_name,
            'PELAKSANA' => $fields['mitra'],
            'NO. DOKUMEN' => $fields['number'] ?? null,
        ], fn ($value) => $value !== null));
    }

    private function metadata(Section $section, array $values, bool $withBorder = true): void
    {
        $table = $section->addTable($withBorder ? ['borderTopSize' => 5, 'borderBottomSize' => 5, 'borderColor' => '636363'] : []);
        foreach ($values as $label => $value) {
            $row = $table->addRow(null, ['cantSplit' => true]);
            $row->addCell(1580)->addText($label, ['bold' => true, 'size' => 9], ['spaceAfter' => 0]);
            $row->addCell(220)->addText(':', ['size' => 9], ['spaceAfter' => 0]);
            $row->addCell(8200)->addText((string) ($value ?: '—'), ['size' => 9], ['spaceAfter' => 0]);
        }
        $section->addTextBreak(1, null, ['spaceAfter' => 0]);
    }

    private function waspangSignature(Section $section, array $fields): void
    {
        $section->addTextBreak(1, ['size' => 6], ['spaceAfter' => 0]);
        $row = $section->addTable()->addRow(null, ['cantSplit' => true]);
        $row->addCell(6300);
        $cell = $row->addCell(3700);
        $date = CarbonImmutable::parse($fields['date'])->locale('id')->translatedFormat('j F Y');
        $cell->addText($fields['place'].', '.$date, ['size' => 9], ['spaceBefore' => 150] + self::CENTER);
        $cell->addText('WASPANG', ['bold' => true, 'size' => 9], self::CENTER);
        $cell->addText($fields['mitra'], ['bold' => true, 'size' => 9], self::CENTER);
        $cell->addTextBreak(3);
        $cell->addText($fields['signer_mitra'] ?? '_______________________', ['bold' => true, 'underline' => 'single'], self::CENTER);
        $cell->addText('NIK. '.($fields['nik_waspang'] ?? '________________'), ['size' => 9], self::CENTER);
    }

    private function formalDate(CarbonImmutable $date): string
    {
        if (! class_exists(NumberFormatter::class)) {
            return $date->translatedFormat('l, j F Y');
        }
        $day = $date->translatedFormat('l');
        $month = $date->translatedFormat('F');
        $spellout = new NumberFormatter('id_ID', NumberFormatter::SPELLOUT);

        return $day.' tanggal '.($spellout->format($date->day) ?: $date->day).' bulan '.$month
            .' tahun '.($spellout->format($date->year) ?: $date->year);
    }

    private function boqTable(Section $section, Lop $lop, Collection $rows, string $mode): void
    {
        if ($rows->isEmpty()) {
            $section->addText('BOQ untuk LOP ini belum tersedia.');

            return;
        }

        $comparison = $mode === 'comparison';
        $widths = $comparison ? [480, 1640, 4190, 650, 760, 760, 760, 760] : [480, 1800, 5600, 900, 1220];
        $headings = ['NO', 'DESIGNATOR', 'URAIAN PEKERJAAN', 'SATUAN'];
        if (! $comparison) {
            $headings[] = 'VOL';
        }
        $table = $section->addTable(self::GRID);
        $header = $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        $fill = ['bgColor' => 'FFF000', 'valign' => 'center'];
        foreach ($headings as $index => $name) {
            $options = $comparison ? $fill + ['vMerge' => 'restart'] : $fill;
            $header->addCell($widths[$index], $options)->addText($name, ['bold' => true, 'size' => 8], self::CENTER);
        }
        if ($comparison) {
            $header->addCell(array_sum(array_slice($widths, 4)), $fill + ['gridSpan' => 4])
                ->addText($lop->lop_name, ['bold' => true, 'size' => 8], self::CENTER);
            $header = $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
            foreach (array_slice($widths, 0, 4) as $width) {
                $header->addCell($width, $fill + ['vMerge' => 'continue']);
            }
            foreach (['DRM', 'ACTUAL', 'TAMBAH', 'KURANG'] as $index => $name) {
                $header->addCell($widths[$index + 4], $fill)->addText($name, ['bold' => true, 'size' => 8], self::CENTER);
            }
        }
        $program = mb_strtoupper(trim((string) $lop->program_sap));
        $label = match ($program) {
            'OSP', 'OSP FO FTTH' => 'A. OSP FO FTTH',
            '' => 'A. PEKERJAAN PT3',
            default => 'A. '.$program,
        };
        $table->addRow(null, ['cantSplit' => true])->addCell(array_sum($widths), ['gridSpan' => count($widths), 'bgColor' => 'E51A19'])
            ->addText($label, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8], ['spaceAfter' => 0, 'keepNext' => true]);

        foreach ($rows->values() as $index => $item) {
            $plan = $item->quantity_plan ?? null;
            $actual = $item->quantity_actual ?? null;
            $delta = $actual === null || $plan === null ? null : $actual - $plan;
            $quantities = $comparison
                ? [$plan, $actual, $delta > 0 ? $delta : null, $delta < 0 ? abs($delta) : null]
                : [$mode === 'redesign' ? $item->volume : $plan];
            $values = [$index + 1, $item->designator, $item->item_name, $item->unit, ...array_map($this->quantity(...), $quantities)];
            $row = $table->addRow(null, ['cantSplit' => true]);
            foreach ($values as $column => $value) {
                $row->addCell($widths[$column])->addText((string) $value, ['size' => 8],
                    ['spaceAfter' => 0, 'alignment' => $column >= 4 ? Jc::RIGHT : Jc::START]);
            }
        }
    }

    private function quantity(int|float|string|null $value): string
    {
        return $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    }

    private function photoPages(Section $section, Lop $lop, array $fields, string $label, array $photos, int $columns,
        int $perPage, Closure $prepareImage, bool $firstBreak = true, ?string $subtitle = null): void
    {
        foreach (array_chunk($photos, $perPage) as $index => $page) {
            $this->heading($section, 'LAMPIRAN '.mb_strtoupper($label), $firstBreak || $index > 0);
            if ($subtitle) {
                $section->addText($subtitle, ['bold' => true], self::CENTER + ['keepNext' => true]);
            }
            $this->identity($section, $lop, $fields);
            $table = $section->addTable(self::GRID);
            $cellWidth = intdiv(self::WIDTH, $columns);
            foreach (array_chunk($page, $columns) as $photosInRow) {
                $row = $table->addRow(null, ['cantSplit' => true]);
                foreach ($photosInRow as $photo) {
                    $cell = $row->addCell($cellWidth, ['valign' => 'center']);
                    $this->photo($cell, $photo, intdiv($cellWidth, 20) - 14, $columns === 1 ? 485 : 185, $prepareImage);
                }
                for ($i = count($photosInRow); $i < $columns; $i++) {
                    $row->addCell($cellWidth);
                }
            }
        }
    }

    private function photo(Section|Cell $container, array $photo, int $width, int $height,
        Closure $prepareImage, int $maxEdge = 1900): void
    {
        $file = $prepareImage($photo['absolute'], $maxEdge);
        [$nativeWidth, $nativeHeight] = getimagesize($file);
        $scale = min($width / $nativeWidth, $height / $nativeHeight);
        $container->addImage($file, [
            'width' => (int) ($nativeWidth * $scale), 'height' => (int) ($nativeHeight * $scale), 'alignment' => Jc::CENTER,
        ]);
        if (filled($photo['caption'] ?? null)) {
            $container->addText($photo['caption'], ['size' => 8], self::CENTER);
        }
    }

    private function accessoryGroups(array $photos): array
    {
        $groups = [];
        foreach ($photos as $photo) {
            $label = match (true) {
                preg_match('/dead.?end|PU-AS-DE/i', $photo['caption'] ?? '') === 1 => 'Eviden Dead-End',
                preg_match('/PU-AS-SC/i', $photo['caption'] ?? '') === 1 => 'Eviden PU-AS-SC',
                preg_match('/PU-AS-HL/i', $photo['caption'] ?? '') === 1 => 'Eviden PU-AS-HL',
                preg_match('/marking kabel/i', $photo['caption'] ?? '') === 1 => 'Eviden Marking Kabel',
                preg_match('/klem cooker/i', $photo['caption'] ?? '') === 1 => 'Eviden Klem Cooker',
                default => 'Eviden Aksesori dan Pelabelan',
            };
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last][0] === $label) {
                $groups[$last][1][] = $photo;
            } else {
                $groups[] = [$label, [$photo]];
            }
        }

        return $groups;
    }

    private function hasSupportingPages(array $fields, array $photos, Collection $redesignBoq): bool
    {
        return ! empty($photos['mancore']) || ! empty($photos['kml']) || ! empty($photos['other'])
            || filled($fields['changes'] ?? null) || $this->hasRedesign($fields, $photos, $redesignBoq);
    }

    private function hasRedesign(array $fields, array $photos, Collection $redesignBoq): bool
    {
        if (! empty($photos['redesign']) || $redesignBoq->isNotEmpty()) {
            return true;
        }

        return collect($fields)->contains(fn ($value, $key) => ($key === 'redesign' || str_starts_with($key, 'redesign_')) && filled($value));
    }

    private function designAppendix(Section $section, Lop $lop, string $mode, Collection $boq, Collection $maps, Closure $prepareImage): void
    {
        $title = 'BOQ & KML '.mb_strtoupper($mode);
        $this->heading($section, $title, true);
        if ($boq->isNotEmpty()) {
            $this->boqTable($section, $lop, $boq, $mode);
        } elseif ($maps->isEmpty()) {
            $section->addText('BOQ dan peta belum dilampirkan.');
        }
        foreach ($maps as $index => $photo) {
            if ($index > 0) {
                $this->heading($section, $title, true);
            }
            $this->photo($section, $photo, 485, $boq->isEmpty() ? 545 : 275, $prepareImage, 2400);
        }
    }

    private function redesignMinutes(Section $section, Lop $lop, array $fields, bool $firstBreak): void
    {
        $this->heading($section, 'BERITA ACARA LAPANGAN REDESIGN', $firstBreak);
        $this->identity($section, $lop, $fields);
        $date = filled($fields['redesign_date'] ?? null)
            ? 'Pada '.$this->formalDate(CarbonImmutable::parse($fields['redesign_date'])->locale('id')).', berdasarkan'
            : 'Berdasarkan';
        $section->addText($date.' hasil survey dan pemeriksaan lapangan, rincian redesign adalah sebagai berikut:');
        $headings = ['NO', 'Nama Lokasi', 'BOQ Order', 'Port Awal', 'CPP Awal', 'BOQ Redesign (termasuk prelim)', 'Port', 'Prelim', 'CPP Redesign', 'Ket.'];
        $values = ['1', $lop->lop_name, $fields['redesign_order_value'] ?? '—', $fields['redesign_initial_ports'] ?? '—',
            $fields['redesign_initial_cpp'] ?? '—', $fields['redesign_value'] ?? '—', $fields['redesign_ports'] ?? '—',
            $fields['redesign_prelim'] ?? '—', $fields['redesign_cpp'] ?? '—', $fields['redesign'] ?? '—'];
        $widths = [420, 1640, 980, 680, 840, 1270, 560, 740, 950, 1920];
        $table = $section->addTable(self::GRID);
        $header = $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        $row = $table->addRow();
        foreach ($headings as $index => $heading) {
            $header->addCell($widths[$index])->addText($heading, ['bold' => true, 'size' => 8], self::CENTER);
            $row->addCell($widths[$index])->addText($values[$index], ['size' => 8], ['spaceAfter' => 0]);
        }
        $section->addText('Demikian berita acara ini dibuat sesuai hasil pemeriksaan lapangan.');
        $signature = $section->addTable()->addRow(null, ['cantSplit' => true]);
        foreach (['tif' => 'TELKOM INFRASTRUKTUR INDONESIA', 'telkomsel' => 'TELKOMSEL', 'mitra' => $fields['mitra']] as $key => $party) {
            $cell = $signature->addCell(3333);
            $cell->addText($party, ['bold' => true, 'size' => 8], self::CENTER);
            $cell->addTextBreak(3);
            $cell->addText($fields['signer_'.$key] ?? '_________________', ['bold' => true], self::CENTER);
            $cell->addText($fields['position_'.$key] ?? '', ['size' => 8], self::CENTER);
        }
    }
}
