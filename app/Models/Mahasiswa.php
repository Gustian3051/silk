<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Mahasiswa extends Model
{
    use HasFactory, HasApiTokens, Notifiable;

    protected $fillable = [
        'nama',
        'nim',
        'kelas_id',
        'email',
        'password',
        'foto',
        'telepon',
        'jenis_kelamin'
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'password' => 'hashed',
    ];

    /** Password bawaan yang wajib diganti setelah login. */
    public function isPasswordAwal(string $password): bool
    {
        // seluruh pola '@Poli...' dianggap awal, supaya tetap terdeteksi bila NIM diubah
        return str_starts_with($password, '@Poli');
    }

    public function cabutToken(): void
    {
        $this->tokens()->delete();
    }

    protected static function booted()
    {
        static::creating(function ($mahasiswa) {
            $mahasiswa->password = Hash::make('@Poli' . $mahasiswa->nim);
        });
    }


    public function kelas()
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function keranjang()
    {
        return $this->morphMany(Keranjang::class, 'user');
    }

    public function peminjaman()
    {
        return $this->morphMany(Peminjaman::class, 'user');
    }

    public function pengembalian()
    {
        return $this->morphMany(Pengembalian::class, 'user');
    }
}
