<?php

namespace App\Modules\DocumentProcessing\Contracts;

interface UrlContentFetcherInterface
{
    public function fetch(string $url): string;
}
