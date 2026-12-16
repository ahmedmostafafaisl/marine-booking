<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/** A picture or a file sent in a chat message. The file lives on the private disk; `url()` is a short-lived signed link to it. */
class MessageAttachment extends Model
{
    public const IMAGE = 'image';

    public const FILE = 'file';

    protected $fillable = ['message_id', 'kind', 'path', 'name', 'mime', 'size', 'width', 'height'];

    protected $casts = ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];

    public function message()
    {
        return $this->belongsTo(Message::class);
    }

    public function url(): string
    {
        return URL::temporarySignedRoute('api.public.chat.attachments.show', now()->addMinutes((int) config('chat.attachments.url_minutes', 120)), ['attachment' => $this->id]);
    }
}
