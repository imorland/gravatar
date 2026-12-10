<?php

/*
 * This file is part of ianm/gravatar.
 *
 * Copyright (c) 2021 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Builder;

// Must not resolve flarum.settings: the installer runs migrations before it is bound.
return [
    'up' => function (Builder $schema) {
        //
    },
    'down' => function (Builder $schema) {
        //
    },
];
