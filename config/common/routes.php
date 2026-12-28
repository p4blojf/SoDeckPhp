<?php

declare(strict_types=1);

use App\Web\Controller;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

return [
    Group::create()
        ->routes(
            Route::get('/')->action([Controller::class, 'home'])->name('home'),
            Route::get('/now-playing')->action([Controller::class, 'nowPlaying']),
            Route::post('/command')->action([Controller::class, 'command']),
            Route::get('/oauth-relay')->action([Controller::class, 'oauthRelay']),
            Route::get('/oauth/callback')->action([Controller::class, 'callback']),
        ),
];
