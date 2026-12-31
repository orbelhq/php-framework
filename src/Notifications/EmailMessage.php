<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Orbel\Http\Client\ServiceFailed;
use Override;

final readonly class EmailMessage implements Message
{
    /**
     * @param ?string $to the address, or `null` to send nothing
     * @param ?string $html the same message as a page, for those who read it so
     */
    public function __construct(
        #[Override]
        public ?string $to,
        public string $subject,
        public string $text,
        public ?string $html = null,
    ) {}

    /**
     * With a line break or a `>`, a person could add another address: https://cwe.mitre.org/data/definitions/93
     *
     * @internal
     */
    public function refuseWrongParts(): void
    {
        $mistake = match (true) {
            preg_match('/\A[^<>\x00-\x20\x7F]+\z/', (string) $this->to) !== 1
                => 'The address of an e-mail is empty, or holds a line break, a space, < or > (B13).',
            strpbrk($this->subject, "\r\n") !== false => 'The subject of an e-mail has a line break (B13).',
            !mb_check_encoding([$this->subject, $this->text, (string) $this->html], 'UTF-8')
                => 'The subject or the text of an e-mail is not in UTF-8 (B12).',
            default => null,
        };

        if ($mistake !== null) {
            throw new ServiceFailed($mistake, isForGood: true);
        }
    }
}
