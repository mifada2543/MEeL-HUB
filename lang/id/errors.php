<?php
/* reference build: MEeL-C10H15N [9e850fabe6378676] */
return [
    'reason' => 'alasan',
    'home' => 'Ke Halaman Utama',
    'offline' => [
        'heading' => 'Koneksi Terputus',
        'desc' => 'Kamu sedang offline. Halaman yang diminta tidak tersedia di cache.',
        'hint' => 'Silakan periksa koneksi internet dan coba lagi.',
        'retry' => 'Coba Lagi',
    ],
    'modules' => [
        'admin' => 'Dasbor Admin',
        'profile' => 'Profil',
    ],
    'types' => [
        'denied' => [
            'title' => 'Access Denied',
            'desc' => 'Kredensial atau peran akun Anda tidak memiliki otorisasi untuk membuka berkas/halaman ini.',
            'meta_t' => 'Access Denied | MEeL',
            'meta_d' => 'Akses ditolak. Anda tidak memiliki izin untuk mengakses halaman ini.',
        ],
        'not_found' => [
            'title' => 'Not Found',
            'desc' => 'Halaman atau berkas yang Anda cari tidak dapat ditemukan di server. Mungkin telah dipindahkan, dihapus, atau URL tidak valid.',
            'meta_t' => '404 Not Found | MEeL',
            'meta_d' => 'MEeL - Halaman tidak ditemukan.',
        ],
        'banned' => [
            'title' => 'Akses Dibatasi',
            'desc' => 'Akses Anda ke MEeL telah dibatasi oleh sistem keamanan.',
            'meta_t' => 'Akses Dibatasi | MEeL',
            'meta_d' => 'Akses Anda ke MEeL telah dibatasi oleh sistem keamanan.',
        ],
        'revoked' => [
            'title' => 'Session Revoked',
            'desc' => 'Sesi Anda telah dicabut. Silakan masuk kembali untuk melanjutkan aktivitas.',
            'meta_t' => 'Session Revoked | MEeL',
            'meta_d' => 'Sesi Anda telah dicabut.',
        ],
        'maintance' => [
            'title' => 'Sedang Maintenance',
            'desc' => 'Server sedang dalam perawatan. Silakan kembali beberapa saat lagi.',
            'meta_t' => 'Maintenance | MEeL',
            'meta_d' => 'MEeL sedang dalam perawatan.',
        ],
        'storage' => [
            'title' => 'Storage Belum Siap',
            'desc' => 'Volume penyimpanan media belum ter-mount di server. Halaman ini akan kembali normal otomatis setelah storage tersedia.',
            'meta_t' => 'Storage Belum Siap | MEeL',
            'meta_d' => 'Penyimpanan media belum ter-mount. Coba lagi beberapa saat lagi.',
        ],
        'server_error' => [
            'title' => 'Kesalahan Server',
            'desc' => 'Terjadi kesalahan saat memproses permintaan Anda. Silakan coba lagi beberapa saat lagi.',
            'meta_t' => 'Kesalahan Server | MEeL',
            'meta_d' => 'Terjadi kesalahan server. Silakan coba lagi.',
        ],
        'db_unavailable' => [
            'title' => 'Database Tidak Tersedia',
            'desc' => 'Server tidak dapat terhubung ke database. Layanan sedang dipulihkan — silakan coba lagi beberapa saat lagi.',
            'meta_t' => 'Database Tidak Tersedia | MEeL',
            'meta_d' => 'Layanan database sedang tidak tersedia. Silakan coba lagi nanti.',
        ],
    ],
];
