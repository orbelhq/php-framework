<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use Orbel\Log\SqlMessage;
use Orbel\Log\ThrowableContext;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SqlMessageTest extends TestCase
{
    #[TestWith([
        "23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"users_email\"\n"
            . 'DETAIL:  Key (email)=(ada@example.com) already exists.',
        "23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"users_email\"\n"
            . 'DETAIL: [hidden]',
    ])]
    #[TestWith([
        "22P02]: 7 ERROR:  invalid input syntax for type integer: \"a \"b\" c\"\nCONTEXT:  parameter $1 = '...'",
        "22P02]: 7 ERROR:  invalid input syntax for type integer: [hidden]\nCONTEXT: [hidden]",
    ])]
    #[TestWith([
        "23505]: Unique violation: 7 ERREUR:  la valeur d'une clé dupliquée rompt la contrainte unique « x »\n"
            . 'DÉTAIL : La clé « (email)=(ada@example.com) » existe déjà.',
        "23505]: Unique violation: 7 ERREUR:  la valeur d'une clé dupliquée rompt la contrainte unique « x »\n"
            . 'DÉTAIL : [hidden]',
    ])]
    #[TestWith([
        '22P02]: 7 ERREUR:  syntaxe en entrée invalide pour le type integer : « ada »',
        '22P02]: 7 ERREUR:  syntaxe en entrée invalide pour le type integer : [hidden]',
    ])]
    #[TestWith([
        "23000]: 1062 Duplicate entry 'ada' for key 'x' for key 'users.email'",
        "23000]: 1062 Duplicate entry [hidden] for key 'users.email'",
    ])]
    #[TestWith([
        "HY000]: General error: 1366 Incorrect integer value: 'a\nb' for column 'age' at row 1",
        "HY000]: General error: 1366 Incorrect integer value: [hidden] for column 'age' at row 1",
    ])]
    #[TestWith([
        "22007]: 1292 Truncated incorrect DOUBLE value: 'ada'",
        '22007]: 1292 Truncated incorrect DOUBLE value: [hidden]',
    ])]
    #[TestWith([
        "22003]: 1690 BIGINT value is out of range in '(9 * 9)'",
        '22003]: 1690 BIGINT value is out of range in [hidden]',
    ])]
    public function testAValueOfARowIsHidden(string $message, string $masked): void
    {
        self::assertSame('SQLSTATE[' . $masked, SqlMessage::masked('SQLSTATE[' . $message));
    }

    public function testTheNamesOfTheSchemaAndOtherMessagesStay(): void
    {
        $messages = [
            'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: users.email',
            "SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1",
            'SQLSTATE[42P01]: Undefined table: 7 ERROR:  relation "users" does not exist',
            "Duplicate entry 'ada' for key 'x', says the shop. DETAIL: none",
        ];

        self::assertSame($messages, array_map(SqlMessage::masked(...), $messages));
    }

    public function testAnErrorIsMaskedWithItsCauses(): void
    {
        $sql = new PDOException("SQLSTATE[23000]: 1062 Duplicate entry 'ada' for key 'users.email'");
        $context = ThrowableContext::of(new RuntimeException('Not saved: ' . $sql->getMessage(), 0, $sql));

        self::assertStringNotContainsString('ada', json_encode($context, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('users.email', ThrowableContext::summary($sql));
    }
}
