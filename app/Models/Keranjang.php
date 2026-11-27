<?php

namespace App\Models;

use App\Models\Concerns\MilikPengguna;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Keranjang extends Model
{
    use HasFactory, MilikPengguna;

    protected $table = 'keranjangs';

    protected $fillable = ['user_id', 'user_type', 'barang_id', 'jumlah_pinjam', 'tindakan_spo'];

    public function barang()
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'dosen_id');
    }

    public function stock()
    {
        return $this->hasMany(Stock::class);
    }
}
