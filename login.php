<?php
require_once __DIR__ . '/koneksi.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$identifier = '';
$pesan = $_SESSION['pesan'] ?? '';

unset($_SESSION['pesan']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = strtolower(trim(input('identifier')));
    $password = input('password');

    if (!csrf_valid()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($identifier === '' || $password === '') {
        $error = 'Isi username/email dan password.';
    } else {
        try {
            $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
            $field = $isEmail ? 'email' : 'username';
            $query = $pdo->prepare(
                'SELECT id_pengguna, password_hash
                 FROM pengguna
                 WHERE ' . $field . ' = :identifier
                 LIMIT 1'
            );

            $query->execute(['identifier' => $identifier]);
            $pengguna = $query->fetch();

            if (
                $pengguna
                && password_verify($password, $pengguna['password_hash'])
            ) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $pengguna['id_pengguna'];
                $_SESSION['csrf'] = bin2hex(random_bytes(32));

                header('Location: index.php', true, 303);
                exit;
            }

            $error = 'Username/email atau password salah.';
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $error = 'Login sedang bermasalah. Silakan coba lagi.';
        }
    }
}

require __DIR__ . '/login.xhtml';