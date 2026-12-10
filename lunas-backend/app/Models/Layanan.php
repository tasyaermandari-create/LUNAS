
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

    // Relasi lama dengan pesanan
    public function pesanan()
    {
        return $this->hasMany(Pesanan::class, 'layanan_id');
    }

    // Relasi baru dengan detail pesanan
    public function detailPesanan()
    {
        return $this->hasMany(DetailPesanan::class, 'layanan_id');
    }
}
