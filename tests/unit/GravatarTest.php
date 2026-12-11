<?php

/*
 * This file is part of ianm/gravatar.
 *
 * Copyright (c) 2021 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\Gravatar\Tests\unit;

use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\unit\TestCase;
use Flarum\User\User;
use IanM\Gravatar\Gravatar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class GravatarTest extends TestCase
{
    private const HASH = 'b58996c504c5638798eb6b511e6f49af';

    private function gravatar(?string $baseUrl): Gravatar
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn (string $key) => match ($key) {
            'ianm-gravatar.base-url' => $baseUrl,
            'ianm-gravatar.default'  => 'mp',
            'ianm-gravatar.rating'   => 'g',
            default                  => null,
        });

        return new Gravatar($settings, $this->createStub(UrlGenerator::class));
    }

    private function user(): User
    {
        $user = new User();
        $user->email = ' User@Example.com ';

        return $user;
    }

    #[Test]
    #[DataProvider('defaultBaseUrls')]
    public function falls_back_to_gravatar_com(?string $baseUrl): void
    {
        $url = $this->gravatar($baseUrl)->getForUser($this->user());

        $this->assertSame('https://www.gravatar.com/avatar/'.self::HASH.'.png?s=100&d=mp&r=g', $url);
    }

    public static function defaultBaseUrls(): array
    {
        return [
            'unset'              => [null],
            'empty'              => [''],
            'whitespace'         => ['   '],
            'not a url'          => ['gravatar.loli.net/avatar/'],
            'file scheme'        => ['file:///etc/'],
            'javascript scheme'  => ['javascript:alert(1)//'],
            'ftp scheme'         => ['ftp://mirror.example.com/avatar/'],
            'plain http'         => ['http://mirror.example.com/avatar/'],
            'query string'       => ['https://mirror.example.com/avatar/?v=1'],
            'empty query string' => ['https://mirror.example.com/avatar/?'],
            'fragment'           => ['https://mirror.example.com/avatar/#'],
            'credentials'        => ['https://user:secret@mirror.example.com/avatar/'],
        ];
    }

    #[Test]
    #[DataProvider('customBaseUrls')]
    public function uses_the_configured_mirror(string $baseUrl, string $expectedBase): void
    {
        $url = $this->gravatar($baseUrl)->getForUser($this->user(), 200);

        $this->assertSame($expectedBase.self::HASH.'.png?s=200&d=mp&r=g', $url);
    }

    public static function customBaseUrls(): array
    {
        return [
            'trailing slash'         => ['https://gravatar.loli.net/avatar/', 'https://gravatar.loli.net/avatar/'],
            'no trailing slash'      => ['https://sdn.geekzu.org/avatar', 'https://sdn.geekzu.org/avatar/'],
            'surrounding whitespace' => [' https://cravatar.cn/avatar/ ', 'https://cravatar.cn/avatar/'],
            'upper-case scheme'      => ['HTTPS://cravatar.cn/avatar/', 'HTTPS://cravatar.cn/avatar/'],
            'port'                   => ['https://mirror.example.com:8443/avatar/', 'https://mirror.example.com:8443/avatar/'],
        ];
    }

    #[Test]
    public function srcset_uses_the_configured_mirror(): void
    {
        $srcset = $this->gravatar('https://gravatar.loli.net/avatar/')->getSrcsetForUser($this->user());

        $this->assertSame(
            'https://gravatar.loli.net/avatar/'.self::HASH.'.png?s=100&d=mp&r=g 1x, '
            .'https://gravatar.loli.net/avatar/'.self::HASH.'.png?s=200&d=mp&r=g 2x, '
            .'https://gravatar.loli.net/avatar/'.self::HASH.'.png?s=300&d=mp&r=g 3x',
            $srcset
        );
    }
}
