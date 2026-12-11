<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PackageAdvisoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A security advisory Packagist lists for a Composer package, with the version
 * ranges it affects (Composer constraints such as ">=2.0,<2.4.1|>=3.0,<3.1").
 * Reference data refreshed in place by advisories:sync; rows are never deleted.
 */
class PackageAdvisory extends Model
{
    /** @use HasFactory<PackageAdvisoryFactory> */
    use HasFactory;

    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    protected $fillable = [
        'advisory_id',
        'package_name',
        'title',
        'link',
        'cve',
        'affected_versions',
        'severity',
        'reported_at',
        'fetched_at',
    ];

    protected $casts = [
        'reported_at' => 'datetime',
        'fetched_at' => 'datetime',
    ];
}
