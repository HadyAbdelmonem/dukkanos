<?php
$root = '/home/dukkanos/www/dukkanos';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Sales\Models\Quotation;
$business = Business::withoutGlobalScopes()->where('name','like','%الصفا%')->orderBy('id')->first()
    ?? Business::withoutGlobalScopes()->orderBy('id')->firstOrFail();
$q = Quotation::withoutGlobalScopes()->where('business_id',$business->id)
    ->with(['customer','branch','lines.product','lines.unit','lines.variant'])
    ->has('lines')->orderByDesc('id')->first();
if ($q === null) { $q = Quotation::withoutGlobalScopes()->with(['customer','branch','lines.product','lines.unit','lines.variant'])->has('lines')->orderByDesc('id')->firstOrFail(); }
$html = view('sales.quotations.print', [
    'business' => $business,
    'quotation' => $q,
    'settings' => $business->settings()->firstOrFail(),
    'totalsForWords' => (float) $q->total_amount,
    'pdf' => true,
])->render();
$path = app(DocumentPdfService::class)->render($html);
copy($path, $root.'/public/_printcheck.pdf');
echo "quotation: {$q->document_number} shop: {$business->name} total: {$q->total_amount} bytes: ".filesize($root.'/public/_printcheck.pdf').PHP_EOL;
