<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\CollectionReminder;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CollectionAgingService;
use App\Modules\Sales\Services\CollectionReminderService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Records a collection reminder (F9.6, E9.9). The template is
 * rendered with the six merge fields and the reminder is stored
 * in history. Delivery is never claimed without provider
 * confirmation: a WhatsApp reminder starts `pending` — the
 * click-to-send link is generated and handed to the user, and
 * only the click call moves it to `clicked`. SMS and email have
 * no provider configured in v1, so those reminders are recorded
 * as `not_sent` with `no_provider_configured` — never `sent`,
 * never `delivered`.
 *
 * @param array{
 *   customer_id: int,
 *   sales_invoice_id?: int|null,
 *   channel: string,
 *   template_key: string
 * } $data
 */
final class RecordCollectionReminderAction extends Action
{
    public function __construct(
        private readonly CollectionReminderService $reminders,
        private readonly CollectionAgingService $aging,
    ) {}

    /**
     * @return array{reminder: CollectionReminder, whatsapp_url: string|null}
     */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var array{customer_id: int, sales_invoice_id?: int|null, channel: string, template_key: string} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now();

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['customer_id'])
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('collections.customer_not_found'),
            ]);
        }

        if (! in_array((string) $data['channel'], CollectionReminder::CHANNELS, true)) {
            throw ValidationException::withMessages([
                'channel' => trans('collections.reminder_channel_invalid'),
            ]);
        }

        if (! in_array((string) $data['template_key'], CollectionReminder::TEMPLATES, true)) {
            throw ValidationException::withMessages([
                'template_key' => trans('collections.reminder_template_invalid'),
            ]);
        }

        $invoice = null;

        if (($data['sales_invoice_id'] ?? null) !== null) {
            $invoice = SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customer->getKey())
                ->where('id', (int) $data['sales_invoice_id'])
                ->first();

            if ($invoice === null) {
                throw ValidationException::withMessages([
                    'sales_invoice_id' => trans('collections.invoice_not_found'),
                ]);
            }
        }

        $amount = $invoice !== null
            ? BigDecimal::of($invoice->outstandingAmount())->toScale(4)->__toString()
            : $this->aging->customerOutstanding($business, $customer);
        $dueDate = $invoice !== null
            ? CollectionAgingService::dueDateFor($invoice, $customer)
            : null;
        $daysOverdue = $dueDate !== null && $dueDate < $today->toDateString()
            ? (int) CarbonImmutable::parse($dueDate)->diffInDays($today)
            : null;

        $rendered = $this->reminders->render((string) $data['template_key'], $business, $customer, $invoice, [
            'amount' => $amount,
            'due_date' => $dueDate,
            'days_overdue' => $daysOverdue,
        ]);

        $channel = (string) $data['channel'];

        if ($channel === CollectionReminder::CHANNEL_WHATSAPP) {
            $whatsappUrl = $this->reminders->whatsappUrl($customer, $rendered);

            if ($whatsappUrl === null) {
                throw ValidationException::withMessages([
                    'channel' => trans('collections.reminder_no_phone'),
                ]);
            }

            $reminder = CollectionReminder::query()->create([
                'business_id' => $businessId,
                'customer_id' => $customer->getKey(),
                'sales_invoice_id' => $invoice?->getKey(),
                'channel' => $channel,
                'template_key' => $data['template_key'],
                'rendered_text' => $rendered,
                'status' => CollectionReminder::STATUS_PENDING,
                'created_by' => $actor->getKey(),
            ]);

            AuditLogger::record('collections.reminder_created', $reminder, [
                'customer_id' => $customer->getKey(),
                'channel' => $channel,
                'template_key' => $reminder->template_key,
            ], $actor, $businessId);

            return ['reminder' => $reminder, 'whatsapp_url' => $whatsappUrl];
        }

        // SMS / email: no provider is configured in v1. The
        // reminder is recorded honestly as not sent.
        $reminder = CollectionReminder::query()->create([
            'business_id' => $businessId,
            'customer_id' => $customer->getKey(),
            'sales_invoice_id' => $invoice?->getKey(),
            'channel' => $channel,
            'template_key' => $data['template_key'],
            'rendered_text' => $rendered,
            'status' => CollectionReminder::STATUS_NOT_SENT,
            'failure_reason' => CollectionReminder::FAILURE_NO_PROVIDER,
            'created_by' => $actor->getKey(),
        ]);

        AuditLogger::record('collections.reminder_created', $reminder, [
            'customer_id' => $customer->getKey(),
            'channel' => $channel,
            'template_key' => $reminder->template_key,
            'status' => CollectionReminder::STATUS_NOT_SENT,
        ], $actor, $businessId);

        return ['reminder' => $reminder, 'whatsapp_url' => null];
    }
}
