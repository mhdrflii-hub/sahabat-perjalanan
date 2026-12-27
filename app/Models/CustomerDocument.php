<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerDocument extends Model
{
    protected $fillable = ['customer_id', 'document_type', 'original_name', 'path', 'mime_type', 'size'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
