<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Closure;
use Orbel\Application\Caller;
use Orbel\Files\AcceptedFiles;
use Orbel\Files\File;
use Orbel\Files\Form\FormReader;
use Orbel\Files\Form\Multipart;
use Orbel\Files\Form\UnreadableForm;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\UnfinishedBody;
use Override;

/**
 * For a route that receives files (B7).
 *
 * @internal
 */
final readonly class FormBodyReader implements BodyReader
{
    #[Override]
    public int $maxBytes;

    /** @param array<string, File> $accepted by field */
    public function __construct(
        private array $accepted,
        private int $maxBytesOfTexts,
        private UploadPlaces $places,
    ) {
        $this->maxBytes = AcceptedFiles::maxBytesOfForm($accepted, $maxBytesOfTexts);
    }

    #[Override]
    public function inTurn(Request $request, Caller $caller, Closure $work): mixed
    {
        if (preg_match('#\Amultipart/form-data\s*(?:;|\z)#i', $request->header('Content-Type')) !== 1) {
            throw new Problem(415, 'unsupported_media_type', 'The body must be multipart/form-data.');
        }

        Body::refuseAnnouncedAbove($this->maxBytes, $request);

        try {
            return $this->places->during($caller, $work);
        } catch (UnreadableForm|UnfinishedBody) {
            $detail = 'The body must be one whole form, that says each field once.';

            throw new Problem(400, 'invalid_form', $detail);
        }
    }

    #[Override]
    public function read(Request $request): ReceivedBody
    {
        $parts = new Multipart($request->body->pieces($this->maxBytes), $request->header('Content-Type'));
        $form = FormReader::read($parts, $this->accepted, $this->maxBytesOfTexts);

        return new ReceivedBody((object) $form->fields(), $form->pieces(), array_values($form->files));
    }
}
