<?php

namespace AppBundle\Spreadsheet;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Reads a range of rows and no others, for a file to be gone through a chunk at a time
 * rather than loaded whole.
 */
class RowRangeReadFilter implements IReadFilter
{
    public function __construct(
        private readonly int $firstRow,
        private readonly int $lastRow,
    )
    {}

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        return $row >= $this->firstRow && $row <= $this->lastRow;
    }
}
