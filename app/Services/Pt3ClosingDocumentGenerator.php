<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\Pt3ClosingDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use RuntimeException;

final class Pt3ClosingDocumentGenerator
{
    private const HEADING = ['bold' => true, 'size' => 13];

    private const CENTER = ['alignment' => Jc::CENTER, 'spaceAfter' => 140];

    public function generate(string $output, string $kind, Lop $lop, array $fields, Collection $boq, array $photos, ?Collection $redesignBoq = null): void
    {
        $escape = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);
        $images = [];

        try {
            $word = new PhpWord;
            $word->setDefaultFontName('Arial');
            $word->setDefaultFontSize(10);
            $word->setDefaultParagraphStyle(['spaceAfter' => 100, 'lineHeight' => 1.12]);
            $word->getDocInfo()->setTitle(Pt3ClosingDocument::TITLES[$kind].' - '.$lop->lop_name);
            $word->getDocInfo()->setCreator('IMPACT');
            if ($kind === 'lact') {
                $layout = new Pt3LactDocumentLayout;
                $layout->write($word, $lop, $fields, $boq, $photos, $redesignBoq ?? collect(),
                    function (string $path, int $maxEdge) use (&$images): string {
                        $key = $path.'|'.$maxEdge;

                        return $images[$key] ??= $this->imageFile($path, $maxEdge);
                    });
                IOFactory::createWriter($word, 'Word2007')->save($output);

                return;
            }

            $section = $word->addSection([
                'paperSize' => 'A4', 'marginTop' => 1350, 'marginBottom' => 960,
                'marginLeft' => 1080, 'marginRight' => 1080, 'headerHeight' => 510,
            ]);
            $this->header($section, $fields['mitra'] ?? '');
            $section->addFooter()->addPreserveText('{PAGE}', ['size' => 9], ['alignment' => Jc::CENTER]);

            $title = strtoupper(Pt3ClosingDocument::TITLES[$kind]);
            $this->cover($section, $title, strtoupper($kind), $lop, $fields);
            $boqTitle = 'BOQ Uji Terima';
            $notes = array_filter([
                'Berita Acara As Built Drawing (ABD)' => isset($photos['abd'])
                    ? 'Dokumentasi As Built Drawing disertakan pada lampiran ABD.' : null,
                'Berita Acara Kronologi Tambah / Kurang Pekerjaan' => $fields['changes'] ?? null,
                'Berita Acara Lapangan Redesign' => $fields['redesign'] ?? null,
            ], fn (?string $note) => filled($note));
            $sections = [$title, $boqTitle, ...array_keys($notes)];
            foreach (Pt3ClosingDocument::ATTACHMENTS as $key => $label) {
                if (isset($photos[$key])) {
                    $sections[] = 'Lampiran '.$label;
                }
            }

            $section->addPageBreak();
            $section->addText('DAFTAR ISI', self::HEADING, self::CENTER);
            foreach ($sections as $index => $label) {
                $section->addText(($index + 1).'. '.$label);
            }

            $section->addPageBreak();
            $section->addText($title, self::HEADING, self::CENTER);
            $this->identity($section, $lop, $fields);
            $date = CarbonImmutable::parse($fields['date'])->locale('id')->translatedFormat('l, j F Y');
            $section->addText($date.' di '.$fields['place'].', '.$fields['mitra']
                .' dan tim InfraNexia mencatat hasil uji terima'
                .' untuk lokasi '.$lop->lop_name.'. Rincian volume pekerjaan tercantum pada tabel BOQ.');
            $this->paragraphs($section, $fields['notes'] ?? null);
            $this->signatures($section, $fields);

            $section->addPageBreak();
            $section->addText(strtoupper($boqTitle), self::HEADING, self::CENTER);
            $this->identity($section, $lop, $fields);
            $this->boqTable($section, $boq);
            $this->signatures($section, $fields);

            foreach ($notes as $label => $note) {
                $section->addPageBreak();
                $section->addText(strtoupper($label), self::HEADING, self::CENTER);
                $this->identity($section, $lop, $fields);
                $this->paragraphs($section, $note);
                $this->signatures($section, $fields);
            }

            foreach (Pt3ClosingDocument::ATTACHMENTS as $key => $label) {
                if (isset($photos[$key])) {
                    $section->addPageBreak();
                    $section->addText(strtoupper('Lampiran '.$label), self::HEADING, self::CENTER);
                    $this->identity($section, $lop, $fields);
                    $this->photoTable($section, $photos[$key], in_array($key, ['otdr', 'opm_form', 'abd', 'mancore', 'kml', 'redesign'], true), $images);
                }
            }

            IOFactory::createWriter($word, 'Word2007')->save($output);
        } finally {
            foreach ($images as $file) {
                unlink($file);
            }
            Settings::setOutputEscapingEnabled($escape);
        }
    }

    private function header(Section $section, string $mitra): void
    {
        $row = $section->addHeader()->addTable(['borderBottomSize' => 8, 'borderColor' => '273545'])->addRow();
        $row->addCell(6500)->addImage(resource_path('documents/pt3/infranexia.jpg'), ['width' => 95]);
        $partner = $row->addCell(3080, ['valign' => 'center']);
        if (str_contains(mb_strtolower($mitra), 'telkom akses')) {
            $partner->addImage(resource_path('documents/pt3/telkom-akses.png'), ['width' => 91, 'alignment' => Jc::RIGHT]);
        } else {
            $partner->addText($mitra, ['bold' => true, 'size' => 9], ['alignment' => Jc::RIGHT]);
        }
    }

    private function cover(Section $section, string $title, string $abbreviation, Lop $lop, array $fields): void
    {
        $section->addText("DOKUMEN {$title}", self::HEADING, self::CENTER + ['spaceBefore' => 320]);
        $section->addText("({$abbreviation})", self::HEADING, self::CENTER);
        $this->identity($section, $lop, $fields);
        $section->addImage(resource_path('documents/pt3/infranexia.jpg'), ['width' => 310, 'alignment' => Jc::CENTER]);
        foreach (['ANTARA', 'PT TELKOM INFRASTRUKTUR INDONESIA', 'DENGAN', $fields['mitra']] as $line) {
            $section->addText($line, ['bold' => true], self::CENTER);
        }
    }

    private function identity(Section $section, Lop $lop, array $fields): void
    {
        $table = $section->addTable(['cellMarginTop' => 38, 'cellMarginBottom' => 38, 'borderBottomSize' => 5, 'borderColor' => '64748B']);
        $rows = [
            'Proyek' => $fields['project'],
            'Kontrak' => $fields['contract'] ?? null,
            'Surat Pesanan' => $fields['order'] ?? null,
            'District' => $lop->branch,
            'Lokasi / LOP' => $lop->lop_name,
            'ID IHLD / STO' => implode(' / ', array_filter([$lop->id_ihld, $lop->sto])),
            'Pelaksana' => $fields['mitra'],
            'Nomor Dokumen' => $fields['number'] ?? null,
        ];
        foreach ($rows as $label => $value) {
            $row = $table->addRow(null, ['cantSplit' => true]);
            $row->addCell(2050)->addText($label, ['bold' => true, 'size' => 9], ['spaceAfter' => 0]);
            $row->addCell(7530)->addText((string) ($value ?: '—'), ['size' => 9], ['spaceAfter' => 0]);
        }
        $section->addTextBreak();
    }

    private function signatures(Section $section, array $fields): void
    {
        $section->addTextBreak();
        $row = $section->addTable()->addRow(null, ['cantSplit' => true]);
        foreach (['tif' => 'InfraNexia', 'mitra' => $fields['mitra']] as $key => $party) {
            $cell = $row->addCell(4790);
            $cell->addText($party, ['bold' => true], self::CENTER + ['spaceBefore' => 150]);
            $cell->addTextBreak(4);
            $cell->addText($fields['signer_'.$key] ?? '_________________________', ['bold' => true], self::CENTER);
            $cell->addText($fields['position_'.$key] ?? '', ['size' => 9], self::CENTER);
        }
    }

    private function boqTable(Section $section, Collection $boq): void
    {
        if ($boq->isEmpty()) {
            $section->addText('BOQ untuk LOP ini belum tersedia.');

            return;
        }

        $widths = [450, 1580, 3310, 790, 900, 950, 800, 800];
        $headings = ['No.', 'Designator', 'Uraian Pekerjaan', 'Satuan', 'Plan', 'Rekon', 'Tambah', 'Kurang'];
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => '7A7A7A', 'cellMargin' => 68]);
        $header = $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($headings as $column => $label) {
            $header->addCell($widths[$column], ['bgColor' => 'FFF1A6', 'valign' => 'center'])
                ->addText($label, ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        }
        foreach ($boq as $index => $item) {
            $plan = $item->quantity_plan;
            $actual = $item->quantity_actual;
            $delta = $actual === null || $plan === null ? null : $actual - $plan;
            $values = [$index + 1, $item->designator, $item->item_name, $item->unit,
                $this->quantity($plan), $this->quantity($actual), $this->quantity($delta > 0 ? $delta : null),
                $this->quantity($delta < 0 ? abs($delta) : null)];
            $row = $table->addRow(null, ['cantSplit' => true]);
            foreach ($values as $column => $value) {
                $row->addCell($widths[$column])->addText((string) $value, ['size' => 8], [
                    'spaceAfter' => 0, 'alignment' => $column >= 4 ? Jc::RIGHT : Jc::START,
                ]);
            }
        }
    }

    private function quantity(int|float|string|null $value): string
    {
        return $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    }

    private function paragraphs(Section $section, ?string $text): void
    {
        foreach (preg_split('/\R/u', $text ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $section->addText($line);
        }
    }

    private function photoTable(Section $section, array $photos, bool $wide, array &$temporary): void
    {
        $table = $section->addTable(['borderSize' => 3, 'borderColor' => 'B0B6BC', 'cellMargin' => 100]);
        foreach (array_chunk($photos, $wide ? 1 : 2) as $photosInRow) {
            $row = $table->addRow(null, ['cantSplit' => true]);
            foreach ($photosInRow as $photo) {
                $file = $this->imageFile($photo['absolute']);
                $temporary[] = $file;
                [$width, $height] = getimagesize($file);
                $scale = min(($wide ? 462 : 220) / $width, ($wide ? 445 : 242) / $height);
                $cell = $row->addCell($wide ? 9580 : 4790);
                $cell->addImage($file, [
                    'width' => (int) ($width * $scale), 'height' => (int) ($height * $scale),
                    'alignment' => Jc::CENTER,
                ]);
                if (filled($photo['caption'])) {
                    $cell->addText($photo['caption'], ['size' => 9], self::CENTER);
                }
            }
            if (! $wide && count($photosInRow) === 1) {
                $row->addCell(4790);
            }
        }
    }

    private function imageFile(string $path, int $maxEdge = 1700): string
    {
        $size = @getimagesize($path);
        if (! $size || $size[0] * $size[1] > 25_000_000) {
            throw ValidationException::withMessages(['photos' => 'Salah satu foto rusak atau melebihi resolusi 25 megapiksel.']);
        }
        $source = match ($size[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (! $source) {
            throw ValidationException::withMessages(['photos' => 'Salah satu foto tidak dapat dibuka sebagai JPG, PNG, atau WEBP.']);
        }

        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($path)['Orientation'] ?? 1;
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($source, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
            }
            $angle = match ($orientation) {3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0};
            if ($angle !== 0) {
                $source = imagerotate($source, $angle, 0) ?: $source;
            }
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxEdge / max($width, $height));
        $targetWidth = max(1, (int) ($width * $scale));
        $targetHeight = max(1, (int) ($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        $temp = tempnam(sys_get_temp_dir(), 'impact-pt3-photo-');
        if ($temp === false) {
            throw new RuntimeException('Tidak dapat membuat berkas foto sementara.');
        }
        if (! imagejpeg($target, $temp, 84)) {
            unlink($temp);

            throw new RuntimeException('Tidak dapat menyimpan berkas foto sementara.');
        }

        return $temp;
    }
}
