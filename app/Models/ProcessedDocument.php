<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProcessedDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'target',
        'source_name',
        'file_name',
        'format',
        'data',
    ];

    protected $casts = [
        'data' => 'array',
    ];
}


