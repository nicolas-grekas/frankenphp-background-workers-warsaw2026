<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The room is full of developers: cueing it or restarting the workers takes
 * the stage token.
 */
final class StageControllerTest extends WebTestCase
{
    public function testTheStageTakesTheToken()
    {
        $client = static::createClient();

        foreach (['/stage/race', '/stage/lobby', '/stage/lights', '/stage/reset', '/workers/restart'] as $url) {
            $client->request('POST', $url);
            $this->assertResponseStatusCodeSame(401, $url);

            $client->request('POST', $url, server: ['HTTP_AUTHORIZATION' => 'Bearer not-the-token']);
            $this->assertResponseStatusCodeSame(401, $url);
        }
    }
}
