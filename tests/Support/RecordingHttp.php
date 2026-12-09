<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientResponse;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\PendingRequestContract;

/**
 * An outbound HTTP client that records every request and answers from a queue.
 *
 * Answers default to `200 {}`. A test queues a status, or a status with a body,
 * for the next call — and a body that contains a sentinel, so a test can prove
 * the sentinel never reaches an exception.
 */
final class RecordingHttp implements HttpClientPort
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    public array $sent = [];

    /** @var list<HttpClientResponse> */
    private array $queue = [];

    public function queue(int $status, string $body = '{}'): void
    {
        $this->queue[] = new HttpClientResponse($status, $body);
    }

    public function request(string $method, string $url, array $options = []): HttpClientResponse
    {
        $this->sent[] = ['method' => $method, 'url' => $url, 'options' => $options];

        return array_shift($this->queue) ?? new HttpClientResponse(200, '{}');
    }

    public function get(string $url, array $query = []): HttpClientResponse
    {
        return $this->request('GET', $url, ['query' => $query]);
    }

    public function post(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('POST', $url, ['json' => $data]);
    }

    public function put(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('PUT', $url, ['json' => $data]);
    }

    public function patch(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('PATCH', $url, ['json' => $data]);
    }

    public function delete(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('DELETE', $url, ['json' => $data]);
    }

    public function pending(): PendingRequestContract
    {
        throw new \LogicException('RecordingHttp: the fluent builder is not used by this module.');
    }
}
