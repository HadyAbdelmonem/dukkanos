<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Render a Blade HTML document to a PDF file (F12.3).
 * Same mPDF setup as the F10.4 report exports: mPDF 8.3 shapes
 * Arabic correctly with the bundled XB Riyaz font. The caller
 * owns the returned tmp file (download it, then delete it).
 */
final class DocumentPdfService
{
    /**
     * @param  string  $format  mPDF page format ('A4', 'A5', …)
     * @param  string  $orientation  'P' or 'L'
     * @return string the tmp file path of the rendered PDF
     */
    public function render(string $html, string $format = 'A4', string $orientation = 'P'): string
    {
        $defaultConfig = (new ConfigVariables)->getDefaults();
        $defaultFontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $orientation === 'L' ? $format.'-L' : $format,
            'default_font' => 'xbriyaz',
            'fontDir' => $defaultConfig['fontDir'],
            'fontdata' => $defaultFontData,
        ]);
        $mpdf->WriteHTML($html);

        $tmp = tempnam(sys_get_temp_dir(), 'dukkanos-doc-').'.pdf';
        $mpdf->Output($tmp, Destination::FILE);

        return $tmp;
    }
}
