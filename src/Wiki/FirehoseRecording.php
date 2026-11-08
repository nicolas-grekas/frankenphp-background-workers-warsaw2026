<?php

namespace App\Wiki;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A recording of the stream, for the firehose worker to replay when the
 * network is down: one JSON line per event, with its offset in seconds.
 */
final class FirehoseRecording
{
    public function __construct(
        #[Autowire('%kernel.share_dir%/firehose.ndjson')]
        private readonly string $path,
    ) {
    }

    public function path(): string
    {
        return $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path) && filesize($this->path) > 0;
    }

    /**
     * @return \Generator<int, array{at: float, data: string}>
     */
    public function events(): \Generator
    {
        $file = new \SplFileObject($this->path);
        while (!$file->eof()) {
            $line = $file->fgets();
            if ('' !== trim($line) && \is_array($event = json_decode($line, true))) {
                yield ['at' => (float) $event['at'], 'data' => (string) $event['data']];
            }
        }
    }

    public static function line(float $at, string $data): string
    {
        return json_encode(['at' => round($at, 3), 'data' => $data], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)."\n";
    }
}
