<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MessageAttachment;
use Illuminate\Support\Facades\Storage;

/**
 * Hands out a chat attachment through its signed link (the link is made only for the two people of the conversation and expires, see MessageAttachment::url()).
 * Pictures open in place; every other file downloads. `nosniff` stops a browser from guessing a different type than the one stored.
 */
class ChatAttachmentController extends Controller
{
    public function show(MessageAttachment $attachment)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $attachment->kind === MessageAttachment::IMAGE ? 'inline' : 'attachment');
    }
}
