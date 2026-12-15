<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Mail\OwnerDigestMail;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DigestDelivery;
use App\Modules\Business\Services\DigestBuilder;
use App\Modules\Business\Support\DuplicateDigestException;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Send one owner digest (F10.7, E10.8): build the
 * numbers for the recipient (permission-gated by the
 * builder), mail them, and log the delivery row.
 *
 * - A SENT delivery for the period refuses a second
 *   send (DuplicateDigestException, before any mail).
 * - A FAILED delivery does NOT block a retry: the next
 *   run reuses the same row and flips it to sent.
 * - A mail failure is caught, stored on the row
 *   (status failed + error) and returned — never silent,
 *   never blocking the other recipients.
 */
final class SendDigestAction extends Action
{
    public function __construct(
        private readonly DigestBuilder $builder,
    ) {}

    /**
     * @return DigestDelivery the logged delivery row
     */
    protected function handle(mixed ...$args): DigestDelivery
    {
        /** @var Business $business */
        /** @var User $recipient */
        /** @var string $from */
        /** @var string $to */
        /** @var string $frequency */
        [$business, $recipient, $from, $to, $frequency] = $args;

        /** @var DigestDelivery|null $existing */
        $existing = DigestDelivery::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $recipient->getKey())
            ->where('frequency', $frequency)
            ->where('period_from', $from)
            ->first();

        if ($existing !== null && $existing->status === DigestDelivery::STATUS_SENT) {
            throw new DuplicateDigestException(
                "Digest already sent for business {$business->getKey()}, user {$recipient->getKey()}, {$frequency} {$from}.",
            );
        }

        $built = $this->builder->build($business, $recipient, $from, $to, $frequency);

        $delivery = $existing ?? new DigestDelivery([
            'business_id' => $business->getKey(),
            'user_id' => $recipient->getKey(),
            'frequency' => $frequency,
            'period_from' => $from,
            'period_to' => $to,
            'channel' => DigestDelivery::CHANNEL_EMAIL,
        ]);

        $delivery->subject = $built['subject'];
        $delivery->whatsapp_text = $built['whatsapp_text'];
        $delivery->payload = $built['payload'];

        try {
            Mail::to($recipient->email)->send(new OwnerDigestMail(
                $built['subject'],
                $built['payload'],
                $built['whatsapp_text'],
            ));
        } catch (\Throwable $e) {
            $delivery->status = DigestDelivery::STATUS_FAILED;
            $delivery->error = mb_substr($e->getMessage(), 0, 1000);
            $delivery->sent_at = null;
            $delivery->save();

            return $delivery;
        }

        $delivery->status = DigestDelivery::STATUS_SENT;
        $delivery->error = null;
        $delivery->sent_at = now();
        $delivery->save();

        return $delivery;
    }
}
