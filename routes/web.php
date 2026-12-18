<?php

use Illuminate\Support\Facades\Route;
use WebtopUs\Admin\Http\Controllers\AppController;
use WebtopUs\Admin\Http\Controllers\PluginAssetController;

Route::get('plugins/{type}/{name}', PluginAssetController::class)
    ->whereIn('type', ['scripts', 'styles'])
    ->name('plugins.asset');

Route::get('{any?}', AppController::class)
    ->where('any', '^(?!api(/|$)).*$')
    ->name('app');
