<?php

namespace App\Wiki;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The last report of each page analyzed, for the analyzer to fall back on
 * when the network is down. Kept in the share directory, which survives
 * cache:clear.
 */
final class AnalysisArchive
{
    public function __construct(
        #[Autowire('%kernel.share_dir%/analyses')]
        private readonly string $directory,
        private readonly Filesystem $filesystem,
    ) {
    }

    /**
     * @param array<string, mixed> $report
     */
    public function save(string $domain, string $title, array $report): void
    {
        $this->filesystem->dumpFile($this->file($domain, $title), json_encode($report, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $domain, string $title): ?array
    {
        $file = $this->file($domain, $title);

        return is_file($file) ? json_decode(file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR) : null;
    }

    private function file(string $domain, string $title): string
    {
        return \sprintf('%s/%s.json', $this->directory, hash('xxh128', $domain."\0".strtr($title, '_', ' ')));
    }
}
