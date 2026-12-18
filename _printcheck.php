<?php

declare(strict_types=1);

// One-off: render the new sales-invoice print view to a PDF so it can be
// inspected, and print the amount-in-words for a few test values.
$root = '/home/dukkanos/www/dukkanos';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Sales\Models\SalesInvoice;

// Prefer the real shop, not a QA test business.
$business = Business::withoutGlobalScopes()
    ->where('name', 'like', '%الصفا%')
    ->orderBy('id')
    ->first()
    ?? Business::withoutGlobalScopes()->orderBy('id')->firstOrFail();

$invoice = SalesInvoice::withoutGlobalScopes()
    ->where('business_id', $business->id)
    ->with(['customer', 'branch', 'lines.product', 'lines.unit', 'lines.variant'])
    ->has('lines')
    ->where('total_amount', '>', 0)
    ->orderByDesc('id')
    ->first();

if ($invoice === null) {
    // No invoice for that shop: borrow one so the layout can still be checked.
    $invoice = SalesInvoice::withoutGlobalScopes()
        ->with(['customer', 'branch', 'lines.product', 'lines.unit', 'lines.variant'])
        ->has('lines')->orderByDesc('id')->firstOrFail();
    echo "NOTE: no invoice for the chosen shop, borrowed {$invoice->document_number}".PHP_EOL;
}

$settings = $business->settings()->firstOrFail();

$html = view('sales.invoices.print', [
    'business' => $business,
    'invoice' => $invoice,
    'payments' => collect(),
    'allocatedAmount' => 0,
    'outstandingAmount' => 0,
    'settings' => $settings,
    'totalsForWords' => (float) $invoice->total_amount,
    'pdf' => true,
])->render();

$path = app(DocumentPdfService::class)->render($html);
copy($path, $root.'/public/_printcheck.pdf');

echo "shop: {$business->name}".PHP_EOL;
echo "invoice: {$invoice->document_number} lines: ".$invoice->lines->count()
    ." total: {$invoice->total_amount} bytes: ".filesize($root.'/public/_printcheck.pdf').PHP_EOL;

// Amount-in-words spot checks, straight from the same helper the layout uses.
$wordsFn = function (float $value): string {
    $ones = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة'];
    $teens = ['عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
    $tens = ['', 'عشرة', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    $hund = ['', 'مئة', 'مئتان', 'ثلاث مئة', 'أربع مئة', 'خمس مئة', 'ست مئة', 'سبع مئة', 'ثمان مئة', 'تسع مئة'];
    $u1000 = function (int $n) use ($ones, $teens, $tens, $hund): string {
        $out = [];
        $h = intdiv($n, 100);
        $r = $n % 100;
        if ($h) { $out[] = $hund[$h]; }
        if ($r) {
            if ($r < 10) { $out[] = $ones[$r]; }
            elseif ($r < 20) { $out[] = $teens[$r - 10]; }
            else {
                $t = intdiv($r, 10); $o = $r % 10;
                if ($o) { $out[] = $ones[$o]; }
                $out[] = $tens[$t];
            }
        }
        return implode(' و', array_filter($out));
    };
    $pounds = (int) $value;
    $piastres = (int) round(($value - $pounds) * 100);
    $parts = [];
    if ($pounds >= 1000000) {
        $q = intdiv($pounds, 1000000);
        $pounds %= 1000000;
        $parts[] = $q === 1 ? 'مليون' : ($q === 2 ? 'مليونان' : ($q <= 10 ? $u1000($q).' ملايين' : $u1000($q).' مليونًا'));
    }
    if ($pounds >= 1000) {
        $q = intdiv($pounds, 1000);
        $pounds %= 1000;
        $parts[] = $q === 1 ? 'ألف' : ($q === 2 ? 'ألفان' : ($q <= 10 ? $u1000($q).' آلاف' : $u1000($q).' ألفًا'));
    }
    if ($pounds) { $parts[] = $u1000($pounds); }
    $text = 'فقط '.implode(' و', array_filter($parts)).' جنيه مصري';
    if ($piastres) { $text .= ' و'.$u1000($piastres).' قرشًا'; }
    return $text.' لا غير';
};

foreach ([500, 1000, 1500, 12345.67, 100, 28219.75] as $v) {
    echo "WORDS {$v} => ".$wordsFn((float) $v).PHP_EOL;
}
