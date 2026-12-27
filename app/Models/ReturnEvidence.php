<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A photo a customer sent with a return. On the private disk; served only through authorised routes. */
class ReturnEvidence extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'return_evidence';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    public function returnRequest()
    {
        return $this->belongsTo(ReturnRequest::class, 'return_id');
    }
}
