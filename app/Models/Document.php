<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $fillable = [
        'original_name',
        'original_path',
        'processed_path',
        'pdf_path',
        'status',
        'format',
    ];
}
