
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',

                // Halaman login staff
                'resources/css/auth.css',

                // Halaman Customer Nayla Service
                'resources/css/customer-home.css',
                'resources/css/customer-layanan.css',
                'resources/css/customer-lokasi.css',
                'resources/css/customer-konsultasi.css',
                'resources/css/customer-konsultasi-sukses.css',
                'resources/css/customer-status.css',

                // Halaman admin Nayla Service
                'resources/css/admin-dashboard.css',
                'resources/css/admin-pesanan-form.css',
                'resources/css/admin-pelanggan.css',
                'resources/css/admin-laporan.css',
                'resources/css/admin-konsultasi.css',

                // Area Owner (Slice 10)
                'resources/css/owner.css',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});