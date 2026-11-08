<?php

namespace App\Room;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The record of the room, on disk: the vars of the room worker survive a
 * restart of the workers, not one of the server, and the record of the
 * opening is the one to beat at the talk. Kept in the share directory, which
 * survives cache:clear.
 */
final class RecordStore
{
    public function __construct(
        #[Autowire('%kernel.share_dir%/room-record.json')]
        private readonly string $file,
        private readonly Filesystem $filesystem,
    ) {
    }

    /**
     * @return array{seconds: float, taps: int, phones: int, at: float, beat: ?float}|null
     */
    public function load(): ?array
    {
        try {
            return json_decode($this->filesystem->readFile($this->file), true, flags: \JSON_THROW_ON_ERROR);
        } catch (IOException|\JsonException) {
            // no record yet, or a file that isn't one
            return null;
        }
    }

    /**
     * @param array{seconds: float, taps: int, phones: int, at: float, beat: ?float}|null $record
     */
    public function save(?array $record): void
    {
        if (null === $record) {
            $this->filesystem->remove($this->file);
        } else {
            $this->filesystem->dumpFile($this->file, json_encode($record, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION));
        }
    }
}
