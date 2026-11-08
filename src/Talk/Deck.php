<?php

namespace App\Talk;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Finder\Finder;
use Twig\Environment;

/**
 * The slides of the talk: one template per slide in templates/talk/slides,
 * in the order of their file names, each with a "slide" block, an optional
 * "notes" block for the presenter, and an optional "layout" block naming a
 * layout of talk.css.
 */
final class Deck
{
    public function __construct(
        private readonly Environment $twig,
        #[Autowire('%kernel.project_dir%/templates/talk/slides')]
        private readonly string $directory,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<array{name: string, layout: string, html: string, notes: string}>
     */
    public function slides(array $context = []): array
    {
        $slides = [];
        foreach ((new Finder())->files()->in($this->directory)->name('*.html.twig')->sortByName() as $file) {
            $template = $this->twig->load('talk/slides/'.$file->getFilename());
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
