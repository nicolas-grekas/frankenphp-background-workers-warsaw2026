<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * The speaker is whoever holds the stage token. Without one configured,
 * nobody is.
 */
final class StageTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        #[Autowire('%env(STAGE_TOKEN)%')]
        private readonly string $token,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        if ('' === $this->token || !hash_equals($this->token, $accessToken)) {
            throw new BadCredentialsException('Invalid stage token.');
        }

        return new UserBadge('stage');
    }
}
