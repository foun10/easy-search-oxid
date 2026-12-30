<?php
declare(strict_types=1);

namespace foun10\EasySearch\Meili;

/**
 * Minimal HTTP client for the Meilisearch API.
 *
 * Hand written on top of curl rather than pulling in meilisearch/meilisearch-php.
 * The official client brings its own PSR-18 stack, and this module needs eight
 * endpoints - documents, settings, search, stats, tasks, indexes, swap and
 * health. A dependency that has to be composer-required into the shop and kept
 * in step with the shop's own Guzzle version is a poor trade for that.
 *
 * Every call is synchronous. Writes to Meilisearch are asynchronous by design:
 * they return a task ID and the caller decides whether to wait, which is what
 * makes bulk indexing fast - see MeiliIndexWriter.
 */
class MeiliClient
{
    /**
     * Refusing quickly matters more than reaching a slow instance: the search
     * page falls back to the shop's own search when the engine is unavailable,
     * and a customer should not wait out a TCP timeout for that.
     */
    protected const VISITOR_CONNECT_TIMEOUT_SECONDS = 2;

    /**
     * A server that accepts the connection and then hangs must not hold the
     * page either.
     */
    protected const VISITOR_TIMEOUT_SECONDS = 5;

    /**
     * For a rebuild and the admin, where nobody waits for a shop page.
     */
    protected const CONNECT_TIMEOUT_SECONDS = 10;

    /**
     * Generous, because the same client also carries the document pushes of a
     * rebuild.
     */
    protected const TIMEOUT_SECONDS = 120;

    /**
     * A rebuild sends hundreds of requests, and one failed connection must not
     * end it. Fewer attempts in a web request, which has a time limit of its
     * own.
     */
    protected const CONSOLE_ATTEMPTS = 5;
    protected const WEB_ATTEMPTS = 2;
    protected const RETRY_PAUSE_SECONDS = 2;

    /**
     * How often a wait loop asks whether a task has finished. Meilisearch has
     * no blocking endpoint for this, so it is polling either way.
     */
    protected const POLL_INTERVAL_MICROSECONDS = 50000;

    /**
     * For tasks that take longer than a moment, as the import of a whole
     * catalogue does.
     */
    protected const SLOW_POLL_INTERVAL_MICROSECONDS = 500000;
    protected const SLOW_POLL_AFTER_SECONDS = 2.0;

    /**
     * Kept between the requests, so they share one connection.
     *
     * @var \CurlHandle|resource|null
     */
    protected $handle = null;

    protected MeiliConfiguration $configuration;

    public function __construct(MeiliConfiguration $configuration)
    {
        $this->configuration = $configuration;
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, null, $query);
    }

    /**
     * @param array<mixed>|null     $payload
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    public function post(string $path, ?array $payload = null, array $query = []): array
    {
        return $this->request('POST', $path, $payload, $query);
    }

    /**
     * A search somebody waits for: short timeouts and one attempt.
     *
     * @param array<mixed> $payload
     *
     * @return array<mixed>
     */
    public function search(string $path, array $payload): array
    {
        return $this->request('POST', $path, $payload, [], true);
    }

    /**
     * A read somebody waits for: short timeouts and one attempt.
     *
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    public function probe(string $path, array $query = []): array
    {
        return $this->request('GET', $path, null, $query, true);
    }

    /**
     * @param array<mixed>|null     $payload
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    public function put(string $path, ?array $payload = null, array $query = []): array
    {
        return $this->request('PUT', $path, $payload, $query);
    }

    /**
     * @param array<mixed>|null $payload
     *
     * @return array<mixed>
     */
    public function patch(string $path, ?array $payload = null): array
    {
        return $this->request('PATCH', $path, $payload);
    }

    /**
     * @return array<mixed>
     */
    public function delete(string $path): array
    {
        return $this->request('DELETE', $path);
    }

    /**
     * @param array<mixed>|null     $payload
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    public function request(
        string $method,
        string $path,
        ?array $payload = null,
        array $query = [],
        bool $isVisitorWaiting = false
    ): array {
        $url = $this->configuration->getHost() . '/' . ltrim($path, '/');

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $attempts = $isVisitorWaiting ? 1 : $this->getMaxAttempts();

        for ($attempt = 1; ; $attempt++) {
            $response = $this->send($method, $url, $payload, $isVisitorWaiting);

            if ($response['body'] !== null) {
                return $this->decode($response['body'], $response['status'], $method . ' ' . $path);
            }

            // Without a connection nothing was sent, so anything may be
            // repeated. After that only reading may: swapping two indexes twice
            // would undo the swap.
            $isRepeatable = $method === 'GET' || !$response['connected'];

            if ($attempt >= $attempts || !$isRepeatable) {
                throw new MeiliException(
                    sprintf('Meilisearch unreachable at %s: %s', $url, $response['error']),
                    0,
                    'connection_failed'
                );
            }

            $this->pause(self::RETRY_PAUSE_SECONDS * 1000000);
        }
    }

    /**
     * One attempt. The body is null when no answer arrived.
     *
     * @param array<mixed>|null $payload
     *
     * @return array{body: ?string, status: int, error: string, connected: bool}
     */
    protected function send(string $method, string $url, ?array $payload, bool $isVisitorWaiting): array
    {
        if ($this->handle === null) {
            $this->handle = curl_init();
        } else {
            // Forgets the options of the previous request, not its connection.
            curl_reset($this->handle);
        }

        $headers = ['Content-Type: application/json'];
        $key = $this->configuration->getApiKey();

        if ($key !== '') {
            $headers[] = 'Authorization: Bearer ' . $key;
        }

        curl_setopt_array($this->handle, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => $isVisitorWaiting
                ? self::VISITOR_CONNECT_TIMEOUT_SECONDS
                : self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => $isVisitorWaiting ? self::VISITOR_TIMEOUT_SECONDS : self::TIMEOUT_SECONDS,
        ]);

        if ($payload !== null) {
            curl_setopt(
                $this->handle,
                CURLOPT_POSTFIELDS,
                // Slashes appear in category paths, and leaving unicode
                // unescaped halves the payload on a German catalogue.
                (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );
        }

        $body = curl_exec($this->handle);

        return [
            'body' => $body === false ? null : (string) $body,
            'status' => (int) curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE),
            'error' => curl_error($this->handle),
            'connected' => (float) curl_getinfo($this->handle, CURLINFO_PRETRANSFER_TIME) > 0.0,
        ];
    }

    protected function getMaxAttempts(): int
    {
        return PHP_SAPI === 'cli' ? self::CONSOLE_ATTEMPTS : self::WEB_ATTEMPTS;
    }

    protected function pause(int $microseconds): void
    {
        usleep($microseconds);
    }

    /**
     * Blocks until a write task has been processed, and fails loudly if it did
     * not succeed.
     *
     * Meilisearch acknowledges a write immediately and applies it in the
     * background, so "the request came back 202" says nothing about whether the
     * documents are searchable - or whether they were rejected. Anything that
     * has to observe its own writes goes through here.
     *
     * @return array<mixed> The finished task
     */
    public function waitForTask(int $taskUid, float $timeoutSeconds = 900.0): array
    {
        $start = microtime(true);
        $deadline = $start + $timeoutSeconds;

        while (true) {
            $task = $this->get('/tasks/' . $taskUid);
            $status = (string) ($task['status'] ?? '');

            if ($status === 'succeeded') {
                return $task;
            }

            if ($status === 'failed' || $status === 'canceled') {
                throw new MeiliException(
                    sprintf(
                        'Meilisearch task %d %s: %s',
                        $taskUid,
                        $status,
                        (string) ($task['error']['message'] ?? 'no message')
                    ),
                    0,
                    (string) ($task['error']['code'] ?? '')
                );
            }

            if (microtime(true) > $deadline) {
                throw new MeiliException(sprintf(
                    'Meilisearch task %d still %s after %ds',
                    $taskUid,
                    $status,
                    (int) $timeoutSeconds
                ));
            }

            $this->pause(microtime(true) - $start < self::SLOW_POLL_AFTER_SECONDS
                ? self::POLL_INTERVAL_MICROSECONDS
                : self::SLOW_POLL_INTERVAL_MICROSECONDS);
        }
    }

    /**
     * Is the instance up? Answered without throwing, so it can be used to
     * decide whether to even try.
     */
    public function isReachable(): bool
    {
        try {
            $health = $this->probe('/health');
        } catch (MeiliException $exception) {
            return false;
        }

        return ($health['status'] ?? '') === 'available';
    }

    /**
     * @return array<mixed>
     */
    protected function decode(string $body, int $status, string $context): array
    {
        // 204 on a delete, and an empty body on anything that has nothing to
        // say - json_decode('') is an error, not an empty array.
        $decoded = $body === '' ? [] : json_decode($body, true);

        if ($status >= 400) {
            throw new MeiliException(
                sprintf(
                    'Meilisearch %s failed (%d): %s',
                    $context,
                    $status,
                    is_array($decoded) ? (string) ($decoded['message'] ?? $body) : $body
                ),
                $status,
                is_array($decoded) ? (string) ($decoded['code'] ?? '') : ''
            );
        }

        if (!is_array($decoded)) {
            throw new MeiliException(
                sprintf('Meilisearch %s returned no usable JSON: %s', $context, mb_substr($body, 0, 200)),
                $status
            );
        }

        return $decoded;
    }
}
