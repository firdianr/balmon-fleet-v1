<?php

return [
    /*
    | Atur nilai 'true' untuk mengaktifkan hak akses driver mengelola kendaraan,
    | atau 'false' untuk mematikan hak akses tersebut.
    */
    'driver_can_manage_vehicles' => false,

    // Default role yang berhak mengakses Statistik (dapat ditimpa lewat UI Admin App)
    'statistics_allowed_roles' => [
        'admin_app',
        // 'admin_lap',
        // 'approver',
    ],

    // Default daftar ID user khusus yang diberi akses Statistik
    'statistics_allowed_user_ids' => [],

    // Daftar Tim / Departemen resmi
    'departments' => [
        'Tata Usaha dan Rumah Tangga',
        'Tim Kualitas Layanan Infrastruktur Digital',
        'Tim Monitoring dan Penertiban Spektrum Frekuensi Radio dan Alat Telekomunikasi dan/atau Perangkat Telekomunikasi',
        'Tim Sarana dan Prasarana Monitoring dan Layanan',
    ],
];