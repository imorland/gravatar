<?php

/*
 * This file is part of ianm/gravatar.
 *
 * Copyright (c) 2021 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\Gravatar\Listener;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\Event\Saving;
use IanM\Gravatar\Gravatar;

class ValidateBaseUrl
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function handle(Saving $event): void
    {
        $key = 'ianm-gravatar.base-url';

        if (!array_key_exists($key, $event->settings)) {
            return;
        }

        $baseUrl = $event->settings[$key];

        if (!is_string($baseUrl) || (trim($baseUrl) !== '' && Gravatar::normaliseBaseUrl($baseUrl) === null)) {
            throw new ValidationException([
                $key => $this->translator->trans('ianm-gravatar.admin.settings.base-url.invalid'),
            ]);
        }
    }
}
