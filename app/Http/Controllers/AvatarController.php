<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AvatarController extends Controller
{
    public function show(string $path): Response
    {
        $fullPath = 'avatars/'.$path;

        if (! Storage::disk('public')->exists($fullPath)) {
            abort(404);
        }

        $file = Storage::disk('public')->get($fullPath);
        $mimeType = Storage::disk('public')->mimeType($fullPath);

        return response($file, 200)
            ->header('Content-Type', $mimeType)
            ->header('Cache-Control', 'public, max-age=604800');
    }
}
