<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRecipient;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DigestRecipient;
use App\Modules\Identity\Models\User;
use App\Shared\Dates\DisplayDate;
use Carbon\CarbonImmutable;

/**
 * The owner digest builder (F10.7, E10.8). Read-only: it
 * reuses DashboardService::forPeriod (with the RECIPIENT
 * as viewer, so profit and per-account balances are gated
 * exactly as they are on the dashboard) and the fraud
 * suspicion-score runner (below-cost already excluded
 * without sales.view_profit, F10.6 D9). Periods are
 * complete Cairo days only — never today-so-far. The payload
 * freezes the estimate flag (F11.6): drafts unposted in the
 * period make the digest's figures estimates, and the flag is
 * stored at send time — a digest never changes after sending.
 */
final class DigestBuilder
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly ReportService $reports,
        private readonly EstimateService $estimates,
    ) {}

    /**
     * The period a frequency covers, relative to "now" in
     * the business timezone: daily = yesterday, weekly =
     * the 7 days ending yesterday.
     *
     * @return array{from: string, to: string}
     */
    public function periodFor(string $frequency, CarbonImmutable $nowCairo): array
    {
        $yesterday = $nowCairo->subDay()->toDateString();

        if ($frequency === DigestRecipient::FREQUENCY_WEEKLY) {
            return ['from' => $nowCairo->subDays(7)->toDateString(), 'to' => $yesterday];
        }

        return ['from' => $yesterday, 'to' => $yesterday];
    }

    /**
     * Is this recipient due at "now" (business timezone)?
     * The command runs hourly, so the check is on the
     * scheduled HOUR, not the minute — a recipient set
     * for 08:30 is sent by the 08:00 run. Weekly rows also
     * need the weekday to match (0 = Sunday … 6 = Saturday).
     */
    public function isDue(DigestRecipient $recipient, CarbonImmutable $nowCairo): bool
    {
        if (! $recipient->enabled) {
            return false;
        }

        $hour = (int) substr((string) $recipient->time, 0, 2);

        if ((int) $nowCairo->format('H') !== $hour) {
            return false;
        }

        if ($recipient->frequency === DigestRecipient::FREQUENCY_WEEKLY
            && $recipient->weekday !== null
            && (int) $nowCairo->format('w') !== $recipient->weekday
        ) {
            return false;
        }

        return true;
    }

    /**
     * @return array{subject: string, payload: array<string, mixed>, whatsapp_text: string}
     */
    public function build(Business $business, User $recipient, string $from, string $to, string $frequency): array
    {
        $dashboard = $this->dashboard->forPeriod($business, $from, $to, null, $recipient);

        $scores = $this->reports->run($business, 'fraud_suspicion_scores', $from, $to, null, $recipient);

        $topExceptions = collect($scores['rows'])
            ->take(3)
            ->map(fn (array $row): array => [
                'user' => (string) ($row['user'] ?? ''),
                'score' => (string) ($row['score'] ?? '0'),
                'events' => (string) ($row['total_events'] ?? '0'),
            ])
            ->values()
            ->all();

        $openAlerts = AlertRecipient::query()
            ->join('alerts', 'alerts.id', '=', 'alert_recipients.alert_id')
            ->where('alerts.business_id', $business->getKey())
            ->where('alert_recipients.user_id', $recipient->getKey())
            ->where('alerts.status', Alert::STATUS_OPEN)
            ->count();

        // gross_profit is a breakdown array (net_revenue /
        // cost / profit / margin_percent) or null without
        // sales.view_profit — the digest freezes the profit
        // string only (null stays null: hidden, never zero).
        $grossProfit = $dashboard['gross_profit'];
        $profitString = is_array($grossProfit)
            ? (string) ($grossProfit['profit'] ?? '')
            : (is_string($grossProfit) ? $grossProfit : null);
        if ($profitString === '') {
            $profitString = null;
        }

        $payload = [
            'business_id' => (int) $business->getKey(),
            'business_name' => (string) $business->name,
            'frequency' => $frequency,
            'period_from' => $from,
            'period_to' => $to,
            'has_estimates' => $this->estimates->draftsInPeriod($business, $from, $to)['total'] > 0,
            'sales' => $dashboard['sales'],
            'collections' => $dashboard['collections'],
            'receivables' => $dashboard['receivables'],
            'payables' => $dashboard['payables'],
            'expenses' => $dashboard['expenses'],
            'gross_profit' => $profitString,
            // accountBalances returns a dict (rows +
            // combined total); the digest freezes the flat
            // row list, plus the combined total when the
            // F9.1 rule allows one.
            'accounts' => $dashboard['accounts']['rows'],
            'accounts_combined_total' => $dashboard['accounts']['combined_total'],
            'accounts_combined_currency' => $dashboard['accounts']['combined_currency'],
            'due_cheques' => $dashboard['due_cheques'],
            'open_alerts' => $openAlerts,
            'top_exceptions' => $topExceptions,
        ];

        $periodLabel = DisplayDate::period($from, $to, collapseSingleDay: true);

        return [
            'subject' => trans('digest.subject', ['business' => $business->name, 'period' => $periodLabel]),
            'payload' => $payload,
            'whatsapp_text' => $this->whatsappText($business, $from, $to, $payload),
        ];
    }

    /**
     * The WhatsApp share-ready text (D7): a compact Arabic
     * plain-text summary carrying exactly the same gated
     * numbers as the email — never more. It is generated
     * and offered for sharing; it is never sent anywhere
     * by the system.
     *
     * @param  array<string, mixed>  $payload
     */
    public function whatsappText(Business $business, string $from, string $to, array $payload): string
    {
        $currency = (string) ($business->base_currency ?: 'EGP');
        $periodLabel = DisplayDate::period($from, $to, collapseSingleDay: true);

        /** @var array<string, mixed> $sales */
        $sales = $payload['sales'];
        /** @var array<string, mixed> $collections */
        $collections = $payload['collections'];
        /** @var list<array<string, mixed>> $accounts */
        $accounts = $payload['accounts'];
        /** @var array<string, mixed> $dueCheques */
        $dueCheques = $payload['due_cheques'];
        /** @var list<array<string, mixed>> $exceptions */
        $exceptions = $payload['top_exceptions'];

        $lines = [
            trans('digest.whatsapp.title', ['business' => $business->name, 'period' => $periodLabel]),
            trans('digest.whatsapp.sales', [
                'net' => (string) $sales['net_sales'],
                'count' => (string) $sales['invoice_count'],
                'currency' => $currency,
            ]),
            trans('digest.whatsapp.collections', [
                'total' => (string) $collections['total'],
                'currency' => $currency,
            ]),
        ];

        /** @var list<array<string, mixed>> $methods */
        $methods = (array) $collections['by_method'];

        foreach ($methods as $method) {
            $lines[] = trans('digest.whatsapp.method', [
                'name' => (string) ($method['name_ar'] ?? $method['code']),
                'total' => (string) $method['total'],
                'currency' => $currency,
            ]);
        }

        $lines[] = trans('digest.whatsapp.expenses', [
            'total' => (string) $payload['expenses'],
            'currency' => $currency,
        ]);

        if (is_string($payload['gross_profit'])) {
            $lines[] = trans('digest.whatsapp.profit', [
                'total' => $payload['gross_profit'],
                'currency' => $currency,
            ]);
        }

        $visibleAccounts = array_values(array_filter(
            $accounts,
            fn (array $account): bool => is_string($account['balance']),
        ));

        if ($visibleAccounts !== []) {
            $lines[] = (string) trans('digest.whatsapp.balances');
            foreach ($visibleAccounts as $account) {
                $lines[] = trans('digest.whatsapp.balance_row', [
                    'name' => (string) $account['name_ar'],
                    'total' => (string) $account['balance'],
                    'currency' => (string) $account['currency'],
                ]);
            }
        }

        if ((int) $dueCheques['count'] > 0) {
            $lines[] = trans('digest.whatsapp.cheques', [
                'count' => (string) $dueCheques['count'],
                'total' => (string) $dueCheques['total'],
                'currency' => $currency,
            ]);
        }

        if ((int) $payload['open_alerts'] > 0) {
            $lines[] = trans('digest.whatsapp.alerts', ['count' => (string) $payload['open_alerts']]);
        }

        if ($exceptions === []) {
            $lines[] = (string) trans('digest.whatsapp.no_exceptions');
        } else {
            $lines[] = (string) trans('digest.whatsapp.exceptions');
            foreach ($exceptions as $exception) {
                $lines[] = trans('digest.whatsapp.exception_row', [
                    'user' => (string) $exception['user'],
                    'score' => (string) $exception['score'],
                ]);
            }
        }

        return implode("\n", $lines);
    }
}
