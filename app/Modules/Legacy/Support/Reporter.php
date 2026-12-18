<?php

namespace App\Modules\Legacy\Support;

/**
 * Collects what a step may say out loud: counts, reason codes and legacy ids.
 * Codes and ids are checked here, so a name or an email cannot reach the output by mistake.
 */
class Reporter
{
    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var array<string, array<string, list<string>>> */
    private array $ids = [];

    /** @var list<string> */
    private array $lines = [];

    public function __construct(private readonly string $step) {}

    public function count(string $group, string $code, int $n = 1, ?string $id = null): void
    {
        $code = $this->safeCode($code);
        $this->counts[$group][$code] = ($this->counts[$group][$code] ?? 0) + $n;
        if ($id !== null) {
            $this->ids[$group][$code][] = $this->safeId($id);
        }
    }

    public function get(string $group, string $code): int
    {
        return $this->counts[$group][$code] ?? 0;
    }

    /** @return array<string, int> */
    public function group(string $group): array
    {
        return $this->counts[$group] ?? [];
    }

    /** A free line made only of safe tokens (labels, header names, numbers). */
    public function line(string $text): void
    {
        $this->lines[] = $text;
    }

    /** @return list<string> */
    public function render(int $maxIds = 40): array
    {
        $out = ["== {$this->step} =="];
        foreach ($this->counts as $group => $codes) {
            $parts = [];
            foreach ($codes as $code => $n) {
                $parts[] = "{$code} {$n}";
            }
            $out[] = "{$group}: ".implode('  ', $parts);
            foreach ($this->ids[$group] ?? [] as $code => $ids) {
                $shown = array_slice($ids, 0, $maxIds);
                $more = count($ids) - count($shown);
                $out[] = "  {$code} ids: ".implode(',', $shown).($more > 0 ? " (+{$more} more)" : '');
            }
        }

        return array_merge($out, $this->lines);
    }

    private function safeCode(string $code): string
    {
        return preg_match('/^[A-Za-z0-9_:\-]{1,60}$/', $code) === 1 ? $code : 'BAD_CODE';
    }

    private function safeId(string $id): string
    {
        return preg_match('/^[A-Za-z0-9_:\-]{1,40}$/', $id) === 1 ? $id : 'h:'.substr(sha1($id), 0, 8);
    }
}
