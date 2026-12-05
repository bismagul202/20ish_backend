<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'email', 'topic', 'message', 'submission_token', 'submission_fingerprint'])]
class ContactSubmission extends Model
{
    public const TOPICS = [
        'general' => 'General',
        'order' => 'Order',
        'product' => 'Product',
        'feedback' => 'Feedback',
        'support' => 'Customer support',
        'delivery' => 'Delivery',
        'returns' => 'Returns and refunds',
        'complaint' => 'Complaint',
        'partnership' => 'Partnership',
        'wholesale' => 'Wholesale and bulk',
        'stockist' => 'Retail stockist',
    ];

    public function mailbox(): string
    {
        return match ($this->topic) {
            'partnership', 'wholesale', 'stockist' => 'partnerships',
            default => 'support',
        };
    }
}
