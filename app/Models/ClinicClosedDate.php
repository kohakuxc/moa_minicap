<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicClosedDate extends Model
{
    protected $fillable = [
        'title',
        'is_recurring',
        'month_day',
        'closed_date',
    ];

    protected function casts(): array
    {
        return [
            'is_recurring' => 'boolean',
            'closed_date' => 'date',
        ];
    }
}
