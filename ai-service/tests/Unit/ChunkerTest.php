<?php

namespace Tests\Unit;

use App\Assistant\Knowledge\Chunker;
use PHPUnit\Framework\TestCase;

class ChunkerTest extends TestCase
{
    public function test_long_text_is_split_with_overlap_and_pages_kept(): void
    {
        $page1 = "Revenue share\n\n".str_repeat('alpha ', 300);
        $page2 = str_repeat('beta ', 200);
        $chunks = (new Chunker(220, 40))->chunk([['page' => 1, 'text' => $page1], ['page' => 2, 'text' => $page2]]);

        $this->assertGreaterThanOrEqual(2, count($chunks));
        $this->assertSame(1, $chunks[0]['page']);
        $this->assertSame('Revenue share', $chunks[0]['heading']);
        foreach ($chunks as $c) {
            $this->assertLessThanOrEqual(260, str_word_count($c['content']));
        }
    }

    public function test_short_text_gives_one_chunk(): void
    {
        $chunks = (new Chunker)->chunk([['page' => null, 'text' => 'Fees are billed monthly.']]);

        $this->assertCount(1, $chunks);
        $this->assertSame('Fees are billed monthly.', $chunks[0]['content']);
    }
}
