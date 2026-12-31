<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

use Orbel\Http\Client\ServiceFailed;
use SimpleXMLElement;

/**
 * What S3 answers when it is not a file.
 *
 * @internal
 */
final readonly class S3Document
{
    private SimpleXMLElement $content;

    /** @param string $xml read as an empty document when a machine in between answered something else */
    public function __construct(string $xml)
    {
        $before = libxml_use_internal_errors(true);
        $content = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        $this->content = $content === false ? new SimpleXMLElement('<Error/>') : $content;
    }

    /** @return string such as `NoSuchBucket`, empty when S3 gives none */
    public function code(): string
    {
        return (string) $this->content->Code;
    }

    /** Another service can also answer 200. */
    public function isList(): bool
    {
        return $this->content->getName() === 'ListBucketResult';
    }

    /**
     * @param string $last where the page before ended
     * @return list<string>
     */
    public function keysAfter(string $last): array
    {
        $keys = [];

        foreach ($this->content->Contents as $found) {
            $keys[] = (string) $found->Key;
        }

        if ($this->hasMoreKeys() && strcmp(array_last($keys) ?? '', $last) <= 0) {
            throw new ServiceFailed('S3 gave the same page of its files again.');
        }

        return $keys;
    }

    public function hasMoreKeys(): bool
    {
        return (string) $this->content->IsTruncated === 'true';
    }
}
