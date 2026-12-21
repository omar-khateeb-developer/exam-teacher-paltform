<?php

namespace App\Modules\DocumentProcessing\Extractors;

use App\Modules\DocumentProcessing\Contracts\TextExtractorInterface;
use App\Modules\DocumentProcessing\Contracts\UrlContentFetcherInterface;
use App\Modules\DocumentProcessing\Dto\ExtractedDocument;
use App\Modules\DocumentProcessing\Dto\ExtractedPage;
use DOMDocument;
use DOMXPath;

class UrlExtractor implements TextExtractorInterface
{
    public function __construct(private readonly UrlContentFetcherInterface $fetcher) {}

    public function supports(string $sourceType): bool
    {
        return $sourceType === 'url';
    }

    public function extract(string $input, bool $isFilePath = false): ExtractedDocument
    {
        $html = $this->fetcher->fetch($input);

        if (stripos($html, '<html') === false && stripos($html, '<p') === false) {
            return (new TxtExtractor)->extract($html, false);
        }

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        foreach ($xpath->query('//script|//style|//noscript|//nav|//footer') ?: [] as $noise) {
            $noise->parentNode?->removeChild($noise);
        }

        $sections = [];
        $currentHeading = null;
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//p|//li') ?: [] as $node) {
            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
            if ($text === '') {
                continue;
            }

            if (in_array(strtolower($node->nodeName), ['h1', 'h2', 'h3', 'h4'], true)) {
                $currentHeading = $text;

                continue;
            }

            $sections[] = ['heading' => $currentHeading, 'text' => $text];
        }

        return new ExtractedDocument([new ExtractedPage(1, $sections)], 1);
    }
}
