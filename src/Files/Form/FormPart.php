<?php

declare(strict_types=1);

namespace Orbel\Files\Form;

/**
 * What the headers of one part say: a field with a text, or a file.
 *
 * @internal
 */
final readonly class FormPart
{
    private const string PARAMETER = ';[ \t]*([a-z*]+)=(?|"((?:[^"\\\\\n]|\\\\[^\n])*)"|([^\s;"]+))[ \t]*';

    private const string DISPOSITION = '/^content-disposition:[ \t]*form-data((?:' . self::PARAMETER . ')+)$/im';

    /**
     * @param ?string $fileName null for a text
     * @param string $type empty when the caller says none
     */
    private function __construct(public string $name, public ?string $fileName, public string $type) {}

    /** @throws UnreadableForm */
    public static function of(string $head): self
    {
        $lines = str_replace("\r\n", "\n", trim($head));

        if (preg_match('/^(?![!-9;-~]+:)/m', $lines) === 1) {
            throw new UnreadableForm('A header has no name.');
        }

        preg_match_all(self::DISPOSITION, $lines, $dispositions, PREG_SET_ORDER);

        if (count($dispositions) !== 1) {
            throw new UnreadableForm('A part has no name.');
        }

        $values = self::parameters($dispositions[0][1] ?? '');
        $type = preg_match('/^content-type:[ \t]*([^\s;]+)/im', $head, $said) === 1 ? strtolower($said[1]) : '';

        return new self(
            $values['name'] ?? throw new UnreadableForm('A part has no name.'),
            $values['filename'] ?? null,
            $type,
        );
    }

    /** @return array<string, string> by name */
    private static function parameters(string $text): array
    {
        preg_match_all('/' . self::PARAMETER . '/i', $text, $found, PREG_SET_ORDER);
        $values = [];

        foreach ($found as $parameter) {
            $value = preg_replace('/\\\\(["\\\\])/', '$1', $parameter[2] ?? '');
            $values[strtolower($parameter[1] ?? '')] = (string) $value;
        }

        return $values;
    }
}
