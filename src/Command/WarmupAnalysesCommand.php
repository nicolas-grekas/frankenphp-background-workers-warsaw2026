<?php

namespace App\Command;

use App\Wiki\PageAnalyzer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:analyses:warmup', 'Analyzes pages ahead of a talk, so that their reports are archived for when the network is down')]
final class WarmupAnalysesCommand
{
    public function __construct(
        private readonly PageAnalyzer $analyzer,
    ) {
    }

    /**
     * @param list<string> $pages
     */
    public function __invoke(SymfonyStyle $io, #[Argument('Pages as domain/title, like en.wikipedia.org/PHP')] array $pages): int
    {
        $status = Command::SUCCESS;
        foreach ($pages as $page) {
            [$domain, $title] = explode('/', $page, 2) + [1 => ''];
            try {
                $report = $this->analyzer->analyze($domain, $title, static fn (): bool => true);
                $io->writeln(\sprintf('%s: %d edits by %d editors%s', $page, $report['revisions'], $report['editors'], ($report['archived'] ?? false) ? ', from the archive' : ''));
            } catch (\Throwable $e) {
                $io->error(\sprintf('%s: %s', $page, $e->getMessage()));
                $status = Command::FAILURE;
            }
        }

        return $status;
    }
}
