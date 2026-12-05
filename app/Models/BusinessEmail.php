<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_key', 'mailer', 'template', 'reference', 'recipient', 'sender', 'subject', 'content', 'status', 'attempts', 'available_at', 'accepted_at', 'failure'])]
#[Hidden(['content'])]
class BusinessEmail extends Model
{
    public const STATUSES = ['pending', 'queued', 'sending', 'accepted', 'failed', 'needs_review', 'cancelled'];

    protected function casts(): array
    {
        return [
            'content' => 'encrypted:array',
            'available_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }
}
