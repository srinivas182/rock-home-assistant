<?php

namespace App\Assistant\Knowledge;

use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

/**
 * Pulls plain text out of uploaded PDF, Word (.docx) and text files.
 * Returns one entry per page for PDFs so answers can cite the page.
 */
class TextExtractor
{
    /**
     * @return array<int, array{page:int|null, text:string}>
     */
    public function extract(string $path, string $type): array
    {
        return match ($type) {
            'pdf' => $this->pdf($path),
            'docx' => [['page' => null, 'text' => $this->docx($path)]],
            'text' => [['page' => null, 'text' => (string) file_get_contents($path)]],
            default => throw new RuntimeException("Unsupported file type: {$type}"),
        };
    }

    public static function typeFor(string $filename): ?string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'pdf' => 'pdf',
            'docx' => 'docx',
            'txt', 'md' => 'text',
            default => null,
        };
    }

    private function pdf(string $path): array
    {
        $pdf = (new PdfParser)->parseFile($path);
        $pages = [];
        foreach ($pdf->getPages() as $i => $page) {
            $text = trim($page->getText());
            if ($text !== '') {
                $pages[] = ['page' => $i + 1, 'text' => $text];
            }
        }
        if ($pages === []) {
            throw new RuntimeException('No text found in this PDF. Scanned PDFs need to be converted to text first.');
        }

        return $pages;
    }

    private function docx(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the Word file.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('This Word file has no document body.');
        }
        $xml = preg_replace(['/<w:tab\/>/', '/<\/w:p>/', '/<w:br\/>/'], ["\t", "\n\n", "\n"], $xml);

        return trim(html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }
}
