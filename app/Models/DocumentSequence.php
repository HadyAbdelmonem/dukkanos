<?php

namespace App\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (business, branch, document type) holding the next number
 * to issue (F1.5). `business_id` / `branch_id` carry no foreign key yet —
 * the `businesses` / `branches` tables arrive in F2.3, which adds the
 * constraints. The prefix is fixed at sequence creation; `next_number`
 * is the next number to issue (it only moves inside a transaction — see
 * `DocumentNumberService`).
 */
class DocumentSequence extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'document_type',
        'prefix',
        'next_number',
        'padding',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'branch_id' => 'integer',
        'next_number' => 'integer',
        'padding' => 'integer',
    ];
}
