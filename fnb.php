<?php
require_once __DIR__ . '/koneksi.php';

/* 1. Proteksi Halaman: wajib login terlebih dahulu (sama seperti booking.php & profile.php) */
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

function fnb_get_menu_schema(PDO $pdo): array
{
    $result = [
        'has_deskripsi' => false,
        'has_gambar' => false,
        'categories' => ['makanan', 'minuman', 'snack', 'etc'],
    ];

    try {
        $cols = $pdo->query('SHOW COLUMNS FROM menu')->fetchAll();
        foreach ($cols as $col) {
            $field = (string) ($col['Field'] ?? '');
            if ($field === 'deskripsi') {
                $result['has_deskripsi'] = true;
            } elseif ($field === 'gambar') {
                $result['has_gambar'] = true;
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
                    $result['categories'] = $parsed;
                }
            }
        }
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
    }

    return $result;
}

function fnb_category_meta(string $kategori): array
{
    $key = strtolower(trim($kategori));
    $map = [
        'makanan' => [
            'chip' => 'Makanan',
            'heading' => 'Makanan (Food)',
            'icon' => '&#9832;',
        ],
        'minuman' => [
            'chip' => 'Minuman',
            'heading' => 'Minuman (Drinks)',
            'icon' => '&#9749;',
        ],
        'snack' => [
            'chip' => 'Camilan',
            'heading' => 'Camilan (Snacks)',
            'icon' => '&#9733;',
        ],
        'etc' => [
            'chip' => 'Lainnya / Etc',
            'heading' => 'Lainnya (Etc)',
            'icon' => '&#8801;',
        ],
    ];

    if (isset($map[$key])) {
        return $map[$key];
    }

    $label = ucfirst($key !== '' ? $key : 'Lainnya');
    return [
        'chip' => $label,
        'heading' => $label,
        'icon' => '&#9679;',
    ];
}

function fnb_default_image_for_category(string $kategori): string
{
    $katLower = strtolower(trim($kategori));
    if ($katLower === 'makanan') {
        return 'assets/images/fnb/default-makanan.svg';
    }
    if ($katLower === 'minuman') {
        return 'assets/images/fnb/default-minuman.svg';
    }
    if ($katLower === 'snack') {
        return 'assets/images/fnb/default-snack.svg';
    }

    return 'assets/images/fnb/default-etc.svg';
}

function fnb_resolve_menu_image(?string $gambar, string $namaMenu, string $kategori): string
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

    // Pemetaan foto bawaan untuk menu awal dari smart_warnet.sql jika kolom gambar masih NULL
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
            return 'assets/images/fnb/' . $seededImages[$nameLower];
        }
    }

    return fnb_default_image_for_category($kategori);
}

function fnb_status_meta(string $status): array
{
    $map = [
        'menunggu' => ['label' => 'Menunggu', 'class' => 'status-menunggu'],
        'diproses' => ['label' => 'Diproses', 'class' => 'status-diproses'],
        'selesai' => ['label' => 'Selesai', 'class' => 'status-selesai'],
        'dibatalkan' => ['label' => 'Dibatalkan', 'class' => 'status-dibatalkan'],
    ];

    return $map[$status] ?? ['label' => ucfirst($status), 'class' => 'status-menunggu'];
}

function fnb_format_rupiah(float $amount): string
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

/* 2. Flash Messages */
$successMsg = '';
$errorMsg = '';

if (isset($_SESSION['fnb_success'])) {
    $successMsg = (string) $_SESSION['fnb_success'];
    unset($_SESSION['fnb_success']);
}
if (isset($_SESSION['fnb_error'])) {
    $errorMsg = (string) $_SESSION['fnb_error'];
    unset($_SESSION['fnb_error']);
}

/* 3. Identitas Pengguna yang Sedang Login untuk Topbar & Sidebar */
$userId = (int) $_SESSION['user_id'];
$pengguna = null;
$photoSrc = 'assets/images/default-avatar.svg';
$hasCustomPhoto = false;
$userInitial = 'U';
$userRoleDisplay = 'Player';
$isAdmin = false;

try {
    $stmtUser = $pdo->prepare(
        'SELECT nama_lengkap, username, role, foto
         FROM pengguna
         WHERE id_pengguna = :id
         LIMIT 1'
    );
    $stmtUser->execute(['id' => $userId]);
    $pengguna = $stmtUser->fetch();
} catch (PDOException $exception) {
    // Fallback untuk skema smart_warnet.sql tanpa kolom foto
    try {
        $stmtUser = $pdo->prepare(
            'SELECT nama_lengkap, username, role
             FROM pengguna
             WHERE id_pengguna = :id
             LIMIT 1'
        );
        $stmtUser->execute(['id' => $userId]);
        $pengguna = $stmtUser->fetch();
    } catch (PDOException $exception2) {
        error_log($exception2->getMessage());
        $pengguna = null;
    }
}

if (!$pengguna) {
    unset($_SESSION['user_id']);
    header('Location: login.php', true, 303);
    exit;
}

$userRole = strtolower(trim((string) ($pengguna['role'] ?? 'pelanggan')));
$isAdmin = ($userRole === 'admin');
$userRoleDisplay = ($userRole === 'pelanggan' || $userRole === '')
    ? 'Player'
    : ucfirst($userRole);

$fotoDb = trim((string) ($pengguna['foto'] ?? ''));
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

$sourceName = trim((string) ($pengguna['nama_lengkap'] ?? ''));
if ($sourceName === '') {
    $sourceName = trim((string) ($pengguna['username'] ?? ''));
}
if ($sourceName !== '') {
    $userInitial = strtoupper(substr($sourceName, 0, 1));
}

/* 4. Handle POST: Buat Pesanan F&B / Batalkan Pesanan */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = input('aksi');

    if (!csrf_valid()) {
        $_SESSION['fnb_error'] = 'Token keamanan formulir tidak valid. Muat ulang halaman.';
        header('Location: fnb.php', true, 303);
        exit;
    }

    if ($aksi === 'order_fnb') {
        $idBooking = (int) input('id_booking');
        $catatan = trim(input('catatan'));
        $itemsJson = input('items_json');
        $decoded = json_decode($itemsJson, true);

        if ($idBooking <= 0) {
            $_SESSION['fnb_error'] = 'Pilih meja PC dari booking aktif terlebih dahulu sebelum memesan.';
            header('Location: fnb.php', true, 303);
            exit;
        }

        if (strlen($catatan) > 300) {
            $_SESSION['fnb_error'] = 'Catatan pesanan maksimal 300 karakter.';
            header('Location: fnb.php', true, 303);
            exit;
        }

        if (!is_array($decoded) || empty($decoded)) {
            $_SESSION['fnb_error'] = 'Keranjang pesanan masih kosong. Pilih minimal 1 menu.';
            header('Location: fnb.php', true, 303);
            exit;
        }

        $requestedItems = [];
        foreach ($decoded as $rawMenuId => $rawQty) {
            $menuId = filter_var($rawMenuId, FILTER_VALIDATE_INT);
            $qty = filter_var($rawQty, FILTER_VALIDATE_INT);
            if ($menuId === false || $menuId <= 0 || $qty === false || $qty <= 0 || $qty > 10) {
                $_SESSION['fnb_error'] = 'Jumlah item pesanan tidak valid (maksimal 10 porsi per menu).';
                header('Location: fnb.php', true, 303);
                exit;
            }
            $requestedItems[(int) $menuId] = (int) $qty;
        }

        if (count($requestedItems) > 50) {
            $_SESSION['fnb_error'] = 'Maksimal 50 jenis menu dalam satu pesanan.';
            header('Location: fnb.php', true, 303);
            exit;
        }

        ksort($requestedItems);

        try {
            $pdo->beginTransaction();

            // Verifikasi booking milik user dan masih aktif (berlangsung / dipesan)
            $stmtBooking = $pdo->prepare(
                'SELECT b.id_booking, b.status, m.nomor_meja
                 FROM booking b
                 JOIN meja_pc m ON m.id_meja = b.id_meja
                 WHERE b.id_booking = :id_booking
                   AND b.id_pengguna = :user_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmtBooking->execute([
                'id_booking' => $idBooking,
                'user_id' => $userId,
            ]);
            $bookingRow = $stmtBooking->fetch();

            if (!$bookingRow || !in_array((string) $bookingRow['status'], ['berlangsung', 'dipesan'], true)) {
                $pdo->rollBack();
                $_SESSION['fnb_error'] = 'Booking PC yang dipilih tidak ditemukan atau sudah tidak aktif.';
                header('Location: fnb.php', true, 303);
                exit;
            }

            // Lock dan verifikasi ketersediaan + harga setiap menu dari database
            $stmtMenuLock = $pdo->prepare(
                'SELECT id_menu, nama_menu, harga, tersedia
                 FROM menu
                 WHERE id_menu = :id
                 LIMIT 1
                 FOR UPDATE'
            );

            $orderLines = [];
            $totalHarga = 0.0;

            foreach ($requestedItems as $menuId => $qty) {
                $stmtMenuLock->execute(['id' => $menuId]);
                $menuRow = $stmtMenuLock->fetch();

                if (!$menuRow) {
                    $pdo->rollBack();
                    $_SESSION['fnb_error'] = 'Salah satu menu yang dipilih sudah tidak tersedia.';
                    header('Location: fnb.php', true, 303);
                    exit;
                }

                if ((int) $menuRow['tersedia'] !== 1) {
                    $pdo->rollBack();
                    $_SESSION['fnb_error'] = 'Menu "' . $menuRow['nama_menu'] . '" sedang tidak tersedia.';
                    header('Location: fnb.php', true, 303);
                    exit;
                }

                $hargaSatuan = (float) $menuRow['harga'];
                $totalHarga += ($hargaSatuan * $qty);

                $orderLines[] = [
                    'id_menu' => (int) $menuRow['id_menu'],
                    'nama_menu' => (string) $menuRow['nama_menu'],
                    'jumlah' => $qty,
                    'harga_satuan' => $hargaSatuan,
                ];
            }

            // Buat kode pesanan unik sesuai format PS-YYYYMMDD-XXXXXX
            $kodePesanan = 'PS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $stmtInsertOrder = $pdo->prepare(
                'INSERT INTO pesanan (kode_pesanan, id_booking, status, total_harga, catatan)
                 VALUES (:kode, :id_booking, :status, :total, :catatan)'
            );
            $stmtInsertOrder->execute([
                'kode' => $kodePesanan,
                'id_booking' => $idBooking,
                'status' => 'menunggu',
                'total' => $totalHarga,
                'catatan' => $catatan !== '' ? $catatan : null,
            ]);

            $idPesanan = (int) $pdo->lastInsertId();

            $stmtInsertDetail = $pdo->prepare(
                'INSERT INTO detail_pesanan (id_pesanan, id_menu, nama_menu, jumlah, harga_satuan)
                 VALUES (:id_pesanan, :id_menu, :nama_menu, :jumlah, :harga_satuan)'
            );

            foreach ($orderLines as $line) {
                $stmtInsertDetail->execute([
                    'id_pesanan' => $idPesanan,
                    'id_menu' => $line['id_menu'],
                    'nama_menu' => $line['nama_menu'],
                    'jumlah' => $line['jumlah'],
                    'harga_satuan' => $line['harga_satuan'],
                ]);
            }

            $pdo->commit();

            $_SESSION['fnb_success'] = 'Pesanan berhasil dikirim! Kode: '
                . $kodePesanan
                . ' • Meja ' . $bookingRow['nomor_meja']
                . ' • Total ' . fnb_format_rupiah($totalHarga) . '.';
            header('Location: fnb.php', true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $_SESSION['fnb_error'] = 'Terjadi kesalahan saat memproses pesanan F&B. Silakan coba lagi.';
            header('Location: fnb.php', true, 303);
            exit;
        }
    } elseif ($aksi === 'cancel_order') {
        $idPesanan = (int) input('id_pesanan');
        if ($idPesanan <= 0) {
            $_SESSION['fnb_error'] = 'Pesanan yang dipilih tidak valid.';
            header('Location: fnb.php', true, 303);
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmtOrder = $pdo->prepare(
                'SELECT p.id_pesanan, p.kode_pesanan, p.status
                 FROM pesanan p
                 JOIN booking b ON b.id_booking = p.id_booking
                 WHERE p.id_pesanan = :id_pesanan
                   AND b.id_pengguna = :user_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmtOrder->execute([
                'id_pesanan' => $idPesanan,
                'user_id' => $userId,
            ]);
            $orderRow = $stmtOrder->fetch();

            if (!$orderRow) {
                $pdo->rollBack();
                $_SESSION['fnb_error'] = 'Pesanan tidak ditemukan.';
                header('Location: fnb.php', true, 303);
                exit;
            }

            if ((string) $orderRow['status'] !== 'menunggu') {
                $pdo->rollBack();
                $_SESSION['fnb_error'] = 'Pesanan yang sudah diproses atau selesai tidak dapat dibatalkan.';
                header('Location: fnb.php', true, 303);
                exit;
            }

            $stmtCancel = $pdo->prepare(
                'UPDATE pesanan SET status = :status WHERE id_pesanan = :id_pesanan'
            );
            $stmtCancel->execute([
                'status' => 'dibatalkan',
                'id_pesanan' => $idPesanan,
            ]);

            $pdo->commit();

            $_SESSION['fnb_success'] = 'Pesanan ' . $orderRow['kode_pesanan'] . ' berhasil dibatalkan.';
            header('Location: fnb.php', true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $_SESSION['fnb_error'] = 'Gagal membatalkan pesanan. Coba lagi.';
            header('Location: fnb.php', true, 303);
            exit;
        }
    } else {
        $_SESSION['fnb_error'] = 'Aksi tidak dikenali.';
        header('Location: fnb.php', true, 303);
        exit;
    }
}

/* 5. Ambil Daftar Menu F&B dari Database (smart_warnet.sql -> tabel menu) */
$menuSchema = fnb_get_menu_schema($pdo);
$selectParts = ['id_menu', 'nama_menu', 'kategori', 'harga'];
if ($menuSchema['has_deskripsi']) {
    $selectParts[] = 'deskripsi';
}
if ($menuSchema['has_gambar']) {
    $selectParts[] = 'gambar';
}

$menusRaw = [];
try {
    $sqlMenu = 'SELECT ' . implode(', ', $selectParts)
        . ' FROM menu'
        . ' WHERE tersedia = 1'
        . ' ORDER BY id_menu ASC';
    $menusRaw = $pdo->query($sqlMenu)->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $errorMsg = $errorMsg !== '' ? $errorMsg : 'Daftar menu F&B belum dapat dimuat.';
}

// Kelompokkan menu berdasarkan kategori sesuai urutan DB
$categoryOrder = $menuSchema['categories'];
$groupedMenus = [];
$jsMenus = [];

foreach ($menusRaw as $row) {
    $kat = strtolower(trim((string) $row['kategori']));
    if (!in_array($kat, $categoryOrder, true)) {
        $categoryOrder[] = $kat;
    }

    $idMenu = (int) $row['id_menu'];
    $namaMenu = (string) $row['nama_menu'];
    $deskripsi = trim((string) ($row['deskripsi'] ?? ''));
    if ($deskripsi === '') {
        $deskripsi = 'Menu ' . strtolower(fnb_category_meta($kat)['chip']) . ' pilihan Smart Warnet';
    }
    $harga = (float) $row['harga'];
    $imgSrc = fnb_resolve_menu_image($row['gambar'] ?? null, $namaMenu, $kat);

    $groupedMenus[$kat][] = [
        'id' => $idMenu,
        'name' => $namaMenu,
        'description' => $deskripsi,
        'price' => $harga,
        'image' => $imgSrc,
    ];
    $jsMenus[$idMenu] = [
        'name' => $namaMenu,
        'description' => $deskripsi,
        'price' => $harga,
    ];
}

// Daftar filter kategori untuk chips
$filterCategories = [];
foreach ($categoryOrder as $catKey) {
    $meta = fnb_category_meta($catKey);
    $filterCategories[] = [
        'key' => $catKey,
        'chip' => $meta['chip'],
        'heading' => $meta['heading'],
        'icon' => $meta['icon'],
    ];
}

/* 6. Ambil Booking Aktif & Riwayat Pesanan F&B milik User Login */
$activeBookings = [];
$myOrders = [];

try {
    $stmtActiveBook = $pdo->prepare(
        "SELECT b.id_booking, b.status, m.nomor_meja
         FROM booking b
         JOIN meja_pc m ON m.id_meja = b.id_meja
         WHERE b.id_pengguna = :user_id
           AND b.status IN ('berlangsung', 'dipesan')
         ORDER BY CASE WHEN b.status = 'berlangsung' THEN 0 ELSE 1 END,
                  b.waktu_mulai DESC,
                  b.id_booking DESC"
    );
    $stmtActiveBook->execute(['user_id' => $userId]);
    $activeBookings = $stmtActiveBook->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
}

try {
    $stmtMyOrders = $pdo->prepare(
        'SELECT p.id_pesanan, p.kode_pesanan, p.waktu_pesan, p.status,
                p.total_harga, p.catatan, m.nomor_meja
         FROM pesanan p
         JOIN booking b ON b.id_booking = p.id_booking
         JOIN meja_pc m ON m.id_meja = b.id_meja
         WHERE b.id_pengguna = :user_id
         ORDER BY p.waktu_pesan DESC, p.id_pesanan DESC
         LIMIT 10'
    );
    $stmtMyOrders->execute(['user_id' => $userId]);
    $ordersList = $stmtMyOrders->fetchAll();

    if (!empty($ordersList)) {
        $orderIds = array_map(
            static fn(array $r): int => (int) $r['id_pesanan'],
            $ordersList
        );
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $stmtDetails = $pdo->prepare(
            "SELECT id_pesanan, nama_menu, jumlah
             FROM detail_pesanan
             WHERE id_pesanan IN ($placeholders)
             ORDER BY id_detail ASC"
        );
        $stmtDetails->execute($orderIds);
        $detailsByOrder = [];
        foreach ($stmtDetails->fetchAll() as $detail) {
            $detailsByOrder[(int) $detail['id_pesanan']][] = $detail;
        }

        foreach ($ordersList as $orderRow) {
            $oid = (int) $orderRow['id_pesanan'];
            $orderRow['items'] = $detailsByOrder[$oid] ?? [];
            $myOrders[] = $orderRow;
        }
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
}

$defaultBooking = $activeBookings[0] ?? null;

$jsActiveBookings = [];
foreach ($activeBookings as $bk) {
    $jsActiveBookings[] = [
        'id' => (int) $bk['id_booking'],
    ];
}

$jsConfig = [
    'menus' => (object) $jsMenus,
    'activeBookings' => $jsActiveBookings,
];

require __DIR__ . '/fnb.xhtml';
