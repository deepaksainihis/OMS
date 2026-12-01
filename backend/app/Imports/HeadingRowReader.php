<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/** Reads a sheet into rows keyed by the (snake_cased) heading row. */
class HeadingRowReader implements ToArray, WithHeadingRow
{
    public function array(array $array): void
    {
        // Rows are returned by Excel::toArray(); nothing to do here.
    }
}
