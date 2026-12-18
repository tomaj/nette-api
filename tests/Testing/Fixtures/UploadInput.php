<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Input\Body;
use Tomaj\NetteApi\Input\File;
use Tomaj\NetteApi\Input\FileUpload;

final readonly class UploadInput
{
    public function __construct(
        #[Body]
        public string $label,
        #[File]
        public FileUpload $document,
    ) {
    }
}
