<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Turns a view into a PDF download. Nothing is fetched from the internet while making it. Pictures
 * must be JPEG: PNGs need PHP's GD extension, which the trial copy on Windows doesn't have.
 */
class Pdf
{
    public static function download(string $view, array $data, string $name, string $foot): Response
    {
        $dir = storage_path('framework/cache/pdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $o = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'tempDir' => $dir, 'fontCache' => $dir, 'fontDir' => $dir, 'chroot' => [base_path('vendor/dompdf'), resource_path('fonts'), public_path('brand')]]);
        $pdf = new Dompdf($o);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $pdf->addInfo('Title', $name);
        $pdf->addInfo('Author', 'Meriity');
        $font = $pdf->getFontMetrics()->getFont('Inter') ?? $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas = $pdf->getCanvas();
        $canvas->page_text(30, 808, str_replace(['{', '}'], '', $foot), $font, 7.5, [0.35, 0.36, 0.4]);
        $canvas->page_text(520, 808, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.35, 0.36, 0.4]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.(Str::slug($name) ?: 'report').'.pdf"']);
    }

    /** Columns as a drawing, so it stays sharp when printed. Rows are [label, number], as in Report::trend(). */
    public static function columns(array $rows): string
    {
        [$w, $h, $n] = [515, 112, count($rows)];
        $max = max(1, ...array_column($rows, 1));
        $step = $w / $n;
        $bar = min(34, $step * 0.62);
        $every = max(1, (int) ceil(36 / $step)); // leaves out labels that would run into each other
        $out = '';
        foreach ($rows as $i => [$label, $value]) {
            $tall = round($value / $max * 78, 1);
            $mid = round($step * ($i + 0.5), 1);
            $out .= '<rect x="'.round($mid - $bar / 2, 1).'" y="'.(92 - $tall).'" width="'.round($bar, 1).'" height="'.$tall.'" fill="#093160"/>';
            $out .= $value ? '<text x="'.$mid.'" y="'.(88 - $tall).'" text-anchor="middle" font-family="Inter" font-size="8" fill="#101010">'.$value.'</text>' : '';
            $out .= ($n - 1 - $i) % $every === 0 ? '<text x="'.$mid.'" y="105" text-anchor="middle" font-family="Inter" font-size="7.5" fill="#5A5664">'.e($label).'</text>' : '';
        }

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'.$out.'<rect x="0" y="92" width="'.$w.'" height="0.7" fill="#B9B6C2"/></svg>');
    }
}
