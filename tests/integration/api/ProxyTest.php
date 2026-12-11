<?php

/*
 * This file is part of ianm/gravatar.
 *
 * Copyright (c) 2021 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\Gravatar\Tests\integration\api;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ProxyTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const MIRROR = 'https://gravatar.loli.net/avatar/';

    /**
     * @var array<int, array{request: \Psr\Http\Message\RequestInterface, options: array}>
     */
    private array $history = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-gravatar');

        $this->setting('ianm-gravatar.proxy', '1');
        $this->setting('ianm-gravatar.base-url', self::MIRROR);

        $this->prepareDatabase([
            User::class => [
                ['avatar_url' => null] + $this->normalUser(),
            ],
        ]);
    }

    private function mockUpstream(Response $response): void
    {
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::history($this->history));

        $this->app()->getContainer()->instance(Client::class, new Client(['handler' => $stack]));
    }

    private function fetchAvatar(array $query = [])
    {
        $request = $this->request('GET', '/api/users/2/gravatar.jpg');

        return $this->send($query ? $request->withQueryParams($query) : $request);
    }

    #[Test]
    public function fetches_from_the_configured_mirror(): void
    {
        $this->mockUpstream(new Response(200, ['Content-Type' => 'image/png'], 'png-bytes'));

        $response = $this->fetchAvatar(['s' => '200']);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('image/png', $response->getHeaderLine('Content-Type'));
        $this->assertEquals('png-bytes', (string) $response->getBody());

        $this->assertCount(1, $this->history);
        $this->assertStringStartsWith(
            self::MIRROR.md5('normal@machine.local').'.png?s=200&',
            (string) $this->history[0]['request']->getUri()
        );
    }

    #[Test]
    public function does_not_follow_redirects_and_sets_timeouts(): void
    {
        $this->mockUpstream(new Response(200, ['Content-Type' => 'image/png'], 'png-bytes'));

        $this->fetchAvatar();

        $options = $this->history[0]['options'];

        $this->assertFalse($options['allow_redirects']);
        $this->assertGreaterThan(0, $options['connect_timeout']);
        $this->assertGreaterThan(0, $options['timeout']);
        $this->assertArrayNotHasKey('stream', $options, 'Streaming would bypass cURL and its total timeout.');
    }

    #[Test]
    public function sandboxes_the_proxied_image(): void
    {
        $this->mockUpstream(new Response(200, ['Content-Type' => 'image/png'], 'png-bytes'));

        $response = $this->fetchAvatar();

        $this->assertStringContainsString("default-src 'none'", $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringContainsString('sandbox', $response->getHeaderLine('Content-Security-Policy'));
    }

    #[Test]
    #[DataProvider('refusedResponses')]
    public function refuses_unexpected_upstream_responses(int $status, array $headers, string $body): void
    {
        $this->mockUpstream(new Response($status, $headers, $body));

        $this->assertEquals(404, $this->fetchAvatar()->getStatusCode());
    }

    public static function refusedResponses(): array
    {
        return [
            'svg'                => [200, ['Content-Type' => 'image/svg+xml'], '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'html'               => [200, ['Content-Type' => 'text/html'], '<p>hi</p>'],
            'redirect'           => [302, ['Location' => 'http://127.0.0.1/'], ''],
            'empty'              => [200, ['Content-Type' => 'image/png'], ''],
            'not found'          => [404, ['Content-Type' => 'image/png'], 'png-bytes'],
            'declared too large' => [200, ['Content-Type' => 'image/png', 'Content-Length' => (string) (1024 * 1024 + 1)], 'png-bytes'],
            'too large'          => [200, ['Content-Type' => 'image/png'], str_repeat('x', 1024 * 1024 + 1)],
        ];
    }
}
