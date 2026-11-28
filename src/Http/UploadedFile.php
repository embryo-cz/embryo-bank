<?php

declare(strict_types=1);

namespace Embryo\Bank\Http;

/**
 * A file part of a multipart request, built in memory (e.g. a payment
 * batch XML) – it never has to be written to disk.
 */
final readonly class UploadedFile
{
    public function __construct(
        public string $filename,
        public string $content,
        public string $contentType = 'application/octet-stream',
    ) {}
}
