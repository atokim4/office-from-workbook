<?php

namespace App\Import;

/** Something that is not a record but is shown word for word, so that nothing disappears. */
final readonly class Listed
{
    public function __construct(
        public string $kind,
        public string $sheet,
        public ?int $row,
        public string $text,
        /** @var list<string> addresses of the cells this item accounts for */
        public array $cells = [],
    ) {}
}
