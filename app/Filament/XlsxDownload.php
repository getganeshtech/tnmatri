<?php

namespace App\Filament;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class XlsxDownload
{
    public static function make(string $filename, array $columns, iterable $records, callable $map, ?Options $options = null, ?Style $headerStyle = null): BinaryFileResponse
    {
        $path = tempnam(storage_path('app/private'), 'xlsx-');
        abort_unless($path, 503, 'Could not create the report.');
        try {
            $writer = new Writer($options);
            $writer->openToFile($path);
            try {
                $writer->addRow(Row::fromValues($columns, $headerStyle));
                foreach ($records as $record) {
                    $writer->addRow(Row::fromValues($map($record)));
                }
            } finally {
                $writer->close();
            }

            return response()->download($path, $filename.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend();
        } catch (\Throwable $exception) {
            unlink($path);
            throw $exception;
        }
    }
}
