<?php

namespace App\Modules\DocumentProcessing\Extractors;

use App\Modules\DocumentProcessing\Contracts\TextExtractorInterface;
use App\Modules\DocumentProcessing\Dto\ExtractedDocument;
use App\Modules\DocumentProcessing\Dto\ExtractedPage;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class DocxExtractor implements TextExtractorInterface
{
    public function supports(string $sourceType): bool
    {
        return $sourceType === 'docx';
    }

    public function extract(string $input, bool $isFilePath = true): ExtractedDocument
    {
        if (! $isFilePath || ! file_exists($input)) {
            throw new RuntimeException('DOCX file path is invalid.');
        }

        $zip = new ZipArchive;
        if ($zip->open($input) !== true) {
            throw new RuntimeException('Unable to open DOCX archive.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new RuntimeException('Invalid DOCX structure: missing word/document.xml.');
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $sections = [];
        $currentHeading = null;
        $buffer = [];

        foreach ($xpath->query('//w:body/w:p') ?: [] as $paragraph) {
            $textNodes = $xpath->query('.//w:t', $paragraph);
            $text = '';
            foreach ($textNodes ?: [] as $node) {
                $text .= $node->nodeValue;
            }
            $text = trim($text);
            if ($text === '') {
                continue;
            }

            $styleNode = $xpath->query('./w:pPr/w:pStyle/@w:val', $paragraph)?->item(0);
            $styleVal = $styleNode?->nodeValue ?? '';

            if (stripos($styleVal, 'Heading') !== false || stripos($styleVal, 'Title') !== false) {
                if ($buffer !== []) {
                    $sections[] = ['heading' => $currentHeading, 'text' => implode("\n", $buffer)];
                    $buffer = [];
                }
                $currentHeading = $text;

                continue;
            }

            $buffer[] = $text;
        }

        if ($buffer !== []) {
            $sections[] = ['heading' => $currentHeading, 'text' => implode("\n", $buffer)];
        }

        return new ExtractedDocument([new ExtractedPage(1, $sections)], 1);
    }
}
