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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class BaseUrlTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const MIRROR = 'https://gravatar.loli.net/avatar/';

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-gravatar');

        $this->prepareDatabase([
            User::class => [
                ['avatar_url' => null] + $this->normalUser(),
            ],
        ]);
    }

    private function avatarUrlOfNormalUser(): string
    {
        $response = $this->send($this->request('GET', '/api/users/2', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode());

        return json_decode($response->getBody()->getContents(), true)['data']['attributes']['avatarUrl'];
    }

    private function saveSettings(array $settings): int
    {
        return $this->send($this->request('POST', '/api/settings', [
            'authenticatedAs' => 1,
            'json'            => $settings,
        ]))->getStatusCode();
    }

    private function assertUsesBase(string $base): void
    {
        $this->assertStringStartsWith($base.md5('normal@machine.local').'.png?', $this->avatarUrlOfNormalUser());
    }

    #[Test]
    public function avatar_url_uses_gravatar_com_by_default(): void
    {
        $this->assertUsesBase('https://www.gravatar.com/avatar/');
    }

    #[Test]
    public function avatar_url_uses_the_configured_mirror(): void
    {
        $this->setting('ianm-gravatar.base-url', self::MIRROR);

        $this->assertUsesBase(self::MIRROR);
    }

    #[Test]
    public function admin_can_save_a_mirror_url(): void
    {
        $this->assertEquals(204, $this->saveSettings(['ianm-gravatar.base-url' => self::MIRROR]));

        $this->assertUsesBase(self::MIRROR);
    }

    #[Test]
    #[DataProvider('clearedValues')]
    public function admin_can_clear_the_mirror_url(string $value): void
    {
        $this->setting('ianm-gravatar.base-url', self::MIRROR);

        $this->assertEquals(204, $this->saveSettings(['ianm-gravatar.base-url' => $value]));

        $this->assertUsesBase('https://www.gravatar.com/avatar/');
    }

    public static function clearedValues(): array
    {
        return [
            'empty string' => [''],
            'whitespace'   => ['  '],
        ];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function saving_an_invalid_mirror_url_is_refused(mixed $value): void
    {
        $this->setting('ianm-gravatar.base-url', self::MIRROR);

        $this->assertEquals(422, $this->saveSettings(['ianm-gravatar.base-url' => $value]));

        $this->assertUsesBase(self::MIRROR);
    }

    public static function invalidValues(): array
    {
        return [
            'file scheme'  => ['file:///etc/'],
            'plain http'   => ['http://mirror.example.com/avatar/'],
            'null'         => [null],
            'query string' => ['https://mirror.example.com/avatar/?v=1'],
            'credentials'  => ['https://user:secret@mirror.example.com/avatar/'],
            'array'        => [['https://mirror.example.com/avatar/']],
        ];
    }
}
