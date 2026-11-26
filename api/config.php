<?php
// ===== Pengaturan Buku.in =====
const DB_HOST = '127.0.0.1';
const DB_NAME = 'bukuin';
const DB_USER = 'root';   // XAMPP default
const DB_PASS = '';       // XAMPP default (kosong)

// true  = siapa pun boleh daftar sebagai pengelola (sama seperti form daftar sekarang)
// false = hanya pengelola yang sudah login yang bisa membuat akun pengelola (disarankan saat dipublikasikan)
const ALLOW_ADMIN_SIGNUP = true;

// Isi kalau frontend ada di domain lain, mis. ['https://nadyashafwa9408-code.github.io']
// Kosongkan kalau frontend dan api/ ada di folder yang sama (XAMPP).
const ALLOWED_ORIGINS = [];

date_default_timezone_set('Asia/Jakarta');
