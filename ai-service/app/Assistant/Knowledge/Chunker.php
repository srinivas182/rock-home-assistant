<?php

namespace App\Assistant\Knowledge;

/**
 * Splits text into overlapping passages of about N words, on paragraph
 * boundaries where possible, remembering the page and nearest heading.
 */
class Chunker
{
    public function __construct(private readonly int $words = 220, private readonly int $overlap = 40) {}

    /**
     * @param  array<int, array{page:int|null, text:string}>  $pages
     * @return array<int, array{page:int|null, heading:string|null, content:string}>
     */
    public function chunk(array $pages): array
    {
        $chunks = [];
        $buffer = [];
        $bufferPage = null;
        $heading = null;

        foreach ($pages as $page) {
            $paragraphs = preg_split("/\n\s*\n/u", str_replace("\r", '', $page['text'])) ?: [];
            foreach ($paragraphs as $para) {
                $para = trim(preg_replace('/[ \t]+/u', ' ', $para) ?? $para);
                if ($para === '') {
                    continue;
                }
                if ($this->looksLikeHeading($para)) {
                    $heading = mb_substr($para, 0, 200);
                }
                $bufferPage ??= $page['page'];
                foreach (preg_split('/\s+/u', $para) ?: [] as $word) {
                    $buffer[] = $word;
                    if (count($buffer) >= $this->words) {
                        $chunks[] = ['page' => $bufferPage, 'heading' => $heading, 'content' => implode(' ', $buffer)];
                        $buffer = array_slice($buffer, -$this->overlap);
                        $bufferPage = $page['page'];
                    }
                }
            }
        }

        if (count($buffer) > max(15, $this->overlap) || ($chunks === [] && $buffer !== [])) {
            $chunks[] = ['page' => $bufferPage, 'heading' => $heading, 'content' => implode(' ', $buffer)];
        }

        return $chunks;
    }

    private function looksLikeHeading(string $para): bool
    {
        $words = str_word_count($para);

        return $words > 0 && $words <= 10 && ! preg_match('/[.!?:;,]$/u', $para) && mb_strlen($para) < 90;
    }
}
