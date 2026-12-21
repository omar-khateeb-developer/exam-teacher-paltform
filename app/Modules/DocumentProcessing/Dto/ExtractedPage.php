<?php

namespace App\Modules\DocumentProcessing\Dto;

class ExtractedPage
{
    /**
     * @param  array<int, array{heading: ?string, text: string}>  $sections
     */
    public function __construct(
        public readonly int $pageNumber,
        public readonly array $sections,
    ) {}
}
