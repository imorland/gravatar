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
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\Test;

class AllowUploadsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-gravatar');

        $this->prepareDatabase([
            User::class => [
                ['avatar_url' => null] + $this->normalUser(),
                [
                    'id'                 => 3,
                    'username'           => 'uploader',
                    'password'           => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim',
                    'email'              => 'uploader@machine.local',
                    'is_email_confirmed' => 1,
                    'avatar_url'         => 'ABCDEFGHabcdefgh.webp',
                ],
            ],
        ]);
    }

    private function upload(): \Psr\Http\Message\ResponseInterface
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar');
        $image = imagecreatetruecolor(120, 120);
        imagepng($image, $path);

        try {
            return $this->send(
                $this->request('POST', '/api/users/2/avatar', ['authenticatedAs' => 2])
                    ->withUploadedFiles([
                        'avatar' => new UploadedFile($path, filesize($path), UPLOAD_ERR_OK, 'avatar.png', 'image/png'),
                    ])
            );
        } finally {
            @unlink($path);
        }
    }

    private function attributes(int $userId): array
    {
        $response = $this->send($this->request('GET', "/api/users/$userId", ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function upload_endpoint_is_removed_by_default(): void
    {
        $this->assertEquals(405, $this->upload()->getStatusCode());
        $this->assertNull(User::find(2)->getRawOriginal('avatar_url'));
    }

    #[Test]
    public function users_can_upload_and_remove_an_avatar_when_allowed(): void
    {
        $this->setting('ianm-gravatar.allow-uploads', true);

        $response = $this->upload();

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $attributes = json_decode((string) $response->getBody(), true)['data']['attributes'];

        $this->assertFalse($attributes['gravatar']);
        $this->assertStringNotContainsString('gravatar.com', $attributes['avatarUrl']);
        $this->assertNotEmpty(User::find(2)->getRawOriginal('avatar_url'));

        // Removing it also deletes the stored file, which the database rollback wouldn't.
        $response = $this->send($this->request('DELETE', '/api/users/2/avatar', ['authenticatedAs' => 2]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $attributes = json_decode((string) $response->getBody(), true)['data']['attributes'];

        $this->assertTrue($attributes['gravatar']);
        $this->assertStringContainsString('gravatar.com', $attributes['avatarUrl']);
        $this->assertNull(User::find(2)->getRawOriginal('avatar_url'));
    }

    #[Test]
    public function users_without_an_upload_keep_their_gravatar_when_allowed(): void
    {
        $this->setting('ianm-gravatar.allow-uploads', true);

        $attributes = $this->attributes(2);

        $this->assertTrue($attributes['gravatar']);
        $this->assertStringContainsString('gravatar.com', $attributes['avatarUrl']);
    }

    #[Test]
    public function replacing_custom_avatars_does_not_hide_uploads_when_allowed(): void
    {
        $this->setting('ianm-gravatar.allow-uploads', true);
        $this->setting('ianm-gravatar.replace-flarum-custom', true);

        $attributes = $this->attributes(3);

        $this->assertFalse($attributes['gravatar']);
        $this->assertStringNotContainsString('gravatar.com', $attributes['avatarUrl']);
    }

    #[Test]
    public function replacing_custom_avatars_still_applies_when_uploads_are_not_allowed(): void
    {
        $this->setting('ianm-gravatar.replace-flarum-custom', true);

        $attributes = $this->attributes(3);

        $this->assertTrue($attributes['gravatar']);
        $this->assertStringContainsString('gravatar.com', $attributes['avatarUrl']);
    }

    #[Test]
    public function forum_payload_says_uploads_are_not_allowed_by_default(): void
    {
        $response = $this->send($this->request('GET', '/api'));

        $this->assertFalse(json_decode((string) $response->getBody(), true)['data']['attributes']['ianmGravatarAllowUploads']);
    }

    #[Test]
    public function forum_payload_says_uploads_are_allowed(): void
    {
        $this->setting('ianm-gravatar.allow-uploads', true);

        $response = $this->send($this->request('GET', '/api'));

        $this->assertTrue(json_decode((string) $response->getBody(), true)['data']['attributes']['ianmGravatarAllowUploads']);
    }
}
