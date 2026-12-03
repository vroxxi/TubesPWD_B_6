<?php
require_once __DIR__ . '/koneksi.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$nama = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim(input('nama'));
    $username = strtolower(trim(input('username')));
    $email = strtolower(trim(input('email')));
    $password = input('password');
    $konfirmasi = input('konfirmasi');

    if (!csrf_valid()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($nama === '' || strlen($nama) > 100) {
        $error = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        $error = 'Username harus 3–50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 150
    ) {
        $error = 'Masukkan alamat email yang valid.';
    } elseif (
        strlen($password) < 8
        || strlen($password) > 72
    ) {
        $error = 'Password harus sepanjang 8–72 byte. '
            . 'Untuk huruf dan angka biasa, 1 karakter = 1 byte.';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        try {
            $cekUsername = $pdo->prepare(
                'SELECT 1 FROM pengguna WHERE username = :username LIMIT 1'
            );
            $cekUsername->execute(['username' => $username]);

            if ($cekUsername->fetchColumn()) {
                $error = 'Username sudah digunakan. Silakan pilih username lain.';
            } else {
                $cekEmail = $pdo->prepare(
                    'SELECT 1 FROM pengguna WHERE email = :email LIMIT 1'
                );
                $cekEmail->execute(['email' => $email]);

                if ($cekEmail->fetchColumn()) {
                    $error = 'Email sudah terdaftar. Gunakan email lain.';
                }
            }

            if ($error === '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $query = $pdo->prepare(
                    'INSERT INTO pengguna
                        (nama_lengkap, username, email, password_hash)
                     VALUES
                        (:nama, :username, :email, :password)'
                );

                $query->execute([
                    'nama' => $nama,
                    'username' => $username,
                    'email' => $email,
                    'password' => $hash,
                ]);

                $_SESSION['pesan'] =
                    'Pendaftaran berhasil. Silakan masuk.';

                header('Location: login.php', true, 303);
                exit;
            }
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                $error = 'Username atau email sudah digunakan. Periksa kembali data Anda.';
            } else {
                error_log($exception->getMessage());
                $error = 'Pendaftaran gagal. Silakan coba lagi.';
            }
        }
    }
}

require __DIR__ . '/pendaftaran.xhtml';