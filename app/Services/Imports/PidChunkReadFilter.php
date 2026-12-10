<?php

namespace App\Services\Imports;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class PidChunkReadFilter implements IReadFilter
{
    private int $startRow = 2;
    private int $endRow = 2;

    private ?array $columns = null;

    public function setColumns(array $columns): void
    {
        $this->columns = array_fill_keys($columns, true);
    }

    public function setRows(int $startRow, int $chunkSize): void
    {
        $this->startRow = $startRow;
        $this->endRow = $startRow + $chunkSize - 1;
    }

    public function readCell(
        string $columnAddress,
        int $row,
        string $worksheetName = ''
    ): bool {
        return ($this->columns === null || isset($this->columns[$columnAddress]))
            && ($row === 1 || ($row >= $this->startRow && $row <= $this->endRow));
    }
}
