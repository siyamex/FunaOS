<?php

namespace App\Core\Shared;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared RFC-4180 CSV exporter with spreadsheet formula-injection neutralization.
 */
final class CsvExport
{
    public static function sanitizeCell(mixed $val): string
    {
        $str = is_scalar($val) || $val === null ? (string) ($val ?? '') : (string) json_encode($val);
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function streamDownload(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            if ($headers !== []) {
                fputcsv($out, $headers, ',', '"', '');
            }
            foreach ($rows as $row) {
                $safe = array_map(fn ($v) => self::sanitizeCell($v), array_values($row));
                fputcsv($out, $safe, ',', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
