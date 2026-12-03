<?php
require_once __DIR__ . '/admin_auth.php';

$adminUser = require_admin($pdo);
$errors = [];
$success = $_SESSION['admin_fnb_success'] ?? '';
unset($_SESSION['admin_fnb_success']);

/* =========================================================
 * Helper Fungsi Admin F&B (Selaras dengan fnb.php & smart_warnet.sql)
 * ========================================================= */

$menuUploadDir = __DIR__ . '/uploads/menu/';
$menuMaxFileSize = 2 * 1024 * 1024; // 2MB
$menuAllowedExt = ['jpg', 'jpeg', 'png', 'webp'];
$orderStatuses = ['menunggu', 'diproses', 'selesai', 'dibatalkan'];

function admin_fnb_get_schema(PDO $pdo): array
{
    $schema = [
        'has_deskripsi' => false,
        'has_gambar' => false,
        'categories' => ['makanan', 'minuman', 'snack', 'etc'],
    ];

    try {
        $cols = $pdo->query('SHOW COLUMNS FROM menu')->fetchAll();
        foreach ($cols as $col) {
            $field = (string) ($col['Field'] ?? '');
            if ($field === 'deskripsi') {
                $schema['has_deskripsi'] = true;
            } elseif ($field === 'gambar') {
                $schema['has_gambar'] = true;
            } elseif ($field === 'kategori') {
                $type = (string) ($col['Type'] ?? '');
                if (preg_match_all("/'([^']+)'/", $type, $matches) && !empty($matches[1])) {
                    $parsed = $matches[1];
                    if (!in_array('etc', $parsed, true)) {
                        $withEtc = array_merge($parsed, ['etc']);
                        $enumSql = implode(',', array_map(
                            static fn(string $val): string => "'" . str_replace("'", "''", $val) . "'",
                            $withEtc
                        ));
                        try {
                            $pdo->exec("ALTER TABLE menu MODIFY kategori ENUM($enumSql) NOT NULL");
                            $parsed = $withEtc;
                        } catch (PDOException $alterEx) {
                            error_log($alterEx->getMessage());
                        }
                    }
                    $schema['categories'] = $parsed;
                }
            }
        }
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
    }

    return $schema;
}

function admin_fnb_category_label(string $kategori): string
{
    $map = [
        'makanan' => 'Makanan',
        'minuman' => 'Minuman',
        'snack' => 'Camilan (Snack)',
        'etc' => 'Lainnya (Etc)',
    ];
    $key = strtolower(trim($kategori));
    return $map[$key] ?? ucfirst($key);
}

function admin_fnb_default_filename(string $kategori): string
{
    $katLower = strtolower(trim($kategori));
    if ($katLower === 'makanan') {
        return 'default-makanan.svg';
    }
    if ($katLower === 'minuman') {
        return 'default-minuman.svg';
    }
    if ($katLower === 'snack') {
        return 'default-snack.svg';
    }

    return 'default-etc.svg';
}

function admin_fnb_is_default_image(?string $gambar): bool
{
    $clean = basename(trim((string) $gambar));
    return in_array($clean, [
        '',
        'default-makanan.svg',
        'default-minuman.svg',
        'default-snack.svg',
        'default-etc.svg',
    ], true);
}

function admin_fnb_status_label(string $status): string
{
    $map = [
        'menunggu' => 'Menunggu',
        'diproses' => 'Diproses',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];
    return $map[$status] ?? ucfirst($status);
}

function admin_fnb_seeded_filename(string $namaMenu): ?string
{
    $seededImages = [
        'nasi goreng' => 'nasi-goreng.jpg',
        'mie goreng' => 'mie-goreng.jpg',
        'kentang goreng' => 'kentang-goreng.jpg',
        'es teh' => 'es-teh.jpg',
        'es teh manis' => 'es-teh.jpg',
        'kopi susu' => 'kopi-susu.jpg',
        'indomie goreng telur' => 'indomie-goreng.jpg',
        'indomie goreng' => 'indomie-goreng.jpg',
    ];
    $nameLower = strtolower(trim($namaMenu));
    if (isset($seededImages[$nameLower])) {
        $seededPath = __DIR__ . '/assets/images/fnb/' . $seededImages[$nameLower];
        if (file_exists($seededPath) && is_file($seededPath)) {
            return $seededImages[$nameLower];
        }
    }
    return null;
}

function admin_fnb_resolve_image(?string $gambar, string $namaMenu, string $kategori): string
{
    $gambarClean = trim((string) $gambar);
    if ($gambarClean !== '') {
        $safeName = basename($gambarClean);
        if ($safeName !== '' && $safeName !== '.' && $safeName !== '..') {
            $uploadedPath = __DIR__ . '/uploads/menu/' . $safeName;
            if (file_exists($uploadedPath) && is_file($uploadedPath)) {
                return 'uploads/menu/' . $safeName;
            }
            $assetPath = __DIR__ . '/assets/images/fnb/' . $safeName;
            if (file_exists($assetPath) && is_file($assetPath)) {
                return 'assets/images/fnb/' . $safeName;
            }
        }
    }

    $seeded = admin_fnb_seeded_filename($namaMenu);
    if ($seeded !== null) {
        return 'assets/images/fnb/' . $seeded;
    }

    return 'assets/images/fnb/' . admin_fnb_default_filename($kategori);
}

function admin_fnb_delete_uploaded_file(?string $gambar, string $uploadDir): void
{
    $clean = trim((string) $gambar);
    if ($clean === '') {
        return;
    }
    $safeName = basename($clean);
    if ($safeName === '' || $safeName === '.' || $safeName === '..') {
        return;
    }
    $fullPath = $uploadDir . $safeName;
    if (file_exists($fullPath) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

$menuSchema = admin_fnb_get_schema($pdo);
$categories = $menuSchema['categories'];
$hasDeskripsiCol = $menuSchema['has_deskripsi'];
$hasGambarCol = $menuSchema['has_gambar'];

$form = [
    'nama_menu' => '',
    'kategori' => $categories[0] ?? 'makanan',
    'deskripsi' => '',
    'harga' => '',
    'tersedia' => '1',
    'gambar' => '',
];
$editingId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('aksi');

    if (!csrf_valid()) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($action === 'update_order_status') {
        $idPesanan = (int) input('id_pesanan');
        $newStatus = trim(input('status'));

        if ($idPesanan <= 0 || !in_array($newStatus, $orderStatuses, true)) {
            $errors[] = 'Data pembaruan status pesanan tidak valid.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmtOrd = $pdo->prepare(
                    'SELECT id_pesanan, kode_pesanan, status
                     FROM pesanan
                     WHERE id_pesanan = :id
                     LIMIT 1
                     FOR UPDATE'
                );
                $stmtOrd->execute(['id' => $idPesanan]);
                $orderRow = $stmtOrd->fetch();

                if (!$orderRow) {
                    $pdo->rollBack();
                    $errors[] = 'Pesanan tidak ditemukan.';
                } else {
                    $stmtUpdOrd = $pdo->prepare(
                        'UPDATE pesanan SET status = :status WHERE id_pesanan = :id'
                    );
                    $stmtUpdOrd->execute([
                        'status' => $newStatus,
                        'id' => $idPesanan,
                    ]);
                    $pdo->commit();

                    $_SESSION['admin_fnb_success'] = 'Status pesanan '
                        . $orderRow['kode_pesanan']
                        . ' diperbarui menjadi "' . admin_fnb_status_label($newStatus) . '".';
                    header('Location: admin_fnb.php#daftarPesanan', true, 303);
                    exit;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($exception->getMessage());
                $errors[] = 'Gagal memperbarui status pesanan. Coba lagi.';
            }
        }
    } elseif ($action === 'delete') {
        $deleteId = (int) input('id');
        if ($deleteId <= 0) {
            $errors[] = 'Menu yang dipilih tidak valid.';
        } else {
            try {
                $existingGambar = null;
                if ($hasGambarCol) {
                    $stmtOld = $pdo->prepare('SELECT gambar FROM menu WHERE id_menu = :id LIMIT 1');
                    $stmtOld->execute(['id' => $deleteId]);
                    $oldRow = $stmtOld->fetch();
                    $existingGambar = $oldRow ? ($oldRow['gambar'] ?? null) : null;
                }

                $query = $pdo->prepare('DELETE FROM menu WHERE id_menu = :id');
                $query->execute(['id' => $deleteId]);

                if ($query->rowCount() === 0) {
                    $errors[] = 'Menu tidak ditemukan.';
                } else {
                    if ($hasGambarCol) {
                        admin_fnb_delete_uploaded_file($existingGambar, $menuUploadDir);
                    }
                    $_SESSION['admin_fnb_success'] = 'Menu berhasil dihapus.';
                    header('Location: admin_fnb.php', true, 303);
                    exit;
                }
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                if (($exception->errorInfo[1] ?? null) === 1451) {
                    $errors[] = 'Menu sudah digunakan pada pesanan dan tidak dapat dihapus. Nonaktifkan menu agar tidak dipesan lagi.';
                } else {
                    $errors[] = 'Gagal menghapus menu. Coba lagi.';
                }
            }
        }
    } elseif ($action === 'create' || $action === 'update') {
        $editingId = ($action === 'update') ? (int) input('id') : 0;
        $form = [
            'nama_menu' => trim(input('nama_menu')),
            'kategori' => strtolower(trim(input('kategori'))),
            'deskripsi' => trim(input('deskripsi')),
            'harga' => trim(input('harga')),
            'tersedia' => input('tersedia'),
            'gambar' => trim(input('gambar_lama')),
        ];
        $hapusGambar = (input('hapus_gambar') === '1');

        if ($action === 'update' && $editingId <= 0) {
            $errors[] = 'Menu yang dipilih tidak valid.';
        }
        if ($form['nama_menu'] === '' || strlen($form['nama_menu']) > 100) {
            $errors[] = 'Nama menu wajib diisi dan maksimal 100 karakter.';
        }
        if (!in_array($form['kategori'], $categories, true)) {
            $errors[] = 'Kategori menu tidak valid.';
        }
        if (strlen($form['deskripsi']) > 500) {
            $errors[] = 'Deskripsi menu maksimal 500 karakter.';
        }
        if (
            !preg_match('/^\d+(?:\.\d{1,2})?$/', $form['harga'])
            || (float) $form['harga'] > 99999999.99
        ) {
            $errors[] = 'Harga harus berupa angka non-negatif dengan maksimal 2 angka desimal.';
        }
        if (!in_array($form['tersedia'], ['0', '1'], true)) {
            $errors[] = 'Status ketersediaan tidak valid.';
        }

        // Ambil gambar lama dari DB saat update agar aman dari manipulasi hidden input
        $oldDbGambar = null;
        $oldDbNama = '';
        if ($action === 'update' && $hasGambarCol && $editingId > 0 && !$errors) {
            try {
                $stmtOldImg = $pdo->prepare('SELECT nama_menu, gambar FROM menu WHERE id_menu = :id LIMIT 1');
                $stmtOldImg->execute(['id' => $editingId]);
                $oldImgRow = $stmtOldImg->fetch();
                if ($oldImgRow) {
                    $oldDbNama = (string) ($oldImgRow['nama_menu'] ?? '');
                    $oldDbGambar = $oldImgRow['gambar'] ?? null;
                    $form['gambar'] = (string) ($oldDbGambar ?? '');
                } else {
                    $editingId = 0;
                    $errors[] = 'Menu tidak ditemukan.';
                }
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $errors[] = 'Gagal memuat data menu lama.';
            }
        }

        // Validasi unggah gambar opsional; jika kosong gunakan gambar default kategori
        $defaultImageForCat = admin_fnb_default_filename($form['kategori']);
        $hasNewImage = false;
        if ($action === 'create') {
            $newImageFilename = $defaultImageForCat;
        } elseif ($hapusGambar) {
            $newImageFilename = $defaultImageForCat;
        } elseif ($oldDbGambar === null || trim((string) $oldDbGambar) === '') {
            $seededExisting = admin_fnb_seeded_filename($oldDbNama !== '' ? $oldDbNama : $form['nama_menu']);
            $newImageFilename = $seededExisting ?? $defaultImageForCat;
        } elseif (admin_fnb_is_default_image($oldDbGambar)) {
            $newImageFilename = $defaultImageForCat;
        } else {
            $newImageFilename = (string) $oldDbGambar;
        }

        if ($hasGambarCol && isset($_FILES['gambar']) && $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploadErr = $_FILES['gambar']['error'];
            if ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE) {
                $errors[] = 'Ukuran file gambar melebihi batas maksimal 2MB.';
            } elseif ($uploadErr !== UPLOAD_ERR_OK) {
                $errors[] = 'Terjadi kesalahan saat mengunggah gambar menu.';
            } else {
                $tmpFile = $_FILES['gambar']['tmp_name'];
                $origName = (string) $_FILES['gambar']['name'];
                $fileSize = (int) $_FILES['gambar']['size'];
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

                if (!in_array($ext, $menuAllowedExt, true)) {
                    $errors[] = 'Format gambar menu hanya boleh JPG, JPEG, PNG, atau WEBP.';
                }
                if ($fileSize > $menuMaxFileSize) {
                    $errors[] = 'Ukuran gambar menu maksimal 2MB.';
                }

                $imgInfo = ($tmpFile !== '' && is_uploaded_file($tmpFile)) ? @getimagesize($tmpFile) : false;
                $validTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
                if (defined('IMAGETYPE_WEBP')) {
                    $validTypes[] = IMAGETYPE_WEBP;
                }
                if ($imgInfo === false || !in_array($imgInfo[2], $validTypes, true)) {
                    $errors[] = 'File yang diunggah bukan gambar valid (JPG/PNG/WEBP).';
                }

                if (!$errors) {
                    $hasNewImage = true;
                    $newImageFilename = 'menu_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                }
            }
        }

        if (!$errors) {
            $movedNewFile = false;
            $targetPath = $menuUploadDir . $newImageFilename;

            if ($hasNewImage) {
                if (!is_dir($menuUploadDir)) {
                    mkdir($menuUploadDir, 0755, true);
                }
                if (move_uploaded_file($_FILES['gambar']['tmp_name'], $targetPath)) {
                    $movedNewFile = true;
                } else {
                    $errors[] = 'Gagal menyimpan file gambar ke folder uploads/menu/.';
                }
            }

            if (!$errors) {
                try {
                    if ($action === 'create') {
                        $cols = ['nama_menu', 'kategori', 'harga', 'tersedia'];
                        $vals = [':nama', ':kategori', ':harga', ':tersedia'];
                        $params = [
                            'nama' => $form['nama_menu'],
                            'kategori' => $form['kategori'],
                            'harga' => $form['harga'],
                            'tersedia' => (int) $form['tersedia'],
                        ];

                        if ($hasDeskripsiCol) {
                            $cols[] = 'deskripsi';
                            $vals[] = ':deskripsi';
                            $params['deskripsi'] = $form['deskripsi'] !== '' ? $form['deskripsi'] : null;
                        }
                        if ($hasGambarCol) {
                            $cols[] = 'gambar';
                            $vals[] = ':gambar';
                            $params['gambar'] = $newImageFilename;
                        }

                        $sql = 'INSERT INTO menu (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')';
                        $query = $pdo->prepare($sql);
                        $query->execute($params);
                        $_SESSION['admin_fnb_success'] = 'Menu F&B berhasil ditambahkan.';
                    } else {
                        $setParts = [
                            'nama_menu = :nama',
                            'kategori = :kategori',
                            'harga = :harga',
                            'tersedia = :tersedia',
                        ];
                        $params = [
                            'nama' => $form['nama_menu'],
                            'kategori' => $form['kategori'],
                            'harga' => $form['harga'],
                            'tersedia' => (int) $form['tersedia'],
                            'id' => $editingId,
                        ];

                        if ($hasDeskripsiCol) {
                            $setParts[] = 'deskripsi = :deskripsi';
                            $params['deskripsi'] = $form['deskripsi'] !== '' ? $form['deskripsi'] : null;
                        }
                        if ($hasGambarCol) {
                            $setParts[] = 'gambar = :gambar';
                            $params['gambar'] = $newImageFilename;
                        }

                        $sql = 'UPDATE menu SET ' . implode(', ', $setParts) . ' WHERE id_menu = :id';
                        $query = $pdo->prepare($sql);
                        $query->execute($params);

                        if ($hasGambarCol && ($hasNewImage || $hapusGambar) && $oldDbGambar) {
                            admin_fnb_delete_uploaded_file((string) $oldDbGambar, $menuUploadDir);
                        }

                        $_SESSION['admin_fnb_success'] = 'Menu F&B berhasil diperbarui.';
                    }

                    header('Location: admin_fnb.php', true, 303);
                    exit;
                } catch (PDOException $exception) {
                    if ($movedNewFile && file_exists($targetPath)) {
                        @unlink($targetPath);
                    }
                    error_log($exception->getMessage());
                    $errors[] = 'Gagal menyimpan menu. Coba lagi.';
                }
            }
        }
    } else {
        $errors[] = 'Aksi tidak dikenali.';
    }
}

/* Muat data menu yang akan diedit */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $parsedEditId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($parsedEditId === false || $parsedEditId < 1) {
        $editingId = 0;
        $errors[] = 'Menu yang dipilih tidak valid.';
    } else {
        $editingId = (int) $parsedEditId;
        try {
            $selEdit = ['nama_menu', 'kategori', 'harga', 'tersedia'];
            if ($hasDeskripsiCol) {
                $selEdit[] = 'deskripsi';
            }
            if ($hasGambarCol) {
                $selEdit[] = 'gambar';
            }

            $query = $pdo->prepare(
                'SELECT ' . implode(', ', $selEdit) . ' FROM menu WHERE id_menu = :id'
            );
            $query->execute(['id' => $editingId]);
            $menuToEdit = $query->fetch();

            if ($menuToEdit) {
                $hargaNum = (float) $menuToEdit['harga'];
                $hargaFormatted = (fmod($hargaNum, 1.0) == 0.0)
                    ? (string) (int) $hargaNum
                    : (string) $menuToEdit['harga'];
                $form = [
                    'nama_menu' => (string) $menuToEdit['nama_menu'],
                    'kategori' => (string) $menuToEdit['kategori'],
                    'deskripsi' => (string) ($menuToEdit['deskripsi'] ?? ''),
                    'harga' => $hargaFormatted,
                    'tersedia' => (string) $menuToEdit['tersedia'],
                    'gambar' => (string) ($menuToEdit['gambar'] ?? ''),
                ];
            } else {
                $editingId = 0;
                $errors[] = 'Menu tidak ditemukan.';
            }
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $errors[] = 'Data menu gagal dimuat.';
        }
    }
}

/* Muat daftar seluruh menu */
$menus = [];
try {
    $selList = ['id_menu', 'nama_menu', 'kategori', 'harga', 'tersedia'];
    if ($hasDeskripsiCol) {
        $selList[] = 'deskripsi';
    }
    if ($hasGambarCol) {
        $selList[] = 'gambar';
    }

    $menus = $pdo->query(
        'SELECT ' . implode(', ', $selList) . ' FROM menu ORDER BY id_menu DESC'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $errors[] = 'Daftar menu gagal dimuat.';
}

/* Muat daftar pesanan F&B beserta item detailnya */
$orders = [];
$activeOrdersCount = 0;
$totalRevenueFnb = 0.0;

try {
    $ordersRaw = $pdo->query(
        "SELECT p.id_pesanan, p.kode_pesanan, p.waktu_pesan, p.status,
                p.total_harga, p.catatan,
                m.nomor_meja, u.nama_lengkap, u.username
         FROM pesanan p
         JOIN booking b ON b.id_booking = p.id_booking
         JOIN meja_pc m ON m.id_meja = b.id_meja
         JOIN pengguna u ON u.id_pengguna = b.id_pengguna
         ORDER BY FIELD(p.status, 'menunggu', 'diproses', 'selesai', 'dibatalkan'),
                  p.waktu_pesan DESC,
                  p.id_pesanan DESC
         LIMIT 50"
    )->fetchAll();

    if (!empty($ordersRaw)) {
        $orderIds = array_map(
            static fn(array $r): int => (int) $r['id_pesanan'],
            $ordersRaw
        );
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $stmtDetail = $pdo->prepare(
            "SELECT id_pesanan, nama_menu, jumlah
             FROM detail_pesanan
             WHERE id_pesanan IN ($placeholders)
             ORDER BY id_detail ASC"
        );
        $stmtDetail->execute($orderIds);

        $detailsMap = [];
        foreach ($stmtDetail->fetchAll() as $dRow) {
            $detailsMap[(int) $dRow['id_pesanan']][] = $dRow;
        }

        foreach ($ordersRaw as $oRow) {
            $oid = (int) $oRow['id_pesanan'];
            $oRow['items'] = $detailsMap[$oid] ?? [];
            $orders[] = $oRow;
        }
    }

    // Ringkasan pesanan keseluruhan dari database
    $statsRow = $pdo->query(
        "SELECT
            SUM(CASE WHEN status IN ('menunggu','diproses') THEN 1 ELSE 0 END) AS active_count,
            COALESCE(SUM(CASE WHEN status <> 'dibatalkan' THEN total_harga ELSE 0 END), 0) AS total_revenue
         FROM pesanan"
    )->fetch();

    if ($statsRow) {
        $activeOrdersCount = (int) ($statsRow['active_count'] ?? 0);
        $totalRevenueFnb = (float) ($statsRow['total_revenue'] ?? 0);
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $errors[] = 'Daftar pesanan F&B gagal dimuat.';
}

$readyMenuCount = 0;
foreach ($menus as $m) {
    if ((int) $m['tersedia'] === 1) {
        $readyMenuCount++;
    }
}

$adminTopbar = admin_topbar_info($adminUser);
$adminName = $adminTopbar['name'];
$adminInitial = $adminTopbar['initial'];
$adminHasPhoto = $adminTopbar['has_photo'];
$adminPhotoSrc = $adminTopbar['photo_src'];

require __DIR__ . '/admin_fnb.xhtml';
