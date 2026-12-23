<?php

declare(strict_types=1);

namespace App\Sales\Application;

final class ExportSales
{
    public function export(string $name): string
    {
        $folder = getenv('EXPORTS');
        curl_init('https://example.com');

        return strtoupper(file_get_contents($folder . trim($name)));
    }
}
