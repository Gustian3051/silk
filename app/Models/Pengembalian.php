<?php

namespace App\Models;

use App\Models\Concerns\MilikPengguna;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pengembalian extends Model
{
    use HasFactory, MilikPengguna;

    protected $table = 'pengembalians';

    protected $fillable = [
        'user_id',
        'user_type',
        'peminjaman_id',
        'persetujuan',
        'tindakan_spo_pengguna',
    ];


    public function user()
    {
        return $this->morphTo();
    }

    public function peminjaman()
    {
        return $this->belongsTo(Peminjaman::class);
    }

    /** Sidik isi pengembalian, untuk mendeteksi perubahan setelah halaman staff dibuka. */
    public function versi(): string
    {
        $isi = $this->pengembalianDetail()->orderBy('id')->get()
            ->map(fn ($d) => [$d->id, (int) $d->jumlah_kembali, $d->kondisi]);

        return md5(json_encode([$isi, $this->tindakan_spo_pengguna]));
    }

    public function pengembalianDetail()
    {
        return $this->hasMany(PengembalianDetail::class);
    }
}
