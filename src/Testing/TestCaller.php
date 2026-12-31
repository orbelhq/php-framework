<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Application\Json;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;

/** Somebody who calls the API of the project. */
final readonly class TestCaller
{
    /**
     * @internal
     * @param string $userId empty for a person who is not signed in
     */
    public function __construct(
        private RunningProject $project,
        private ReadVersions $versions,
        private string $userId = '',
    ) {}

    public function get(string $address): TestAnswer
    {
        return $this->send('GET', $address);
    }

    /** @param array<string, mixed> $fields */
    public function post(string $address, array $fields = []): TestAnswer
    {
        return $this->send('POST', $address, $fields);
    }

    /**
     * Sends the version that was read just before, as a client does.
     *
     * @param array<string, mixed> $fields
     */
    public function patch(string $address, array $fields): TestAnswer
    {
        return $this->send('PATCH', $address, $fields);
    }

    /** Sends the version that was read just before, as a client does. */
    public function delete(string $address): TestAnswer
    {
        return $this->send('DELETE', $address);
    }

    /** @param array<string, mixed> $fields */
    private function send(string $method, string $address, array $fields = []): TestAnswer
    {
        $body = $fields === [] ? '' : Json::text($fields);
        $headers = [
            'content-type' => 'application/json',
            'authorization' => $this->userId === '' ? '' : $this->project->users->signIn($this->userId),
            'if-match' => $this->versions->of($address),
        ];
        $response = $this->project->answer(new Request($method, $address, $headers, IncomingBody::of($body)));
        $this->versions->keep($address, $response);

        return TestAnswer::of($response);
    }
}
