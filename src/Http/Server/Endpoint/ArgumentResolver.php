<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\ActionSignature;
use Orbel\Application\PageRequest;
use Orbel\Files\AcceptedFiles;
use Orbel\Files\File;
use Orbel\Files\UploadedFile;
use Orbel\Files\UploadedFileReader;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\QueryString;
use Orbel\Http\Message\Request;
use Orbel\Routing\Route;
use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\Field;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\ObjectReader;
use Orbel\Validation\Reader\TypeReader;
use stdClass;

/** @internal */
final readonly class ArgumentResolver
{
    /**
     * @param array<string, Field> $address by name, in the order of the address
     * @param array<string, File> $files the fields that receive a file
     */
    private function __construct(
        private Route $route,
        private ActionSignature $signature,
        public array $address,
        public ObjectReader $input,
        public array $files,
    ) {}

    public static function of(Route $route, ActionMethod $call): self
    {
        $signature = ActionSignature::of($call, $route->path);

        self::refuseConfusedHeaders($route, $signature);

        $elsewhere = $route->headers + self::byName($signature->namesInInput());
        $files = self::filesOf($route, $signature);
        $texts = new TypeReader(true, $route->maxItems, $elsewhere, others: [
            UploadedFile::class => new UploadedFileReader(),
        ]);
        $types = self::readsQuery($route) || $files !== []
            ? $texts
            : new TypeReader(false, $route->maxItems, $elsewhere);
        $input = $types->input($signature->input);

        if (!self::receivesTheAddress($input, $signature)) {
            throw ActionSignature::refusal($call, $route->path);
        }

        return new self($route, $signature, array_map($texts->field(...), $signature->address), $input, $files);
    }

    /** @return array<string, File> by field */
    private static function filesOf(Route $route, ActionSignature $signature): array
    {
        $files = AcceptedFiles::of($signature->input);

        return $files === [] || !self::readsQuery($route) ? $files : throw new LogicException(
            "{$route->method} {$route->path} has no body for a file. Use Route::post() or Route::patch() (B7).",
        );
    }

    private static function receivesTheAddress(ObjectReader $input, ActionSignature $signature): bool
    {
        $expected = $signature->namesInInput();
        $fields = array_keys($input->fields);
        $received = array_values(array_intersect($signature->addressNames, $fields));
        $hasOthers = array_diff($fields, $expected) !== [] && $signature->input !== PageRequest::class;

        return $received === $expected && ($expected === [] || $hasOthers);
    }

    /** Each field of the input comes from one place. */
    private static function refuseConfusedHeaders(Route $route, ActionSignature $signature): void
    {
        foreach ($route->headers as $field => $name) {
            $isField = property_exists($signature->input, $field)
                && !in_array($field, $signature->addressNames, true);
            $isTaken = ($name !== $field && property_exists($signature->input, $name))
                || count(array_keys($route->headers, $name, true)) > 1;

            if (!$isField || $isTaken) {
                $reason = $isField
                    ? "another field already has the name {$name}"
                    : "{$signature->input} has no field \${$field} that the address leaves free";

                throw new LogicException("{$route->path}: ->header('{$name}', '{$field}') is refused: {$reason} (E6).");
            }
        }
    }

    /**
     * @param list<string> $values the ones of the address
     * @param stdClass $body its fields
     */
    public function read(Request $request, array $values, stdClass $body): Arguments
    {
        $faults = new Faults();
        $path = new FieldPath($faults);
        $address = array_combine($this->signature->addressNames, $values);
        $arguments = [];

        foreach ($this->address as $name => $field) {
            $arguments[$name] = $field->value->read($address[$name] ?? null, $path->in($name));
        }

        $query = QueryString::read($request->query);
        [$sent, $misplaced] = self::readsQuery($this->route) ? [$query, $body] : [$body, $query];
        $this->refuseMisplaced($sent, $misplaced, $path);
        $received = $this->fromElsewhere($request, $address) + $this->rightlySent($sent);
        $input = $this->input->read((object) $received, $path);

        if ($faults->all !== []) {
            throw Problem::invalid($faults->all);
        }

        return new Arguments($arguments, $this->signature->hasInput() ? $input : null);
    }

    private function refuseMisplaced(stdClass $sent, stdClass $misplaced, FieldPath $path): void
    {
        $wronglySent = array_diff_key(get_object_vars($sent), $this->rightlySent($sent));

        foreach (array_keys(get_object_vars($misplaced) + $wronglySent) as $name) {
            $path->in($name)->refuse(Fault::UNKNOWN_FIELD, 'is not known here');
        }
    }

    /** @return array<mixed> by name, without what only the address or a header gives */
    private function rightlySent(stdClass $sent): array
    {
        $elsewhere = [...$this->route->headers, ...$this->signature->namesInInput()];

        return array_diff_key(get_object_vars($sent), array_flip($elsewhere));
    }

    /**
     * @param array<string, string> $address the values of the address, by name
     * @return array<string, string> the fields of the input that come from the address or from a header
     */
    private function fromElsewhere(Request $request, array $address): array
    {
        $headers = array_map($request->header(...), self::byName($this->route->headers));
        $received = array_filter($headers, static fn(string $value): bool => $value !== '');

        return $received + array_intersect_key($address, array_flip($this->signature->namesInInput()));
    }

    /**
     * @param array<string> $names
     * @return array<string, string>
     */
    private static function byName(array $names): array
    {
        return array_combine($names, $names);
    }

    /** Whether the fields come after the `?` of the address. */
    public static function readsQuery(Route $route): bool
    {
        return in_array($route->method, ['GET', 'DELETE'], true);
    }
}
