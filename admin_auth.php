<?php
require_once __DIR__ . '/koneksi.php';

function require_admin(PDO $pdo): array
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php', true, 303);
        exit;
    }

    try {
        try {
            $query = $pdo->prepare(
                'SELECT nama_lengkap, username, role, foto
                 FROM pengguna
                 WHERE id_pengguna = :id
                 LIMIT 1'
            );
            $query->execute(['id' => (int) $_SESSION['user_id']]);
            $admin = $query->fetch();
        } catch (PDOException $fotoException) {
            $query = $pdo->prepare(
                'SELECT nama_lengkap, username, role
                 FROM pengguna
                 WHERE id_pengguna = :id
                 LIMIT 1'
            );
            $query->execute(['id' => (int) $_SESSION['user_id']]);
            $admin = $query->fetch();
        }
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        exit('Gagal memverifikasi akses admin. Coba lagi nanti.');
    }

    if (!$admin) {
        unset($_SESSION['user_id']);
        header('Location: login.php', true, 303);
        exit;
    }

    if (strtolower(trim((string) $admin['role'])) !== 'admin') {
        http_response_code(403);
        exit('Halaman ini hanya dapat diakses oleh admin.');
    }

    return $admin;
}

function admin_topbar_info(array $adminUser): array
{
    $name = trim((string) ($adminUser['nama_lengkap'] ?? ''));
    if ($name === '') {
        $name = trim((string) ($adminUser['username'] ?? 'Admin'));
    }
    $initial = $name !== '' ? strtoupper(substr($name, 0, 1)) : 'A';
    $hasCustomPhoto = false;
    $photoSrc = 'assets/images/default-avatar.svg';

    $fotoDb = trim((string) ($adminUser['foto'] ?? ''));
    if (
        $fotoDb !== ''
        && $fotoDb !== 'default'
        && $fotoDb !== 'default.png'
        && $fotoDb !== 'default-avatar.svg'
    ) {
        $safeName = basename($fotoDb);
        $fullPath = __DIR__ . '/uploads/profiles/' . $safeName;
        if (file_exists($fullPath) && is_file($fullPath)) {
            $photoSrc = 'uploads/profiles/' . $safeName;
            $hasCustomPhoto = true;
        }
    }

    return [
        'name' => $name,
        'initial' => $initial,
        'has_photo' => $hasCustomPhoto,
        'photo_src' => $photoSrc,
    ];
}
