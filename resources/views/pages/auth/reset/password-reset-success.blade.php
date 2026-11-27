@component('mail::message')
    # Password Berhasil Direset

    Halo {{ $mahasiswa->nama }},

    Password akun Anda ({{ $mahasiswa->nim }}) berhasil diubah. Jika bukan Anda yang melakukannya, segera hubungi admin laboratorium.


    Terima kasih,
    {{ config('app.name') }}
@endcomponent
