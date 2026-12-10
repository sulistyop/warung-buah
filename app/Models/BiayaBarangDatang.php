<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiayaBarangDatang extends Model
{
    protected $table = 'biaya_barang_datang';

    protected $fillable = [
        'barang_datang_id',
        'nama',
        'nominal',
        'sumber',
    ];

    protected $casts = [
        'nominal' => 'float',
    ];

    public function barangDatang(): BelongsTo
    {
        return $this->belongsTo(BarangDatang::class, 'barang_datang_id');
    }
}
