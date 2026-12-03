<?php
require_once __DIR__ . '/admin_auth.php';

$adminUser = require_admin($pdo);
$errors = [];
$success = $_SESSION['admin_pc_success'] ?? '';
unset($_SESSION['admin_pc_success']);

$hasKategoriCol = false;
try {
    $pcCols = $pdo->query('SHOW COLUMNS FROM meja_pc')->fetchAll(PDO::FETCH_COLUMN);
    $hasKategoriCol = in_array('kategori', $pcCols, true);
} catch (PDOException $exception) {
    error_log($exception->getMessage());
}

$categories = ['reguler', 'vip', 'vvip'];
$statuses = ['tersedia', 'dipakai', 'maintenance'];

function admin_pc_category_label(string $kategori): string
{
    $key = strtolower(trim($kategori));
    if ($key === 'vip') {
        return 'VIP';
    }
    if ($key === 'vvip') {
        return 'VVIP';
    }
    return 'Reguler';
}

$form = [
    'nomor_meja' => '',
    'kategori' => 'reguler',
    'spesifikasi' => '',
    'tarif_per_jam' => '',
    'status' => 'tersedia',
];
$editingId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('aksi');

    if (!csrf_valid()) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($action === 'delete') {
        $deleteId = (int) input('id');
        if ($deleteId <= 0) {
            $errors[] = 'PC yang dipilih tidak valid.';
        } else {
            try {
                $query = $pdo->prepare('DELETE FROM meja_pc WHERE id_meja = :id');
                $query->execute(['id' => $deleteId]);

                if ($query->rowCount() === 0) {
                    $errors[] = 'PC tidak ditemukan.';
                } else {
                    $_SESSION['admin_pc_success'] = 'Data PC berhasil dihapus.';
                    header('Location: admin_pc.php', true, 303);
                    exit;
                }
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                if (($exception->errorInfo[1] ?? null) === 1451) {
                    $errors[] = 'PC memiliki riwayat booking sehingga tidak dapat dihapus. Ubah statusnya menjadi maintenance.';
                } else {
                    $errors[] = 'Gagal menghapus data PC. Coba lagi.';
                }
            }
        }
    } elseif ($action === 'create' || $action === 'update') {
        $editingId = ($action === 'update') ? (int) input('id') : 0;
        $form = [
            'nomor_meja' => trim(input('nomor_meja')),
            'kategori' => strtolower(trim(input('kategori') !== '' ? input('kategori') : 'reguler')),
            'spesifikasi' => trim(input('spesifikasi')),
            'tarif_per_jam' => trim(input('tarif_per_jam')),
            'status' => input('status'),
        ];
        if ($action === 'update' && $editingId <= 0) {
            $errors[] = 'PC yang dipilih tidak valid.';
        }
        if ($form['nomor_meja'] === '' || strlen($form['nomor_meja']) > 10) {
            $errors[] = 'Nomor PC wajib diisi dan maksimal 10 karakter.';
        }
        if ($hasKategoriCol && !in_array($form['kategori'], $categories, true)) {
            $errors[] = 'Tipe/kategori PC tidak valid.';
        }
        if ($form['spesifikasi'] === '') {
            $errors[] = 'Spesifikasi PC wajib diisi.';
        }
        if (
            !preg_match('/^\d+(?:\.\d{1,2})?$/', $form['tarif_per_jam'])
            || (float) $form['tarif_per_jam'] > 99999999.99
        ) {
            $errors[] = 'Tarif harus berupa angka non-negatif dengan maksimal 2 angka desimal.';
        }
        if (!in_array($form['status'], $statuses, true)) {
            $errors[] = 'Status PC tidak valid.';
        }

        if (!$errors) {
            try {
                if ($action === 'create') {
                    if ($hasKategoriCol) {
                        $query = $pdo->prepare(
                            'INSERT INTO meja_pc (nomor_meja, kategori, spesifikasi, tarif_per_jam, status)
                             VALUES (:nomor, :kategori, :spesifikasi, :tarif, :status)'
                        );
                        $query->execute([
                            'nomor' => $form['nomor_meja'],
                            'kategori' => $form['kategori'],
                            'spesifikasi' => $form['spesifikasi'],
                            'tarif' => $form['tarif_per_jam'],
                            'status' => $form['status'],
                        ]);
                    } else {
                        $query = $pdo->prepare(
                            'INSERT INTO meja_pc (nomor_meja, spesifikasi, tarif_per_jam, status)
                             VALUES (:nomor, :spesifikasi, :tarif, :status)'
                        );
                        $query->execute([
                            'nomor' => $form['nomor_meja'],
                            'spesifikasi' => $form['spesifikasi'],
                            'tarif' => $form['tarif_per_jam'],
                            'status' => $form['status'],
                        ]);
                    }
                    $_SESSION['admin_pc_success'] = 'PC berhasil ditambahkan.';
                } else {
                    if ($hasKategoriCol) {
                        $query = $pdo->prepare(
                            'UPDATE meja_pc
                             SET nomor_meja = :nomor,
                                 kategori = :kategori,
                                 spesifikasi = :spesifikasi,
                                 tarif_per_jam = :tarif,
                                 status = :status
                             WHERE id_meja = :id'
                        );
                        $query->execute([
                            'nomor' => $form['nomor_meja'],
                            'kategori' => $form['kategori'],
                            'spesifikasi' => $form['spesifikasi'],
                            'tarif' => $form['tarif_per_jam'],
                            'status' => $form['status'],
                            'id' => $editingId,
                        ]);
                    } else {
                        $query = $pdo->prepare(
                            'UPDATE meja_pc
                             SET nomor_meja = :nomor,
                                 spesifikasi = :spesifikasi,
                                 tarif_per_jam = :tarif,
                                 status = :status
                             WHERE id_meja = :id'
                        );
                        $query->execute([
                            'nomor' => $form['nomor_meja'],
                            'spesifikasi' => $form['spesifikasi'],
                            'tarif' => $form['tarif_per_jam'],
                            'status' => $form['status'],
                            'id' => $editingId,
                        ]);
                    }
                    $_SESSION['admin_pc_success'] = 'Data PC berhasil diperbarui.';
                }

                header('Location: admin_pc.php', true, 303);
                exit;
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                if (($exception->errorInfo[1] ?? null) === 1062) {
                    $errors[] = 'Nomor PC tersebut sudah digunakan.';
                } else {
                    $errors[] = 'Gagal menyimpan data PC. Coba lagi.';
                }
            }
        }
    } else {
        $errors[] = 'Aksi tidak dikenali.';
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $parsedEditId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($parsedEditId === false || $parsedEditId < 1) {
        $editingId = 0;
        $errors[] = 'PC yang dipilih tidak valid.';
    } else {
        $editingId = (int) $parsedEditId;
        try {
            $selEdit = $hasKategoriCol
                ? 'SELECT nomor_meja, kategori, spesifikasi, tarif_per_jam, status FROM meja_pc WHERE id_meja = :id'
                : 'SELECT nomor_meja, spesifikasi, tarif_per_jam, status FROM meja_pc WHERE id_meja = :id';
            $query = $pdo->prepare($selEdit);
            $query->execute(['id' => $editingId]);
            $pcToEdit = $query->fetch();

            if ($pcToEdit) {
                $tarifNum = (float) $pcToEdit['tarif_per_jam'];
                $tarifFormatted = (fmod($tarifNum, 1.0) == 0.0)
                    ? (string) (int) $tarifNum
                    : (string) $pcToEdit['tarif_per_jam'];
                $form = [
                    'nomor_meja' => (string) $pcToEdit['nomor_meja'],
                    'kategori' => strtolower(trim((string) ($pcToEdit['kategori'] ?? 'reguler'))),
                    'spesifikasi' => (string) $pcToEdit['spesifikasi'],
                    'tarif_per_jam' => $tarifFormatted,
                    'status' => (string) $pcToEdit['status'],
                ];
            } else {
                $editingId = 0;
                $errors[] = 'PC tidak ditemukan.';
            }
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $errors[] = 'Data PC gagal dimuat.';
        }
    }
}

/* Muat daftar PC urut berdasarkan tipe (Reguler -> VIP -> VVIP), lalu nomor PC */
try {
    if ($hasKategoriCol) {
        $pcs = $pdo->query(
            "SELECT id_meja, nomor_meja, kategori, spesifikasi, tarif_per_jam, status
             FROM meja_pc
             ORDER BY FIELD(LOWER(TRIM(kategori)), 'reguler', 'vip', 'vvip'),
                      CAST(SUBSTRING_INDEX(nomor_meja, '-', -1) AS UNSIGNED) ASC,
                      nomor_meja ASC,
                      id_meja ASC"
        )->fetchAll();
    } else {
        $pcs = $pdo->query(
            "SELECT id_meja, nomor_meja, spesifikasi, tarif_per_jam, status
             FROM meja_pc
             ORDER BY tarif_per_jam ASC,
                      CAST(SUBSTRING_INDEX(nomor_meja, '-', -1) AS UNSIGNED) ASC,
                      nomor_meja ASC,
                      id_meja ASC"
        )->fetchAll();
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $pcs = [];
    $errors[] = 'Daftar PC gagal dimuat.';
}

$adminTopbar = admin_topbar_info($adminUser);
$adminName = $adminTopbar['name'];
$adminInitial = $adminTopbar['initial'];
$adminHasPhoto = $adminTopbar['has_photo'];
$adminPhotoSrc = $adminTopbar['photo_src'];

require __DIR__ . '/admin_pc.xhtml';
