<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A collection reminder (F9.6, E9.9): the channel, the template
 * and the customer (optionally the invoice). The action renders
 * the template, generates the wa.me link for WhatsApp, and
 * records SMS/email honestly as not sent (no provider in v1).
 */
final class StoreCollectionReminderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'sales_invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'channel' => ['required', 'string', 'in:whatsapp,sms,email'],
            'template_key' => ['required', 'string', 'in:first,overdue,final'],
        ];
    }
}
