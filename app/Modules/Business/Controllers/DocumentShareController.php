<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Payments\Models\Payment;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * What the «إرسال واتساب» button needs to send a document (18 Dec 2026):
 * the party's phone, the short Arabic message, and the address of the very
 * PDF the print button produces. Nothing is uploaded anywhere — the file
 * leaves the browser through the phone's own share sheet, or the desktop
 * downloads it and WhatsApp opens with the message ready.
 */
final class DocumentShareController extends Controller
{
    use ResolvesBusiness;

    /** The document types the button is offered on. */
    private const TYPES = [
        'sales_invoice' => 'فاتورة',
        'quotation' => 'عرض سعر',
        'sales_return' => 'مرتجع بيع',
        'purchase_invoice' => 'فاتورة شراء',
        'payment' => 'سند',
        'statement' => 'كشف حساب',
        'day_close' => 'تقفيل يوم',
    ];

    public function whatsapp(Request $request, int $business, string $type, int $id): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        if (! array_key_exists($type, self::TYPES)) {
            abort(404);
        }

        $partyType = (string) $request->query('party_type', '');
        $partyId = (int) $request->query('party_id', 0);

        [$document, $party] = $this->resolve($businessModel, $type, $id, $partyType, $partyId);

        $number = $this->number($document, $type);
        $total = $type === 'statement'
            ? (float) ($document['closing_balance'] ?? 0)
            : (float) ($document->total_amount ?? 0);

        $message = self::TYPES[$type].' '.$number
            .' — '.$businessModel->name
            .' — الإجمالي '.number_format($total, 2, '.', ',').' ج.م';

        return response()->json([
            'phone' => $this->digits($party?->phone ?? null),
            'partyName' => $party?->name,
            'partyType' => $party instanceof Supplier ? 'supplier' : ($party instanceof Customer ? 'customer' : null),
            'partyId' => $party?->getKey(),
            'number' => $number,
            'message' => $message,
            'pdfUrl' => $this->pdfUrl($businessModel, $type, $id, $partyType, $partyId),
            'filename' => ($number === '' ? $type : $number).'.pdf',
        ]);
    }

    /**
     * The party had no number on record: save the one he typed, once, so
     * the next document finds it.
     */
    public function savePhone(Request $request, int $business, string $type, int $id): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:50'],
            'party_type' => ['nullable', 'string', 'in:customer,supplier'],
            'party_id' => ['nullable', 'integer'],
        ]);

        $party = $this->party($businessModel, (string) ($data['party_type'] ?? ''), (int) ($data['party_id'] ?? 0));

        if ($party === null) {
            return response()->json(['saved' => false], 422);
        }

        // CustomerPolicy/SupplierPolicy take the business, not the model, so
        // the class name goes with it. The party was loaded scoped to this
        // business above, so another shop's customer can never be reached.
        Gate::authorize('update', [
            $party instanceof Customer ? Customer::class : Supplier::class,
            $businessModel,
        ]);

        $party->update(['phone' => $data['phone']]);

        return response()->json(['saved' => true, 'phone' => $this->digits($data['phone'])]);
    }

    /**
     * @return array{0: mixed, 1: Customer|Supplier|null}
     */
    private function resolve(Business $business, string $type, int $id, string $partyType, int $partyId): array
    {
        switch ($type) {
            case 'sales_invoice':
                $document = SalesInvoice::query()->where('business_id', $business->getKey())->with('customer')->findOrFail($id);
                Gate::authorize('view', [SalesInvoice::class, $business, $document]);

                return [$document, $document->customer];

            case 'quotation':
                $document = Quotation::query()->where('business_id', $business->getKey())->with('customer')->findOrFail($id);
                Gate::authorize('view', [Quotation::class, $business, $document]);

                return [$document, $document->customer];

            case 'sales_return':
                $document = SalesReturn::query()->where('business_id', $business->getKey())->with('customer')->findOrFail($id);
                Gate::authorize('view', [SalesReturn::class, $business, $document]);

                return [$document, $document->customer];

            case 'purchase_invoice':
                $document = PurchaseInvoice::query()->where('business_id', $business->getKey())->with('supplier')->findOrFail($id);
                Gate::authorize('view', $document);

                return [$document, $document->supplier];

            case 'payment':
                $document = Payment::query()->where('business_id', $business->getKey())->findOrFail($id);
                Gate::authorize('view', [Payment::class, $business, $document]);

                return [$document, $this->party($business, (string) $document->party_type, (int) $document->party_id)];

            case 'day_close':
                $document = \App\Modules\Business\Models\DayClose::query()->where('business_id', $business->getKey())->findOrFail($id);

                return [$document, null];

            default:
                $party = $this->party($business, $partyType, $partyId);
                Gate::authorize('viewAny', [Customer::class, $business]);

                return [app(\App\Modules\Parties\Services\PartyStatementService::class)->forParty(
                    $business, $partyType, $partyId, now()->startOfYear()->toImmutable(), now()->toImmutable(),
                ), $party];
        }
    }

    private function party(Business $business, string $partyType, int $partyId): Customer|Supplier|null
    {
        return match ($partyType) {
            'customer' => Customer::query()->where('business_id', $business->getKey())->find($partyId),
            'supplier' => Supplier::query()->where('business_id', $business->getKey())->find($partyId),
            default => null,
        };
    }

    private function number(mixed $document, string $type): string
    {
        return match ($type) {
            'statement' => (string) ($document['party']['code'] ?? ''),
            'day_close' => $document->date?->format('d/m/Y') ?? '',
            default => (string) ($document->document_number ?? ''),
        };
    }

    private function pdfUrl(Business $business, string $type, int $id, string $partyType, int $partyId): string
    {
        $businessId = $business->getKey();

        return match ($type) {
            'sales_invoice' => route('businesses.sales.invoices.pdf', ['business' => $businessId, 'invoice' => $id], false),
            'quotation' => route('businesses.sales.quotations.pdf', ['business' => $businessId, 'quotation' => $id], false),
            'sales_return' => route('businesses.sales.returns.pdf', ['business' => $businessId, 'salesReturn' => $id], false),
            'purchase_invoice' => route('businesses.purchasing.invoices.pdf', ['business' => $businessId, 'invoice' => $id], false),
            'payment' => route('businesses.payments.receipt', ['business' => $businessId, 'payment' => $id], false),
            'day_close' => route('businesses.day-closes.pdf', ['business' => $businessId, 'close' => $id], false),
            'statement' => route('businesses.parties.statement.pdf', ['business' => $businessId, 'partyType' => $partyType, 'party' => $partyId], false),
            default => '',
        };
    }

    private function digits(?string $phone): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone) ?? '';

        return $digits === '' ? null : $digits;
    }
}
