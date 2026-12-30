<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

Route::get('/{any?}', function () {
    $spaPath = public_path('spa.html');
    if (File::exists($spaPath)) {
        return response()->file($spaPath, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    return view('welcome');
})->where('any', '^(?!api/).*$');
