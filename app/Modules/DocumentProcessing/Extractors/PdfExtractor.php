<?php

namespace App\Modules\DocumentProcessing\Extractors;

use App\Modules\DocumentProcessing\Contracts\TextExtractorInterface;
use App\Modules\DocumentProcessing\Dto\ExtractedDocument;
use App\Modules\DocumentProcessing\Dto\ExtractedPage;
use RuntimeException;
use Smalot\PdfParser\Parser;

class PdfExtractor implements TextExtractorInterface
{
    public function supports(string $sourceType): bool
    {
        return $sourceType === 'pdf';
    }

    public function extract(string $input, bool $isFilePath = true): ExtractedDocument
    {
        if (! $isFilePath || ! file_exists($input)) {
            throw new RuntimeException('PDF file path is invalid.');
        }

        $parser = new Parser;
        $pdf = $parser->parseFile($input);
        $rawPages = $pdf->getPages();

        $pages = [];
        $pageNumber = 1;
        foreach ($rawPages as $rawPage) {
            $text = trim(str_replace(["\r\n", "\r"], "\n", $rawPage->getText()));
            $sections = [];
            if ($text !== '') {
                $paragraphs = array_values(array_filter(
                    array_map('trim', preg_split('/\n{2,}/', $text) ?: []),
                    fn (string $p) => $p !== ''
                ));

                $heading = null;
                foreach ($paragraphs as $paragraph) {
                    if (mb_strlen($paragraph) <= 100 && ! str_ends_with($paragraph, '.')) {
                        $heading = $paragraph;

                        continue;
                    }
                    $sections[] = ['heading' => $heading, 'text' => $paragraph];
                }

                if ($sections === [] && $heading !== null) {
                    $sections[] = ['heading' => $heading, 'text' => $heading];
                }
            }

            $pages[] = new ExtractedPage($pageNumber, $sections);
            $pageNumber++;
        }

        if ($pages === []) {
            $pages[] = new ExtractedPage(1, []);
        }

        return new ExtractedDocument($pages, count($pages));
    }
}
