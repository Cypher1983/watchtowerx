<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One release line of a product BeaconX reports (PHP 8.4, Laravel 12, BeaconX 9):
 * its newest version and when its support ends. Reference data refreshed in
 * place by releases:sync; rows are never deleted.
 */
class ProductRelease extends Model
{
    use HasFactory;

    public const PRODUCT_PHP = 'php';

    public const PRODUCT_LARAVEL = 'laravel';

    public const PRODUCT_BEACONX = 'beaconx';

    protected $fillable = [
        'product',
        'cycle',
        'latest',
        'support_ends_on',
        'eol_on',
        'eol_reached',
        'fetched_at',
    ];

    protected $casts = [
        'support_ends_on' => 'date',
        'eol_on' => 'date',
        'eol_reached' => 'boolean',
        'fetched_at' => 'datetime',
    ];
}
