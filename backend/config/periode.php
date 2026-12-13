<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Offset Periode Pengisian
    |--------------------------------------------------------------------------
    |
    | Berapa bulan mundur periode yang boleh diisi/diubah Puskesmas.
    | 1 = bulan lalu (default, sesuai alur klien: data diisi setelah bulan
    | berjalan selesai). 0 = bulan berjalan. Bisa diubah lewat env
    | PERIODE_OFFSET_BULAN tanpa mengubah kode.
    |
    */

    'offset_bulan' => (int) env('PERIODE_OFFSET_BULAN', 1),

];
