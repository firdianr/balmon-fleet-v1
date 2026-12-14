<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Formulir Permohonan Peminjaman Kendaraan Dinas</title>
    <style>
        @page { margin: 1.1cm 1.8cm 1.1cm 1.8cm; }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            line-height: 1.28;
            color: #000;
            margin: 0;
            padding: 0;
        }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 3px; }
        .header-table td { vertical-align: middle; }
        .logo-container { width: 16%; text-align: left; }
        .logo-img { height: 72px; width: auto; }
        .header-text { width: 84%; text-align: left; padding-left: 6px; }
        .header-text h1 { font-size: 14.5pt; margin: 0; font-weight: bold; color: #000; text-transform: uppercase; line-height: 1.15; }
        .header-text h2 { font-size: 12pt; margin: 1px 0 0 0; font-weight: bold; color: #000; text-transform: uppercase; line-height: 1.15; }
        .header-text h3 { font-size: 10.5pt; margin: 1px 0 0 0; font-weight: bold; color: #000; text-transform: uppercase; line-height: 1.15; }
        .header-text p { font-size: 6.5pt; margin: 2px 0 0 0; color: #000; font-weight: normal; line-height: 1.2; }
        .header-line { border: none; border-top: 2px solid #000; margin-top: 2px; margin-bottom: 10px; }

        .title {
            text-align: center;
            font-weight: bold;
            font-size: 10.5pt;
            text-transform: uppercase;
            line-height: 1.25;
            margin-top: 4px;
            margin-bottom: 12px;
        }
        .intro-text { margin: 5px 0; }
        .content-table { width: 96%; border-collapse: collapse; margin: 0 0 8px 18px; }
        .content-table td { padding: 2px 0; vertical-align: top; line-height: 1.25; }
        .content-table td.label { width: 30%; }
        .content-table td.colon { width: 3%; text-align: center; }
        .content-table td.value { width: 67%; font-weight: bold; }

        .paragraph {
            text-align: justify;
            text-indent: 28px;
            margin: 6px 0 7px 0;
            line-height: 1.28;
        }
        .ttd-table { width: 100%; margin-top: 12px; border-collapse: collapse; }
        .ttd-table td { width: 50%; text-align: center; vertical-align: top; line-height: 1.25; }
    </style>
</head>
<body>

    <table class="header-table">
        <tr>
            <td class="logo-container">
                @if(file_exists(public_path('images/logo-komdigi.png')))
                    <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('images/logo-komdigi.png'))) }}" class="logo-img">
                @else
                    <strong style="font-size: 13pt; font-weight: bold;">KOMDIGI</strong>
                @endif
            </td>
            <td class="header-text">
                <h1>KEMENTERIAN KOMUNIKASI DAN DIGITAL RI</h1>
                <h2>DIREKTORAT JENDERAL INFRASTRUKTUR DIGITAL</h2>
                <h3>BALAI MONITOR SPEKTRUM FREKUENSI RADIO DAN INFRASTRUKTUR DIGITAL KELAS I SEMARANG</h3>
                <p>Komplek Semarang Indah Blok C-III/1-3, Semarang, 50144, Telp. (024) 7608017, WA: 0877 7000 0157 / 0899 3333 5757, tu.upt_semarang@komdigi.go.id</p>
            </td>
        </tr>
    </table>
    <hr class="header-line">

    <div class="title">
        FORMULIR PERMOHONAN PEMINJAMAN KENDARAAN DINAS OPERASIONAL/FUNGSIONAL<br>
        BALAI MONITOR SPEKTRUM FREKUENSI RADIO DAN INFRASTRUKTUR DIGITAL<br>
        KELAS I SEMARANG
    </div>

    <p class="intro-text">Saya yang bertanda tangan di bawah ini:</p>

    <table class="content-table">
        <tr>
            <td class="label">Nama</td>
            <td class="colon">:</td>
            <td class="value">{{ $booking->user->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">NIP</td>
            <td class="colon">:</td>
            <td class="value">{{ $booking->user->nip ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Pangkat/Golongan</td>
            <td class="colon">:</td>
            <td class="value">{{ $booking->user->pangkat ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Jabatan</td>
            <td class="colon">:</td>
            <td class="value">{{ $booking->user->jabatan ?? '-' }}</td>
        </tr>
    </table>

    <p class="intro-text">Menyatakan akan meminjam kendaraan dinas operasional/fungsional berupa:</p>

    <table class="content-table">
        <tr>
            <td class="label">Merek/Tipe Kendaraan</td>
            <td class="colon">:</td>
            <td class="value">
                {{ $booking->vehicle ? ($booking->vehicle->brand . ' ' . $booking->vehicle->model) : 'Armada Operasional' }}
            </td>
        </tr>
        <tr>
            <td class="label">Nomor Polisi Kendaraan</td>
            <td class="colon">:</td>
            <td class="value">{{ $booking->vehicle->plate_number ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Durasi Peminjaman</td>
            <td class="colon">:</td>
            <td class="value">
                {{ $booking->start_date->isoFormat('D MMMM YYYY') }} s.d. {{ $booking->end_date->isoFormat('D MMMM YYYY') }} 
                ({{ ceil($booking->start_date->diffInDays($booking->end_date)) ?: 1 }} Hari)
            </td>
        </tr>
        <tr>
            <td class="label">Tanggal Pengembalian</td>
            <td class="colon">:</td>
            <td class="value">
                {{ $booking->end_date->isoFormat('dddd, D MMMM YYYY') }}
            </td>
        </tr>
        <tr>
            <td class="label">Untuk Keperluan</td>
            <td class="colon">:</td>
            <td class="value">{{ $booking->purpose }} (Tujuan: {{ $booking->destination }})</td>
        </tr>
    </table>

    <p class="paragraph">
        Atas peminjaman kendaraan dinas operasional/fungsional tersebut saya berjanji untuk memakai dengan baik selama saya pinjam, serta sanggup untuk mengembalikan dalam keadaan baik selama masa peminjaman.
    </p>

    <p class="paragraph">
        Apabila selama masa peminjaman terjadi kerusakan dan/atau kehilangan serta hal lain yang ditimbulkan, maka saya bertanggung jawab sepenuhnya sesuai ketentuan.
    </p>

    @php
        $pemohonSignature = $booking->getSignature('formulir_peminjaman', 'pemohon');
    @endphp

    <table class="ttd-table">
        <tr>
            <td></td>
            <td>Semarang, {{ $booking->created_at->isoFormat('D MMMM YYYY') }}<br>Peminjam,</td>
        </tr>
        <tr>
            <td></td>
            <td style="height: 56px; vertical-align: middle;">
                @if($pemohonSignature && $pemohonSignature->base64_image)
                    <img src="{{ $pemohonSignature->base64_image }}" 
                        style="max-height: 52px; max-width: 165px; object-fit: contain; display: block; margin: 0 auto;">
                @else
                    <div style="height: 52px;"></div>
                @endif
            </td>
        </tr>
        <tr>
            <td></td>
            <td>
                <strong><u>{{ $booking->user->name ?? '-' }}</u></strong><br>
                NIP. {{ $booking->user->nip ?? '-' }}
            </td>
        </tr>
    </table>

    @include('pdf.partials.audit-trail', ['compact' => true])
</body>
</html>