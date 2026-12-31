<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use LogicException;
use Orbel\Application\Json;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\FileId;
use Orbel\Domain\Identifier;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Routing\Route;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Override;

/** @internal */
final readonly class ViewAnswer implements ActionAnswer
{
    public function __construct(private Route $route) {}

    #[Override]
    public function to(Request $request, View|Page|FileId|null $shown): OutgoingResponse
    {
        if ($shown === null) {
            return new OutgoingResponse(204);
        }

        $headers = ['Content-Type' => 'application/json'];

        if ($shown instanceof NextStep) {
            return new OutgoingResponse(202, Json::write($shown), $headers);
        }

        if ($this->route->etag !== null) {
            $headers['ETag'] = self::version($shown, $this->route->etag);
        }

        if ($this->route->status === 201) {
            $headers['Location'] = $shown instanceof NewSession
                ? NewSession::LOCATION
                : $request->path . '/' . rawurlencode(self::id($shown));
        }

        return new OutgoingResponse($this->route->status, Json::write($shown), $headers);
    }

    private static function version(object $view, string $field): string
    {
        $version = get_object_vars($view)[$field] ?? null;

        return is_int($version) ? "\"{$version}\"" : throw new LogicException("\${$field} is not checked (E11).");
    }

    private static function id(object $view): string
    {
        $id = get_object_vars($view)['id'] ?? null;

        return $id instanceof Identifier ? $id->value : throw new LogicException('The id is not checked (E11).');
    }
}
