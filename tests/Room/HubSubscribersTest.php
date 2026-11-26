<?php

namespace App\Tests\Room;

use App\Room\HubSubscribers;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HubSubscribersTest extends TestCase
{
    public function testItCountsTheSubscriptionsToATopic()
    {
        $client = new MockHttpClient(static function (string $method, string $url, array $options) {
            self::assertSame('GET', $method);
            self::assertSame('http://localhost:8080/.well-known/mercure/subscriptions/exact/room', $url);

            // a JWT allowing to read the subscriptions, signed with the key
            [$header, $payload, $signature] = explode('.', substr($options['normalized_headers']['authorization'][0], \strlen('Authorization: Bearer ')));
            self::assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', "$header.$payload", 'key', true)), '+/', '-_'), '='), $signature);
            self::assertSame(['mercure' => ['subscribe' => ['/.well-known/mercure/subscriptions{/topic}{/subscriber}']]], json_decode(base64_decode(strtr($payload, '-_', '+/')), true));

            return new MockResponse(json_encode(['type' => 'subscriptions', 'subscriptions' => [
                ['type' => 'subscription', 'topic' => 'room', 'active' => true],
                ['type' => 'subscription', 'topic' => 'room', 'active' => true],
            ]]));
        });

        $this->assertSame(2, (new HubSubscribers($client, 'http://localhost:8080/.well-known/mercure', 'key'))->count('room'));
    }

    public function testNoCountWhenTheHubCantTell()
    {
        $hub = new HubSubscribers(new MockHttpClient(new MockResponse('', ['http_code' => 401])), 'http://localhost:8080/.well-known/mercure', 'key');
        $this->assertNull($hub->count('room'), 'refused');

        $hub = new HubSubscribers(new MockHttpClient(new MockResponse('', ['error' => 'Connection refused'])), 'http://localhost:8080/.well-known/mercure', 'key');
        $this->assertNull($hub->count('room'), 'out of reach');

        $hub = new HubSubscribers(new MockHttpClient(static fn () => self::fail('No key, no request.')), 'http://localhost:8080/.well-known/mercure', '');
        $this->assertNull($hub->count('room'), 'no key');
    }
}
