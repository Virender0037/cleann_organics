<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvExporter
{
    /**
     * @param  array<int, string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public function stream(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, array_map($this->safeCell(...), $row));
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Customers choose their own names and addresses, and a spreadsheet runs a cell that starts with = + - or @ as a
     * formula. A leading apostrophe makes it plain text. Numbers and phone numbers are left as they are; the import
     * reader removes the apostrophe again.
     */
    private function safeCell(mixed $value): mixed
    {
        if (! is_string($value) || ! preg_match('/^[=+\-@\t\r]/', $value) || preg_match('/^[+-]?[\d\s.,()-]+$/', $value)) {
            return $value;
        }

        return "'".$value;
    }
}
