<?php

use App\Modules\DocumentProcessing\Extractors\DocxExtractor;
use App\Modules\DocumentProcessing\Extractors\SafeHttpUrlContentFetcher;
use App\Modules\DocumentProcessing\Extractors\TxtExtractor;
use App\Modules\DocumentProcessing\Services\DocumentChunker;
use App\Modules\DocumentProcessing\Services\LocalConceptExtractor;

it('extracts headings and sections from TXT content', function () {
    $raw = "# Unit 1: Present Simple\n\nWe use the present simple for habits.\n\nRoutine: A regular action.";
    $doc = (new TxtExtractor)->extract($raw, false);

    expect($doc->pageCount)->toBe(1)
        ->and($doc->pages[0]->sections)->toHaveCount(2)
        ->and($doc->pages[0]->sections[0]['heading'])->toBe('Unit 1: Present Simple');
});

it('extracts headings and paragraphs locally from a DOCX archive', function () {
    $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_source_'.uniqid().'.docx';
    $zip = new ZipArchive;
    $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p>
      <w:pPr><w:pStyle w:val="Heading1"/></w:pPr>
      <w:r><w:t>Past Simple Tense</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>Regular verbs add -ed in the past simple.</w:t></w:r>
    </w:p>
  </w:body>
</w:document>
XML;
    $zip->addFromString('word/document.xml', $xml);
    $zip->close();

    try {
        $doc = (new DocxExtractor)->extract($tmpPath, true);
        expect($doc->pages[0]->sections)->toHaveCount(1)
            ->and($doc->pages[0]->sections[0]['heading'])->toBe('Past Simple Tense')
            ->and($doc->pages[0]->sections[0]['text'])->toContain('Regular verbs add -ed');
    } finally {
        @unlink($tmpPath);
    }
});

it('chunks documents preserving section headings and extracts local educational concepts', function () {
    $raw = "# Grammar Focus\n\nPresent simple expresses daily habits.\n\nHabit: An action done regularly.";
    $doc = (new TxtExtractor)->extract($raw, false);
    $chunks = (new DocumentChunker(80))->chunk($doc);

    expect(count($chunks))->toBeGreaterThanOrEqual(1)
        ->and($chunks[0]['section_heading'])->toBe('Grammar Focus')
        ->and($chunks[0]['token_estimate'])->toBeGreaterThan(0);

    $concepts = (new LocalConceptExtractor)->extract($raw, 'Grammar Focus');
    expect($concepts['grammar_cues'])->toContain('present simple')
        ->and($concepts['vocabulary_pairs'][0]['term'])->toBe('Habit');
});

it('blocks private and loopback URLs to prevent SSRF', function () {
    $fetcher = new SafeHttpUrlContentFetcher;

    expect(fn () => $fetcher->assertSafeExternalUrl('http://127.0.0.1/secret'))
        ->toThrow(RuntimeException::class);

    expect(fn () => $fetcher->assertSafeExternalUrl('http://169.254.169.254/latest/meta-data/'))
        ->toThrow(RuntimeException::class);
});
