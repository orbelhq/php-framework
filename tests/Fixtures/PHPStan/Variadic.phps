<?php

declare(strict_types=1);

namespace Shop;

final class Places
{
    public function byIndex(string $message, string|int ...$place): string
    {
        return $message . $place[0];
    }

    public function byList(
        string $message,
        string|int ...$place
    ): string {
        [$file, $line] = $place;

        return $message . $file . $line;
    }

    public function whole(string ...$names): string
    {
        $names['last'] = 'Ada';
        [$first] = self::sorted($names);

        return $first . implode(', ', $names);
    }

    /**
     * @param array<string> $names
     *
     * @return array{string}
     */
    private static function sorted(array $names): array
    {
        return [$names[0]];
    }
}

final class Named
{
    public function byConstant(string|int ...$place): string
    {
        return (string) $place[\PDO::PARAM_NULL];
    }

    public function byText(string|int ...$place): string
    {
        return (string) $place['1'];
    }

    public function each(string ...$names): void
    {
        foreach (array_keys($names) as $key) {
            echo $names[$key];
        }

        $names[] = 'Ada';
    }
}
