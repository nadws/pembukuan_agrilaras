<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    // COA dari aplikasi pusat (JOMA): alamat API dan token untuk menarik COA.
    'coa' => [
        'api_url' => env('COA_API_URL'),
        'api_token' => env('COA_API_TOKEN'),
    ],

    // Stok keluar untuk aplikasi pusat (JOMA) yang membaca lewat API. Satu token untuk JOMA.
    'stok_api' => [
        'token' => env('STOK_API_TOKEN'),
    ],

    'penjualan_api' => [
        'token' => env('PENJUALAN_API_TOKEN'),
    ],

    'jurnal_api' => [
        'token' => env('JURNAL_API_TOKEN'),
    ],

    // Tujuan kirim penjualan telur ke JOMA. Token dibuat di JOMA: Pengaturan API, dengan izin kirim faktur.
    // Pemetaan kode pelanggan dan barang ada di JOMA (Pengaturan API), bukan di sini.
    'joma_api' => [
        'url' => env('JOMA_API_URL', 'http://po-agrilaras.test'),
        'token' => env('JOMA_PENJUALAN_TOKEN'),
        // Kode barang JOMA per produk dan tipe jual, sama dengan kode di master barang JOMA.
        'barang' => [
            '1-kg' => ['kode' => 'T002', 'satuan' => 'Kg'],
            '1-pcs' => ['kode' => null, 'satuan' => null],
        ],
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

];
