<?php

namespace Database\Seeders\Bulk;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pictures on chat messages: about one message in thirty (the same ones every time) carries one picture. They all point at ONE tiny demo image kept on the private disk
 * (`chat/0/bulk-demo.png`, written once if it is not there), so every seeded attachment opens instead of leading nowhere. A message that already has an attachment is left alone.
 * Volume at scale 1: about two thousand.
 * Prerequisites: BulkMessageSeeder.
 */
class BulkMessageAttachmentSeeder extends BulkSeeder
{
    private const PATH = 'chat/0/bulk-demo.png';

    /** A 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function seed(): void
    {
        $this->needs('messages', 'BulkMessageSeeder');

        $disk = Storage::disk('local');

        if (! $disk->exists(self::PATH)) {
            $disk->put(self::PATH, base64_decode(self::PNG));
        }

        $size = strlen(base64_decode(self::PNG));
        $have = array_flip(DB::table('message_attachments')->pluck('message_id')->all());

        DB::table('messages')->whereNotNull('body')->orderBy('id')->get(['id', 'created_at'])->chunk(5000)->each(function ($messages) use ($have, $size) {
            $this->insert('message_attachments', (function () use ($messages, $have, $size) {
                foreach ($messages as $m) {
                    if (isset($have[$m->id]) || ! $this->stable("message-attachment-{$m->id}", 3.3)) {
                        continue;
                    }

                    yield ['message_id' => $m->id, 'kind' => 'image', 'path' => self::PATH, 'name' => "photo-{$m->id}.png", 'mime' => 'image/png', 'size' => $size, 'width' => 1, 'height' => 1,
                        'created_at' => $m->created_at, 'updated_at' => $m->created_at];
                }
            })());
        });
    }
}
