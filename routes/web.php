<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use JustinHoltWeb\Awesemo\Http\Controllers\SpriteController;

// A fixed path, because a `<use href>` has to be stable across deploys — the query string is what
// changes when the sprite does. The controller 404s when the `spriteRoute` setting is off.
Route::get('awesemo/sprite.svg', SpriteController::class)->name('awesemo.sprite');
