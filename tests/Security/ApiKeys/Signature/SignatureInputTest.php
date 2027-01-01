<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys\Signature;

use Orbel\Security\ApiKeys\Signature\SignatureInput;
use Orbel\Security\ApiKeys\Signature\SignatureRefused;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SignatureInputTest extends TestCase
{
    /** The example of RFC 9421, B.2.5. */
    private const string PARAMETERS
        = '("date" "@authority" "content-type");created=1618884473;keyid="test-shared-secret"';

    public function testReadsWhatIsSigned(): void
    {
        $input = SignatureInput::of('sig-b25=' . self::PARAMETERS);

        self::assertSame('sig-b25', $input->label);
        self::assertSame(['date', '@authority', 'content-type'], $input->components);
        self::assertSame([1618884473, 'test-shared-secret'], [$input->number('created'), $input->text('keyid')]);
        self::assertSame(self::PARAMETERS, $input->serialized());
    }

    public function testWritesTheParametersWithoutTheSpacesThatAreFree(): void
    {
        $input = SignatureInput::of('a=( "@method"  "@path" ); created=1; tag="b \"c\""');

        self::assertSame('("@method" "@path");created=1;tag="b \"c\""', $input->serialized());
        self::assertSame('b "c"', $input->text('tag'));
    }

    public function testGivesNothingForAParameterOfAnotherType(): void
    {
        $input = SignatureInput::of('a=("@method");created="1";keyid=1');

        self::assertSame([null, null], [$input->number('created'), $input->text('keyid')]);
        self::assertSame([null, null], [$input->number('expires'), $input->text('alg')]);
    }

    public function testRefusesALongHeaderInATimeThatFollowsItsLength(): void
    {
        $header = 'a=(' . str_repeat(' ', 60_000) . '!)';
        $start = hrtime(true);

        try {
            SignatureInput::of($header);
            self::fail('It is read.');
        } catch (SignatureRefused) {
            self::assertLessThan(0.1, (hrtime(true) - $start) / 1e9);
        }
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['a="@method"'], 'no list')]
    #[TestWith(['a=("@method"), b=("@method")'], 'two signatures')]
    #[TestWith(['a=("@method" "@method")'], 'a component twice')]
    #[TestWith(['a=("@method");created=1;created=2'], 'a parameter twice')]
    #[TestWith(['a=("@path";req)'], 'a component with a parameter')]
    #[TestWith(['a=("@method""@path")'], 'no space between two components')]
    #[TestWith(['a=("@method");created=1.5'], 'a number with a point')]
    #[TestWith(["a=(\"@method\")\n"], 'a line that ends')]
    public function testRefusesWhatItCannotRead(string $header): void
    {
        $this->expectException(SignatureRefused::class);

        SignatureInput::of($header);
    }
}
