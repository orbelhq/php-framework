<?php

declare(strict_types=1);

namespace Orbel\Notifications\Push;

use LogicException;
use Orbel\Application\UnitOfWork;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Jobs\Execution\JobInterrupted;
use Orbel\Jobs\Execution\JobTimedOut;
use Orbel\Jobs\Execution\RetryPolicy;
use Orbel\Notifications\Message;
use Orbel\Notifications\PushAddress;
use Orbel\Notifications\PushAddresses;
use Orbel\Notifications\PushMessage;
use Orbel\Notifications\PushProvider;
use Orbel\Notifications\Sender;
use Orbel\Notifications\UnknownDevice;
use Orbel\Observability\Log;
use Override;
use Throwable;

/**
 * Sends a push to each device of a person. The next try only aims at the ones that failed (B32).
 *
 * @internal
 */
final readonly class PushSender implements Sender
{
    /** The company says that the device is gone: https://www.rfc-editor.org/rfc/rfc9110#section-15.5.11 */
    private const int GONE = 410;

    /** @param array<string, PushProvider> $companies by the name that a device gives */
    public function __construct(
        private PushCompanies $names,
        private array $companies,
        private PushAddresses $addresses,
        private UnitOfWork $unitOfWork,
        private ServiceChoices $calls,
    ) {}

    #[Override]
    public function send(Message $message, string $to): void
    {
        $push = $message instanceof PushMessage ? $message : throw new LogicException('A push is a PushMessage (B27).');
        $addresses = $this->addresses->listByUser($to);

        if ($addresses === []) {
            self::skip();

            return;
        }

        [$sent, $errors] = [0, []];

        foreach ($addresses as $address) {
            try {
                $sent += $this->hasReached($address, $push) ? 1 : 0;
            } catch (JobInterrupted|JobTimedOut $interruption) {
                throw $interruption;
            } catch (Throwable $error) {
                $errors[] = $error;
            }
        }

        self::throwTheMostUseful($errors);
        $sent === 0 ? self::skip() : Log::info('notification.sent', 'A message left');
    }

    private static function skip(): void
    {
        Log::info('notification.skipped', 'Nobody receives this message');
    }

    private function hasReached(PushAddress $address, PushMessage $push): bool
    {
        $company = $this->companies[$this->names->chosenBy($address->provider) ?? ''] ?? null;

        if ($company === null) {
            Log::warn('push.provider_unknown', 'A device needs a company that Channel::push() does not name');

            return false;
        }

        try {
            $this->calls->once(
                hash('xxh128', "{$address->provider} {$address->deviceId}"),
                static fn() => $company->send(new PushMessage($address->deviceId, $push->title, $push->text)),
            );
        } catch (UnknownDevice|ServiceFailed $refusal) {
            self::isGone($refusal) ? $this->forget($address) : throw $refusal;

            return false;
        }

        return true;
    }

    private static function isGone(Throwable $error): bool
    {
        return $error instanceof UnknownDevice
            || ($error instanceof ServiceFailed && $error->response?->status === self::GONE);
    }

    private function forget(PushAddress $address): void
    {
        $this->unitOfWork->run(function () use ($address): void {
            $this->addresses->forget($address);
        });
    }

    /**
     * The job is set aside only when no device can still receive its push.
     *
     * @param list<Throwable> $errors
     */
    private static function throwTheMostUseful(array $errors): void
    {
        $error = array_find($errors, static fn(Throwable $one): bool => !RetryPolicy::isHopeless($one))
            ?? array_first($errors);

        if ($error !== null) {
            throw $error;
        }
    }
}
