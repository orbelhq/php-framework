<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use CurlHandle;
use Orbel\Config\EmailSettings;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\CheckedAddress;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Http\Client\Transfer;
use Override;
use Psr\Clock\ClockInterface;
use SplTempFileObject;

/**
 * Gives the e-mails to the SMTP server of the project, always encrypted, once its certificate is checked (B12).
 *
 * @internal
 */
final readonly class SmtpEmail implements EmailProvider
{
    private const int FIRST_REFUSAL_FOR_NOW = 400;

    private const int FIRST_REFUSAL_FOR_GOOD = 500;

    /** The server refuses who sends, not the message: https://www.rfc-editor.org/rfc/rfc4954#section-6 */
    private const array REFUSALS_OF_THE_SIGN_IN = [530, 534, 535, 538];

    /** @param list<string> $privateHosts each `machine:port` of the network of the project */
    public function __construct(
        private EmailSettings $settings,
        private array $privateHosts,
        private CallTime $time,
        private JobCalls $jobCalls,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function send(EmailMessage $email): void
    {
        $email->refuseWrongParts();

        $server = ServiceAddress::ofMails($this->settings->url, $this->settings->hostAndPort, $this->privateHosts);
        $curl = curl_init($this->settings->url);
        curl_setopt_array($curl, $this->networkOptions($server->lookUp()));
        curl_setopt_array($curl, $this->messageOptions($email));

        if (curl_exec($curl) === false) {
            throw $this->failure($curl);
        }
    }

    /** @return array<int, mixed> */
    private function networkOptions(CheckedAddress $server): array
    {
        return $this->signIn() + [
            CURLOPT_RESOLVE => $server->resolution,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => Transfer::SECONDS_TO_CONNECT,
            CURLOPT_TIMEOUT_MS => max(1, intdiv($this->time->end() - hrtime(true), 1_000_000)),
            // With `smtp://`, nothing leaves before the server accepts STARTTLS.
            CURLOPT_USE_SSL => CURLUSESSL_ALL,
        ];
    }

    /** @return array<int, string> nothing without a user: curl would send an empty name */
    private function signIn(): array
    {
        return $this->settings->user === '' ? [] : [
            CURLOPT_USERNAME => $this->settings->user,
            CURLOPT_PASSWORD => $this->settings->password,
        ];
    }

    /** @return array<int, mixed> */
    private function messageOptions(EmailMessage $email): array
    {
        $domain = substr((string) strrchr($this->settings->from->address, '@'), 1);
        $id = "{$this->jobCalls->number('email')}@{$domain}";
        $file = new SplTempFileObject();
        $file->fwrite(new EmailText($email, $this->settings->from, $id, $this->clock->now())->text());
        $file->rewind();

        return [
            CURLOPT_MAIL_FROM => "<{$this->settings->from->address}>",
            CURLOPT_MAIL_RCPT => ["<{$email->to}>"],
            CURLOPT_UPLOAD => true,
            CURLOPT_READFUNCTION
                => static fn(CurlHandle $curl, mixed $given, int $length): string => (string) $file->fread($length),
        ];
    }

    /** The words of the server often hold the address, so they go nowhere (B13). */
    private function failure(CurlHandle $curl): ServiceFailed|ServiceUnavailable
    {
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $says = "The mail server {$this->settings->hostAndPort} answered {$status}.";

        return match (true) {
            in_array($status, self::REFUSALS_OF_THE_SIGN_IN, strict: true) => new ServiceUnavailable($says),
            $status >= self::FIRST_REFUSAL_FOR_GOOD => new ServiceFailed($says, isForGood: true),
            $status >= self::FIRST_REFUSAL_FOR_NOW => new ServiceUnavailable($says),
            default => new ServiceFailed(
                "The call to the mail server {$this->settings->hostAndPort} failed: "
                . curl_strerror(curl_errno($curl)) . '.',
            ),
        };
    }
}
