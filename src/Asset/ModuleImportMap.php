<?php

namespace App\Asset;

use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Finder\Finder;
use Twig\Attribute\AsTwigFunction;

/**
 * The import map of the pages: a module imports another as "./live.js", a
 * URL without the version of its file, so the map points each module's plain
 * URL to its versioned one.
 */
final class ModuleImportMap
{
    public function __construct(
        private readonly Packages $packages,
        #[Autowire('%kernel.project_dir%/public')]
        private readonly string $publicDir,
    ) {
    }

    #[AsTwigFunction('module_import_map', isSafe: ['html'])]
    public function render(): string
    {
        $imports = [];
        foreach ((new Finder())->files()->in($this->publicDir.'/js')->name('*.js')->sortByName() as $file) {
            $url = $this->packages->getUrl('js/'.$file->getRelativePathname());
            $imports[strtok($url, '?')] = $url;
        }

        return \sprintf('<script type="importmap">%s</script>', json_encode(['imports' => $imports], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG));
    }
}
