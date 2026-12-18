<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

class ManualController extends Controller
{
    public const FILE = 'manuales/Manual de Usuario ColvaOne.pdf';

    public static function publicUrl(): string
    {
        return asset(implode('/', array_map('rawurlencode', explode('/', self::FILE))));
    }

    public function show(): RedirectResponse
    {
        abort_unless(is_file(public_path(self::FILE)), 404);

        return redirect()->away(self::publicUrl());
    }
}
