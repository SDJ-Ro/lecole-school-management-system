<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;

// Dompdf is locked to public/assets and never fetches from the internet.
class CertificatePdf
{
    public static function make(string $html): string
    {
        $root  = dirname(__DIR__, 2);
        $cache = "{$root}/storage/cache/dompdf";

        if (!is_dir($cache))
        {
            mkdir($cache, 0775, true);
        }

        $options = new Options();
        $options->setChroot("{$root}/public/assets");
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setIsRemoteEnabled(false);
        $options->setDefaultPaperSize('A4');

        $pdf = new Dompdf($options);
        $pdf->setBasePath("{$root}/public/assets/css");
        $pdf->loadHtml($html);
        $pdf->render();

        return $pdf->output();
    }
}
