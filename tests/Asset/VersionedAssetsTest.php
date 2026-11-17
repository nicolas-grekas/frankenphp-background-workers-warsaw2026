<?php

namespace App\Tests\Asset;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A deploy changes the URL of every file it changes, the modules a module
 * imports included, so no cache serves an older copy.
 */
final class VersionedAssetsTest extends WebTestCase
{
    public function testTheDeckLoadsVersionedFiles()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/talk');

        $this->assertResponseIsSuccessful();
        $version = substr(hash_file('xxh128', \dirname(__DIR__, 2).'/public/js/talk.js'), 0, 8);
        $this->assertSame('/js/talk.js?v='.$version, $crawler->filter('script[type="module"]')->attr('src'));
        $this->assertMatchesRegularExpression('{^/talk\.css\?v=[0-9a-f]{8}$}', $crawler->filter('link[href^="/talk.css"]')->attr('href'));

        $imports = json_decode($crawler->filter('script[type="importmap"]')->text(), true)['imports'];
        $this->assertMatchesRegularExpression('{^/js/live\.js\?v=[0-9a-f]{8}$}', $imports['/js/live.js']);
        $this->assertArrayHasKey('/js/wiki-time.js', $imports);
    }

    /**
     * As served from the subfolder of live.symfony.com: what the modules
     * import resolves under the prefix, so the map's keys carry it.
     */
    public function testUnderAPrefix()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/frankenphp/talk', server: [
            'SCRIPT_NAME' => '/frankenphp/index.php',
            'SCRIPT_FILENAME' => \dirname(__DIR__, 2).'/public/index.php',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('/frankenphp/js/talk.js?v=', $crawler->filter('script[type="module"]')->attr('src'));
        $imports = json_decode($crawler->filter('script[type="importmap"]')->text(), true)['imports'];
        $this->assertStringStartsWith('/frankenphp/js/live.js?v=', $imports['/frankenphp/js/live.js']);
    }
}
