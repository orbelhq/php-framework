<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * Says why some code may not reach the tables as it does. What {@see RoleRule} refuses by the name alone is left to it.
 */
final readonly class TableAccess
{
    private const string STORED = '%s reaches the tables, which only the service or the Infrastructure of a domain '
        . 'opens: call the service.';

    private const string GIVEN = '%s reaches the tables: what binds the domains gives it, by its own type, and uses '
        . 'nothing of it.';

    private const string LEADS = '%s leads to the tables: only the service uses it. In layers, a use case asks a port '
        . 'of Domain.';

    private const string PORT = '%s is a port on the tables: call a use case, which asks it.';

    private const string ELSEWHERE = '%s leads to the tables of %s: another domain, or a seed, calls its service.';

    public function __construct(private Leads $leads) {}

    /**
     * Empty when the part may use it.
     */
    public function refusal(CodePart $part, CodeUse $use): string
    {
        $lead = $this->leads->of($use->name);

        return match (true) {
            $part->reach === Reach::Unheld, $lead?->unit === $part->unit => '',
            $lead !== null => self::ofLead($part, $lead, $use),
            $use->isStorage => self::ofStorage($part, $use),
            default => '',
        };
    }

    private static function ofStorage(CodePart $part, CodeUse $use): string
    {
        return match ($part->reach) {
            Reach::Closed => self::isNew($use) ? sprintf(self::STORED, $use->name) : '',
            Reach::Hands => self::isOpened($use) ? sprintf(self::GIVEN, $use->name) : '',
            default => '',
        };
    }

    /**
     * Whether RoleRule leaves it: a value, or a name that only the types explain.
     */
    private static function isNew(CodeUse $use): bool
    {
        return $use->isHeld || !Storage::has($use->name);
    }

    private static function isOpened(CodeUse $use): bool
    {
        return $use->isCalled || ($use->isHeld && !Storage::isHandle($use->name));
    }

    private static function ofLead(CodePart $part, CodePart $lead, CodeUse $use): string
    {
        if ($part->reach !== Reach::Closed && self::isShared($part, $lead)) {
            return self::ofGiven($part, $use);
        }

        $isNamed = !$use->isHeld && $lead->isIn('Infrastructure');

        return $isNamed ? '' : self::ofPrivate($part, $lead, $use);
    }

    /**
     * Whether both are of one domain, or one of them is of none.
     */
    private static function isShared(CodePart $part, CodePart $lead): bool
    {
        return $part->starts() || in_array($lead->domain(), ['', $part->domain()], true);
    }

    private static function ofGiven(CodePart $part, CodeUse $use): string
    {
        return $part->reach === Reach::Hands && $use->isCalled ? sprintf(self::GIVEN, $use->name) : '';
    }

    private static function ofPrivate(CodePart $part, CodePart $lead, CodeUse $use): string
    {
        return $part->reach === Reach::Closed
            ? self::ofClosed($part, $lead, $use)
            : sprintf(self::ELSEWHERE, $use->name, $lead->domain());
    }

    private static function ofClosed(CodePart $part, CodePart $lead, CodeUse $use): string
    {
        if ($lead->isIn('Domain')) {
            return $part->answers() ? sprintf(self::PORT, $use->name) : '';
        }

        return sprintf(self::LEADS, $use->name);
    }
}
