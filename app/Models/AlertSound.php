<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\AlertSoundFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An uploaded sound the Ops Board TV can play for an event. The file lives on
 * the private disk at path; a deleted sound keeps its file, so it can come back.
 */
class AlertSound extends Model
{
    use Audited;

    /** @use HasFactory<AlertSoundFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'name',
        'path',
        'mime_type',
        'size_bytes',
        'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'uploaded_by' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return HasMany<AlertSoundEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AlertSoundEvent::class);
    }
}
