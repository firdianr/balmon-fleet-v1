<?php

return [
    /*
    | Atur nilai 'true' untuk mengaktifkan hak akses driver mengelola kendaraan,
    | atau 'false' untuk mematikan hak akses tersebut.
    */
    'driver_can_manage_vehicles' => false,

    // Daftar role yang berhak mengakses menu & export Statistik
    // Pilihan valid: 'admin_app', 'admin_lap', 'approver', 'driver', 'pegawai'
    'statistics_allowed_roles' => [
        'admin_app',
        'admin_lap',
        'approver',
    ],
];