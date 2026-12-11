
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    // CSP: alamat IPv4 agar server dev bisa diizinkan di CSP (alamat IPv6 [::1] tidak bisa ditulis di CSP).
    server: {
        host: '127.0.0.1',
    },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // CSP: pengganti onclick/onsubmit (data-confirm, data-print)
                'resources/js/csp-actions.js',

                // Halaman login staff
                'resources/css/auth.css',

                // Halaman Customer Nayla Service
                'resources/css/customer-home.css',
                'resources/css/customer-layanan.css',
                'resources/css/customer-lokasi.css',
                'resources/css/customer-konsultasi.css',
                'resources/css/customer-konsultasi-sukses.css',
                'resources/css/customer-status.css',
                'resources/css/customer-status-hasil.css',

                // Halaman admin Nayla Service
                'resources/css/admin-dashboard.css',
                'resources/css/admin-pesanan-form.css',
                'resources/css/admin-pelanggan.css',
                'resources/css/admin-konsultasi.css',

                // Area Owner (Slice 10)
                'resources/css/owner.css',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});