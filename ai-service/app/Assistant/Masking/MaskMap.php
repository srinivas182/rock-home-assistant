<?php

namespace App\Assistant\Masking;

/**
 * Reversible mapping between real values and placeholders for one
 * conversation, e.g. "Maria Lopez" <-> "AGENT_3".
 *
 * Stored encrypted on the conversation so a follow-up question reuses the
 * same placeholders. It never leaves our server.
 */
final class MaskMap
{
    /** @var array<string,string> placeholder => real value */
    private array $byToken = [];

    /** @var array<string,string> normalised real value => placeholder */
    private array $byValue = [];

    /** @var array<string,int> */
    private array $counters = [];

    public static function fromArray(array $data): self
    {
        $map = new self;
        foreach (($data['tokens'] ?? []) as $token => $value) {
            $map->byToken[$token] = $value;
            $map->byValue[self::norm($value)] = $token;
        }
        $map->counters = $data['counters'] ?? [];

        return $map;
    }

    public function toArray(): array
    {
        return ['tokens' => $this->byToken, 'counters' => $this->counters];
    }

    public function tokenFor(string $value, string $kind): string
    {
        $key = self::norm($value);
        if (isset($this->byValue[$key])) {
            return $this->byValue[$key];
        }
        $n = ($this->counters[$kind] ?? 0) + 1;
        $this->counters[$kind] = $n;
        $token = $kind.'_'.$n;
        $this->byToken[$token] = $value;
        $this->byValue[$key] = $token;

        return $token;
    }

    /**
     * Replace every known real value inside free text with its placeholder.
     * Longest values first so "Maria Lopez" wins over "Maria".
     */
    public function maskKnownValues(string $text): string
    {
        $values = array_keys($this->byValue);
        usort($values, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($values as $norm) {
            if (mb_strlen($norm) < 3) {
                continue;
            }
            $token = $this->byValue[$norm];
            $real = $this->byToken[$token];
            $text = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($real, '/').'(?![\p{L}\p{N}])/iu', $token, $text) ?? $text;
        }

        return $text;
    }

    /**
     * Put real values back. Unknown placeholders are left as written.
     */
    public function unmask(string $text): string
    {
        return preg_replace_callback(
            '/\b(AGENT|CLIENT|PERSON|EMAIL|PHONE|ADDRESS|STAFF|LEAD)_(\d+)\b/',
            fn ($m) => $this->byToken[$m[0]] ?? $m[0],
            $text
        ) ?? $text;
    }

    public function count(): int
    {
        return count($this->byToken);
    }

    private static function norm(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? $value));
    }
}
