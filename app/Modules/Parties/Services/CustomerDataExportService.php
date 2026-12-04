<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Models\CollectionPromise;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\Warranty;

/**
 * A data subject's own data, as one document (F12.10, PDPL). The
 * export is the customer's personal data + the documents that
 * reference them — numbers and dates, never another customer's data.
 *
 * @return array<string, mixed>
 */
final class CustomerDataExportService
{
    /** @return array<string, mixed> */
    public function export(Customer $customer): array
    {
        $businessId = (int) $customer->business_id;
        $customerId = (int) $customer->getKey();

        $customer->loadMissing(['group', 'contacts', 'addresses', 'defaultPriceList']);

        return [
            'exported_at' => now()->toIso8601String(),
            'customer' => [
                'id' => $customerId,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'tax_id' => $customer->tax_id,
                'group' => $customer->group?->name_ar,
                'credit_limit' => $customer->credit_limit,
                'payment_terms_days' => $customer->payment_terms_days,
                'default_price_list' => $customer->defaultPriceList?->name,
                'status' => $customer->status,
                'notes' => $customer->notes,
                'opening_balance' => $customer->opening_balance,
                'tags' => $customer->tags,
                'marketing_consent' => $customer->marketing_consent,
                'created_at' => $customer->created_at?->toIso8601String(),
            ],
            'contacts' => $customer->contacts->map(fn ($contact): array => [
                'name' => $contact->name,
                'role' => $contact->role,
                'phone' => $contact->phone,
                'email' => $contact->email,
                'is_primary' => $contact->is_primary,
            ])->all(),
            'addresses' => $customer->addresses->map(fn ($address): array => [
                'label' => $address->label,
                'governorate' => $address->governorate,
                'city' => $address->city,
                'address' => $address->address,
                'is_default' => $address->is_default,
            ])->all(),
            'sales_invoices' => SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customerId)
                ->orderBy('id')
                ->get(['document_number', 'status', 'subtotal_amount', 'tax_amount', 'total_amount', 'currency', 'posted_at', 'created_at'])
                ->map(fn ($invoice): array => [
                    'document_number' => $invoice->document_number,
                    'status' => $invoice->status,
                    'subtotal_amount' => $invoice->subtotal_amount,
                    'tax_amount' => $invoice->tax_amount,
                    'total_amount' => $invoice->total_amount,
                    'currency' => $invoice->currency,
                    'posted_at' => $invoice->posted_at?->toIso8601String(),
                    'created_at' => $invoice->created_at?->toIso8601String(),
                ])->all(),
            'payments' => Payment::query()
                ->where('business_id', $businessId)
                ->where('party_type', 'customer')
                ->where('party_id', $customerId)
                ->orderBy('id')
                ->get(['document_number', 'payment_type', 'total_amount', 'currency', 'status', 'created_at'])
                ->map(fn ($payment): array => [
                    'document_number' => $payment->document_number,
                    'payment_type' => $payment->payment_type,
                    'total_amount' => $payment->total_amount,
                    'currency' => $payment->currency,
                    'status' => $payment->status,
                    'created_at' => $payment->created_at?->toIso8601String(),
                ])->all(),
            'sales_returns' => SalesReturn::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customerId)
                ->orderBy('id')
                ->get(['document_number', 'status', 'total_amount', 'created_at'])
                ->map(fn ($return): array => [
                    'document_number' => $return->document_number,
                    'status' => $return->status,
                    'total_amount' => $return->total_amount,
                    'created_at' => $return->created_at?->toIso8601String(),
                ])->all(),
            'warranties' => Warranty::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customerId)
                ->orderBy('id')
                ->get(['warranty_number', 'serial_number', 'status', 'coverage_start_date', 'coverage_end_date', 'created_at'])
                ->map(fn ($warranty): array => [
                    'warranty_number' => $warranty->warranty_number,
                    'serial_number' => $warranty->serial_number,
                    'status' => $warranty->status,
                    'coverage_start_date' => $warranty->coverage_start_date->toDateString(),
                    'coverage_end_date' => $warranty->coverage_end_date->toDateString(),
                    'created_at' => $warranty->created_at?->toIso8601String(),
                ])->all(),
            'collection_promises' => CollectionPromise::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customerId)
                ->orderBy('id')
                ->get(['amount', 'promised_date', 'status', 'note', 'created_at'])
                ->map(fn ($promise): array => [
                    'amount' => $promise->amount,
                    'promised_date' => $promise->promised_date->toDateString(),
                    'status' => $promise->status,
                    'note' => $promise->note,
                    'created_at' => $promise->created_at->toIso8601String(),
                ])->all(),
        ];
    }
}
