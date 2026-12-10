<?php

/*
 * This file is part of ianm/gravatar.
 *
 * Copyright (c) 2021 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\Gravatar\Api\Controllers;

use Flarum\Http\Exception\RouteNotFoundException;
use Flarum\Settings\SettingsRepositoryInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Response;
use IanM\Gravatar\Exceptions\GravatarNotFoundException;
use IanM\Gravatar\Gravatar;
use Illuminate\Support\Arr;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class GetGravatarImageController implements RequestHandlerInterface
{
    /**
     * Raster types only: an SVG served from the forum's origin could run script.
     */
    private const ALLOWED_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private const MAX_BYTES = 1024 * 1024;

    public function __construct(
        private Gravatar $gravatar,
        private SettingsRepositoryInterface $settings,
        private Client $client
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!(bool) $this->settings->get('ianm-gravatar.proxy')) {
            throw new RouteNotFoundException();
        }

        $id = (int) Arr::get($request->getQueryParams(), 'id');
        $size = (int) Arr::get($request->getQueryParams(), 's', Gravatar::SIZES[1]);

        // Only proxy the sizes we hand out in srcsets, so the proxy can't be
        // used to fetch arbitrary sizes from the upstream.
        if (!in_array($size, Gravatar::SIZES, true)) {
            $size = Gravatar::SIZES[1];
        }

        $reject = fn () => throw new GravatarNotFoundException();

        try {
            // The upstream may be an admin-chosen mirror: a redirect could send
            // the forum server to an internal address, and a slow or oversized
            // response must not hold a worker. Not streamed, so cURL enforces
            // the total timeout and the progress callback can abort the transfer.
            $res = $this->client->request('GET', $this->gravatar->getRemote($id, $size), [
                'headers'         => ['Accept' => implode(', ', self::ALLOWED_TYPES)],
                'allow_redirects' => false,
                'connect_timeout' => 3,
                'timeout'         => 5,
                'on_headers'      => function (ResponseInterface $res) use ($reject) {
                    if (
                        $res->getStatusCode() !== 200
                        || !in_array($this->mediaType($res), self::ALLOWED_TYPES, true)
                        || (int) $res->getHeaderLine('Content-Length') > self::MAX_BYTES
                    ) {
                        $reject();
                    }
                },
                'progress' => function (int $total, int $downloaded) use ($reject) {
                    if ($downloaded > self::MAX_BYTES) {
                        $reject();
                    }
                },
            ]);
        } catch (GuzzleException $e) {
            if ($e->getPrevious() instanceof GravatarNotFoundException || ($e->getCode() > 0 && $e->getCode() < 500)) {
                throw new GravatarNotFoundException();
            }

            throw $e;
        }

        $contents = (string) $res->getBody();

        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw new GravatarNotFoundException();
        }

        return new Response(200, [
            'Content-Type'            => $this->mediaType($res),
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $contents);
    }

    private function mediaType(ResponseInterface $res): string
    {
        return strtolower(trim(explode(';', $res->getHeaderLine('Content-Type'))[0]));
    }
}
