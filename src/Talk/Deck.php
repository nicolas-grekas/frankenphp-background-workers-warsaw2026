<?php

namespace App\Talk;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Finder\Finder;
use Twig\Environment;

/**
 * The slides of a deck, the talk or the warmup of the opening: one template
 * per slide in templates/<deck>/slides, in the order of their file names, each
 * with a "slide" block, an optional "notes" block for the presenter, and an
 * optional "layout" block naming a layout of talk.css.
 */
final class Deck
{
    public function __construct(
        private readonly Environment $twig,
        #[Autowire('%kernel.project_dir%/templates')]
        private readonly string $templates,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<array{name: string, layout: string, html: string, notes: string}>
     */
    public function slides(string $deck = 'talk', array $context = []): array
    {
        $slides = [];
        foreach ((new Finder())->files()->in(\sprintf('%s/%s/slides', $this->templates, $deck))->name('*.html.twig')->sortByName() as $file) {
            $template = $this->twig->load(\sprintf('%s/slides/%s', $deck, $file->getFilename()));
            $slides[] = [
                'name' => $file->getBasename('.html.twig'),
                'layout' => trim($template->hasBlock('layout') ? $template->renderBlock('layout', $context) : ''),
                'html' => $template->renderBlock('slide', $context),
                'notes' => trim($template->hasBlock('notes') ? $template->renderBlock('notes', $context) : ''),
            ];
        }

        return $slides;
    }
}
