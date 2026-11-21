<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailFieldExtraction extends Model
{
    use HasFactory;

    protected $fillable = [
        'email_routing_rule_id',
        'field_name',
        'source',
        'extraction_type',
        'pattern',
        'attribute',
        'max_length',
        'fallback',
        'priority',
    ];

    protected $casts = [
        'max_length' => 'integer',
        'priority' => 'integer',
    ];

    /** @return BelongsTo<EmailRoutingRule, $this> */
    public function routingRule(): BelongsTo
    {
        return $this->belongsTo(EmailRoutingRule::class, 'email_routing_rule_id');
    }
}
