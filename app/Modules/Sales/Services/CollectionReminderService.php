<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\CollectionReminder;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Dates\DisplayDate;

/**
 * Collection reminder templates (F9.6, E9.9): renders the AR/EN
 * template with the six merge fields and builds the WhatsApp
 * click-to-send link (the F8.7 pattern: strip non-digits,
 * rawurlencode the text, `wa.me/<phone>?text=...`).
 *
 * A field the caller did not supply stays literal in the text —
 * never silently dropped, never invented. SMS and email have no
 * provider configured in v1: there is no send here, only the
 * render; the action records those reminders as `not_sent`.
 */
final class CollectionReminderService
{
    /**
     * @param  array{amount?: string, due_date?: string|null, days_overdue?: int|null}  $context
     */
    public function render(string $templateKey, Business $business, Customer $customer, ?SalesInvoice $invoice, array $context = []): string
    {
        $template = trans('collections.reminder_'.$templateKey);

        $replacements = [
            '{customer_name}' => (string) $customer->name,
            '{business_name}' => (string) $business->name,
            '{amount}' => (string) ($context['amount'] ?? ''),
            '{due_date}' => DisplayDate::date($context['due_date'] ?? null) ?? '',
            '{invoice_number}' => $invoice !== null ? (string) $invoice->document_number : '',
            '{days_overdue}' => isset($context['days_overdue']) ? (string) $context['days_overdue'] : '',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    public function whatsappUrl(Customer $customer, string $text): ?string
    {
        if (trim((string) $customer->phone) === '') {
            return null;
        }

        $phone = preg_replace('/[^0-9]/', '', (string) $customer->phone) ?? '';

        if ($phone === '') {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    /** @return list<string> */
    public static function templates(): array
    {
        return CollectionReminder::TEMPLATES;
    }
}
