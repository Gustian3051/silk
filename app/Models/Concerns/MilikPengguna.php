<?php

namespace App\Models\Concerns;

/**
 * Pemilik data ditentukan oleh user_id DAN user_type, karena mahasiswa dan
 * dosen berada di tabel berbeda dan bisa memiliki id yang sama.
 */
trait MilikPengguna
{
    public function scopeMilik($query, $user)
    {
        return $query->where($this->qualifyColumn('user_id'), $user->getKey())
            ->where($this->qualifyColumn('user_type'), $user->getMorphClass());
    }

    public function dimilikiOleh($user): bool
    {
        return (int) $this->user_id === (int) $user->getKey()
            && $this->user_type === $user->getMorphClass();
    }
}
