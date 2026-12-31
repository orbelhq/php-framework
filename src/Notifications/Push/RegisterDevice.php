<?php

declare(strict_types=1);

namespace Orbel\Notifications\Push;

use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Notifications\PushAddress;
use Orbel\Security\Session\BearerToken;
use Orbel\Validation\Fault;

/** @internal */
final readonly class RegisterDevice
{
    public function __construct(private PushDevices $devices, private PushCompanies $companies) {}

    public function run(Caller $caller, RegisterDeviceInput $input): void
    {
        $provider = $this->companies->chosenBy($input->provider) ?? throw $this->refusal($input->provider);
        $sessionHash = (string) BearerToken::in($input->authorization)?->hash;

        $this->devices->register($caller->id, $sessionHash, new PushAddress($input->deviceId, $provider));
    }

    private function refusal(?string $provider): Problem
    {
        $names = array_keys($this->companies->byName);

        return Problem::invalid([
            $provider === null
                ? new Fault('provider', 'required', 'is required')
                : new Fault(
                    'provider',
                    'unknown_choice',
                    'must be one of: ' . implode(', ', $names),
                    ['choices' => $names],
                ),
        ]);
    }
}
