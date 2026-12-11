<?php

/*
 * This file is part of ianm/gravatar.
 *
 * Copyright (c) 2021 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\Gravatar;

use Flarum\Api\Resource;
use Flarum\Extend;
use Flarum\Settings\Event\Saving;
use Flarum\Settings\SettingsRepositoryInterface;
use IanM\Gravatar\Provider\GravatarProvider;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/resources/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/resources/less/admin.less'),

    (new Extend\Routes('api'))
        ->get(
            '/users/{id}/gravatar.jpg',
            'ianm.gravatar.image',
            Api\Controllers\GetGravatarImageController::class
        ),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\ServiceProvider())
        ->register(GravatarProvider::class),

    (new Extend\ApiResource(Resource\UserResource::class))
        // Not Gravatar::allowsUploads(): Gravatar needs the UrlGenerator, which needs the routes being built here.
        ->removeEndpoints(['avatar.upload'], fn () => !resolve(SettingsRepositoryInterface::class)->get('ianm-gravatar.allow-uploads'))
        ->fields(Api\UserResourceFields::class)
        ->field('avatarUrl', Api\UserResourceFields::avatarUrl(...))
        ->field('avatarSrcset', Api\UserResourceFields::avatarSrcset(...)),

    (new Extend\Settings())
        ->default('ianm-gravatar.default', 'mp')
        ->default('ianm-gravatar.rating', 'g')
        ->default('ianm-gravatar.proxy', false)
        ->default('ianm-gravatar.force-default', false)
        ->default('ianm-gravatar.replace-flarum-custom', false)
        ->default('ianm-gravatar.allow-uploads', false)
        ->default('ianm-gravatar.base-url', '')
        ->serializeToForum('ianmGravatarAllowUploads', 'ianm-gravatar.allow-uploads', 'boolval'),

    (new Extend\Event())
        ->listen(Saving::class, Listener\ValidateBaseUrl::class),
];
