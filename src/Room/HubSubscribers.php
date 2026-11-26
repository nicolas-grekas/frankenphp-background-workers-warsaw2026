<?php

namespace App\Room;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * How many pages follow a topic on the Mercure hub, from its subscriptions
 * API: the phones in the room, without a request of theirs to count them. The
 * pages subscribe with "match", which the hub lists under "exact".
 */
final class HubSubscribers
{
    private ?string $token = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(MERCURE_URL)%')]
        private readonly string $hubUrl,
        #[Autowire('%env(MERCURE_SUBSCRIBER_JWT_KEY)%')]
        private readonly string $key,
    ) {
    }

    /**
     * @return int|null Null when the hub can't tell within a quarter of a second
     */
    public function count(string $topic): ?int
    {
        if ('' === $this->key) {
            return null;
        }

        try {
            $subscriptions = $this->httpClient->request('GET', $this->hubUrl.'/subscriptions/exact/'.rawurlencode($topic), [
                'auth_bearer' => $this->token ??= $this->token(),
                'timeout' => 0.25,
                'max_duration' => 0.25,
            ])->toArray()['subscriptions'] ?? [];
        } catch (ExceptionInterface) {
            return null;
        }

        return \count($subscriptions);
    }

    /**
     * A JWT allowing to read the subscriptions, signed with the key of the subscribers.
     */
    private function token(): string
    {
        $encode = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $unsigned = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], \JSON_THROW_ON_ERROR)).'.'
            .$encode(json_encode(['mercure' => ['subscribe' => ['/.well-known/mercure/subscriptions{/topic}{/subscriber}']]], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));

        return $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, $this->key, true));
    }
}
