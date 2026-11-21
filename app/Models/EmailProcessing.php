<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailProcessing extends Model
{
    protected $fillable = ['process_date', 'hour', 'emails_processed'];
}
