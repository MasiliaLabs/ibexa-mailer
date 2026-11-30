<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/** A logger that keeps what it is told. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }

    /** @return list<string> the messages logged at a level */
    public function messages(string $level): array
    {
        return array_values(array_map(static fn (array $r): string => $r['message'].' '.json_encode($r['context']), array_filter($this->records, static fn (array $r): bool => $r['level'] === $level)));
    }
}
