<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use Orbel\Config\SettingName;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SettingNameTest extends TestCase
{
    #[TestDox('Understands SESSION_STORE when somebody writes "$given"')]
    #[TestWith(['SESION_STORE'])]
    #[TestWith(['SESSION_STOER'])]
    #[TestWith(['SESSION-STORE'])]
    #[TestWith(['session_store'])]
    public function testUnderstandsANameThatIsAlmostRight(string $given): void
    {
        self::assertSame(SettingName::SessionStore, SettingName::meantBy($given));
    }

    #[TestDox('Says nothing about "$given"')]
    #[TestWith(['SESSION_STORE'], 'a right name')]
    #[TestWith(['SESSI_STOR'], 'three wrong letters')]
    #[TestWith(['HOST'], 'a short name of another program')]
    #[TestWith([''], 'an empty name')]
    public function testSaysNothingAboutAnotherName(string $given): void
    {
        self::assertNull(SettingName::meantBy($given));
    }
}
