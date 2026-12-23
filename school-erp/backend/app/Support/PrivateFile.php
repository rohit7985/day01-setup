<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Sends a stored file to someone who was already allowed to see it. Never cached by shared caches. */
final class PrivateFile
{
    public static function inline(?string $path, string $mime): Response
    {
        abort_if($path === null || ! Storage::exists($path), 404);

        return response((string) Storage::get($path), 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Always a download: an uploaded file is never opened as a page of this site. */
    public static function download(string $path, string $mime, string $title): Response
    {
        $name = (Str::slug($title) ?: 'document').'.'.pathinfo($path, PATHINFO_EXTENSION);
        $response = self::inline($path, $mime);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name));

        return $response;
    }
}
