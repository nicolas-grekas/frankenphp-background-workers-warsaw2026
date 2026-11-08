<?php

namespace App\Talk;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Where the room joins, as printed on the slides: the public URL of the app
 * when it is set, the one the deck was opened with otherwise.
 */
final class JoinLink
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(APP_PUBLIC_URL)%')]
        private readonly string $publicUrl,
    ) {
    }

    #[AsTwigFunction('join_url')]
    public function url(): string
    {
        if ('' === $this->publicUrl) {
            return $this->urlGenerator->generate('play', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return rtrim($this->publicUrl, '/').$this->urlGenerator->generate('play');
    }

    /**
     * The join URL as an SVG QR code.
     */
    #[AsTwigFunction('join_qr_code', isSafe: ['html'])]
    public function qrCode(): string
    {
        return (new QRCode(new QROptions([
            'eccLevel' => EccLevel::M,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
            'connectPaths' => true,
        ])))->render($this->url());
    }
}
