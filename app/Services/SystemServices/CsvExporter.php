<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a CSV download. Every text cell that a spreadsheet would read as a
 * formula (=, +, -, @, tab, carriage return) is prefixed with a quote, so data
 * such as a site name or note cannot run as a formula when the file is opened
 * (CSV injection).
 */
class CsvExporter
{
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, mixed>>  $rows
     */
    public function download(string $name, array $header, iterable $rows): StreamedResponse
    {
        $filename = $name.'_export_'.now()->format('Y_m_d_H_i_s').'.csv';

        return response()->stream(function () use ($header, $rows): void {
            $output = fopen('php://output', 'w');

            fputcsv($output, $header);

            foreach ($rows as $row) {
                fputcsv($output, array_map($this->cell(...), $row));
            }

            fclose($output);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function cell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true)) {
            return "'".$value;
        }

        return $value;
    }
}
