<?php

declare(strict_types=1);

namespace App\Shared\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * HTTPS-API mail transport (Phase 19, F19.4, P19-ADR-02).
 *
 * Render's free tier blocks outbound SMTP, so the live site sends
 * through a provider's HTTPS API instead. Registered as the
 * `dukkan-api` mailer (MAIL_MAILER=dukkan-api), so invitations,
 * resends and password resets all leave through it — it is a real
 * Laravel/Symfony transport, not an invitation-only side channel.
 *
 * Providers: `resend` (POST /emails, Bearer key) and `postmark`
 * (POST /email, X-Postmark-Server-Token). Configured purely by
 * environment: MAIL_API_PROVIDER, MAIL_API_KEY (falling back to
 * RESEND_API_KEY / POSTMARK_API_KEY), optional MAIL_API_ENDPOINT
 * override and MAIL_API_TIMEOUT. No provider SDK is required.
 *
 * Honesty rules: a missing key or an unknown provider throws
 * before any request; a non-2xx response or a connection failure
 * throws TransportException. Nothing here ever reports success
 * for a message the provider did not accept, and the API key
 * never appears in an exception message or a log line.
 */
final class ApiMailTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $provider,
        private readonly ?string $apiKey,
        private readonly ?string $endpoint = null,
        private readonly int $timeout = 15,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = $message->getOriginalMessage();

        if (! $email instanceof Email) {
            throw new TransportException('API mail transport can only send email messages.');
        }

        if ($this->apiKey === null || trim($this->apiKey) === '') {
            throw new TransportException(
                'Mail API key is not configured (MAIL_API_KEY); the message was not sent.',
            );
        }

        $payload = match ($this->provider) {
            'resend' => $this->resendPayload($email),
            'postmark' => $this->postmarkPayload($email),
            default => throw new TransportException(
                "Unknown mail API provider [{$this->provider}]; the message was not sent.",
            ),
        };

        $url = $this->endpoint !== null && trim($this->endpoint) !== ''
            ? trim($this->endpoint)
            : ($this->provider === 'postmark'
                ? 'https://api.postmarkapp.com/email'
                : 'https://api.resend.com/emails');

        $request = Http::timeout(max(1, $this->timeout))
            ->acceptJson()
            ->asJson();

        $request = $this->provider === 'postmark'
            ? $request->withHeaders(['X-Postmark-Server-Token' => $this->apiKey])
            : $request->withToken($this->apiKey);

        try {
            $response = $request->post($url, $payload);
        } catch (\Throwable $e) {
            throw new TransportException(
                'Mail API request failed: '.$e->getMessage(),
                0,
                $e,
            );
        }

        if (! $response->successful()) {
            // Provider error bodies name the problem (unverified
            // domain, bad recipient…); they never echo the key.
            $detail = trim(mb_substr($response->body(), 0, 500));

            throw new TransportException(
                "Mail API ({$this->provider}) refused the message with HTTP {$response->status()}"
                .($detail !== '' ? ": {$detail}" : '.'),
            );
        }

        $providerId = $response->json('id') ?? $response->json('MessageID');

        if (is_string($providerId) && $providerId !== '') {
            $message->setMessageId($providerId);
        }
    }

    public function __toString(): string
    {
        return 'dukkan-api-'.$this->provider;
    }

    /** @return array<string, mixed> */
    private function resendPayload(Email $email): array
    {
        $payload = [
            'from' => $this->formatAddress($this->firstFrom($email)),
            'to' => $this->formatAddresses($email->getTo()),
            'subject' => (string) $email->getSubject(),
        ];

        if ($email->getCc() !== []) {
            $payload['cc'] = $this->formatAddresses($email->getCc());
        }

        if ($email->getBcc() !== []) {
            $payload['bcc'] = $this->formatAddresses($email->getBcc());
        }

        if ($email->getReplyTo() !== []) {
            $payload['reply_to'] = $this->formatAddresses($email->getReplyTo());
        }

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        if (is_string($html) && $html !== '') {
            $payload['html'] = $html;
        }

        if (is_string($text) && $text !== '') {
            $payload['text'] = $text;
        }

        $attachments = $this->attachments($email);

        if ($attachments !== []) {
            $payload['attachments'] = array_map(fn (array $file): array => [
                'filename' => $file['filename'],
                'content' => base64_encode($file['content']),
            ], $attachments);
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function postmarkPayload(Email $email): array
    {
        $payload = [
            'From' => $this->formatAddress($this->firstFrom($email)),
            'To' => implode(',', $this->formatAddresses($email->getTo())),
            'Subject' => (string) $email->getSubject(),
            'MessageStream' => 'outbound',
        ];

        if ($email->getCc() !== []) {
            $payload['Cc'] = implode(',', $this->formatAddresses($email->getCc()));
        }

        if ($email->getBcc() !== []) {
            $payload['Bcc'] = implode(',', $this->formatAddresses($email->getBcc()));
        }

        if ($email->getReplyTo() !== []) {
            $payload['ReplyTo'] = $this->formatAddress($email->getReplyTo()[0]);
        }

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        if (is_string($html) && $html !== '') {
            $payload['HtmlBody'] = $html;
        }

        if (is_string($text) && $text !== '') {
            $payload['TextBody'] = $text;
        }

        $attachments = $this->attachments($email);

        if ($attachments !== []) {
            $payload['Attachments'] = array_map(fn (array $file): array => [
                'Name' => $file['filename'],
                'Content' => base64_encode($file['content']),
                'ContentType' => $file['content_type'],
            ], $attachments);
        }

        return $payload;
    }

    private function firstFrom(Email $email): Address
    {
        $from = $email->getFrom();

        if ($from === []) {
            throw new TransportException('Mail has no From address; the message was not sent.');
        }

        return $from[0];
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, string>
     */
    private function formatAddresses(array $addresses): array
    {
        return array_map(fn (Address $address): string => $this->formatAddress($address), $addresses);
    }

    private function formatAddress(Address $address): string
    {
        $name = trim($address->getName());

        return $name === ''
            ? $address->getAddress()
            : $name.' <'.$address->getAddress().'>';
    }

    /** @return array<int, array{filename: string, content: string, content_type: string}> */
    private function attachments(Email $email): array
    {
        $files = [];

        foreach ($email->getAttachments() as $part) {
            $files[] = [
                'filename' => $part->getFilename() ?? 'attachment',
                'content' => $part->getBody(),
                'content_type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
            ];
        }

        return $files;
    }
}
