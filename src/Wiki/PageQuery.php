<?php

namespace App\Wiki;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A page to analyze. The analyzer calls the API of the wiki, so only Wikimedia
 * wikis are accepted.
 */
final readonly class PageQuery
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.(wikipedia|wiktionary|wikiquote|wikibooks|wikisource|wikinews|wikiversity|wikivoyage|wikidata|wikimedia|mediawiki|wikifunctions)\.org$/')]
        public string $domain,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $title,
    ) {
    }
}
