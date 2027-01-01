<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys\Signature;

/**
 * What the only signature of a request covers: `client=("@method" "@path");created=1;keyid="…"` (RFC 9421, 4.1).
 *
 * @internal
 */
final readonly class SignatureInput
{
    private const string LABEL = '[a-z*][a-z0-9_.*-]*';

    /** Without parameters, such as `;req`, that this core does not know: RFC 9421 then asks for a refusal. */
    private const string COMPONENT = '"@?[a-z0-9!#$%&\'*+.^_`|~-]+"';

    private const string VALUE = '-?\d{1,15}|"(?:[ !#-\[\]-~]|\\\\["\\\\])*"';

    /**
     * @param list<string> $components in the order of the signature
     * @param array<string, string> $parameters as they are written: a text has its quotes
     */
    private function __construct(public string $label, public array $components, private array $parameters) {}

    /** @throws SignatureRefused when it is not one signature, written as RFC 9651 asks */
    public static function of(string $header): self
    {
        $list = '\( *+((?:' . self::COMPONENT . '(?: ++' . self::COMPONENT . ')*+)?+) *+\)';
        $parameters = '(?:; *' . self::LABEL . '=(?:' . self::VALUE . '))*';

        if (preg_match('/\A(' . self::LABEL . ")={$list}({$parameters})\\z/", $header, $found) !== 1) {
            throw new SignatureRefused('Signature-Input is not one signature that can be read');
        }

        preg_match_all('/' . self::COMPONENT . '/', $found[2], $components);
        preg_match_all('/; *(' . self::LABEL . ')=(' . self::VALUE . ')/', $found[3], $parameters);

        if ([$components[0], $parameters[1]] !== [array_unique($components[0]), array_unique($parameters[1])]) {
            throw new SignatureRefused('Signature-Input names something twice');
        }

        return new self(
            $found[1],
            array_map(static fn(string $quoted): string => substr($quoted, 1, -1), $components[0]),
            array_combine($parameters[1], $parameters[2]),
        );
    }

    /** @return ?int null when it is absent, or a text */
    public function number(string $parameter): ?int
    {
        $value = $this->parameters[$parameter] ?? '"';

        return $value[0] === '"' ? null : (int) $value;
    }

    /** @return ?string null when it is absent, or a number */
    public function text(string $parameter): ?string
    {
        $value = $this->parameters[$parameter] ?? '0';

        return $value[0] === '"' ? stripslashes(substr($value, 1, -1)) : null;
    }

    /** @return string the value of `@signature-params`, the last line that is signed */
    public function serialized(): string
    {
        $quoted = array_map(static fn(string $one): string => "\"{$one}\"", $this->components);
        $written = '(' . implode(' ', $quoted) . ')';

        foreach ($this->parameters as $name => $value) {
            $written .= ";{$name}={$value}";
        }

        return $written;
    }
}
