<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Layanan extends Model
{
    protected $table = 'layanan';

    protected $fillable = [
        'nama_layanan',
        'harga',
        'satuan',
        'deskripsi'
    ];

    public function pesanan()
    {
        return $this->hasMany(Pesanan::class, 'layanan_id');
    }
}
