<?php

namespace App\Enums;

enum UserRole: string
{
    case AppAdmin   = 'admin_app';
    case FieldAdmin = 'admin_lap';
    case Employee   = 'pegawai';
    case Driver     = 'driver';
    case Approver   = 'approver';

    public function label(): string
    {
        return match ($this) {
            self::AppAdmin   => 'Admin Aplikasi',
            self::FieldAdmin => 'Admin Lapangan',
            self::Employee   => 'Pegawai',
            self::Driver     => 'Pengemudi',
            self::Approver   => 'Pejabat Penyetuju',
        };
    }
}