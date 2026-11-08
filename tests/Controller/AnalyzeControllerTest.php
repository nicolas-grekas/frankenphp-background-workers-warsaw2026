<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AnalyzeControllerTest extends WebTestCase
{
    /**
     * The analyzer calls the API of the wiki it is given: anything but a
     * Wikimedia wiki is refused before a task is sent.
     */
    public function testOnlyWikimediaWikis()
    {
        $client = static::createClient();

        foreach (['127.0.0.1', 'localhost:2019', 'evil.example', 'wikipedia.org.evil.example', ''] as $domain) {
            $client->request('GET', '/analyze', ['domain' => $domain, 'title' => 'PHP']);
            $this->assertResponseStatusCodeSame(422, $domain);
        }

        $client->request('GET', '/analyze', ['domain' => 'en.wikipedia.org', 'title' => '']);
        $this->assertResponseStatusCodeSame(422);
    }
}
