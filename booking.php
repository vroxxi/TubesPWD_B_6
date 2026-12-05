<?php
require_once __DIR__ . '/koneksi.php';

/* 1. Proteksi Halaman: wajib login terlebih dahulu */
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$successMsg = '';
$errorMsg = '';

if (isset($_SESSION['booking_success'])) {
    $successMsg = $_SESSION['booking_success'];
    unset($_SESSION['booking_success']);
}
if (isset($_SESSION['booking_error'])) {
    $errorMsg = $_SESSION['booking_error'];
    unset($_SESSION['booking_error']);
}

$bookingExpiryError = false;
try {
    $pdo->beginTransaction();

    $stmtFinishExpired = $pdo->prepare(
        "UPDATE booking
         SET status = 'selesai'
         WHERE status IN ('berlangsung', 'dipesan')
           AND waktu_selesai <= :now"
    );
    $stmtFinishExpired->execute(['now' => date('Y-m-d H:i:s')]);

    $pdo->exec(
        "UPDATE meja_pc
         SET status = 'tersedia'
         WHERE status = 'dipakai'
           AND NOT EXISTS (
               SELECT 1
               FROM booking
               WHERE booking.id_meja = meja_pc.id_meja
                 AND booking.status IN ('berlangsung', 'dipesan')
           )"
    );

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    $bookingExpiryError = true;
}

/* 2. Ambil Profil User yang sedang Login untuk Topbar */
$pengguna = null;
$photoSrc = 'assets/images/default-avatar.svg';
$hasCustomPhoto = false;
$userInitial = 'U';
$userRoleDisplay = 'Player';
$isAdmin = false;

try {
    $stmtUser = $pdo->prepare('SELECT nama_lengkap, username, role, foto FROM pengguna WHERE id_pengguna = :id LIMIT 1');
    $stmtUser->execute(['id' => $userId]);
    $pengguna = $stmtUser->fetch();
} catch (PDOException $e) {
    // Fallback jika kolom foto belum ditambahkan pada tabel pengguna
    try {
        $stmtUser = $pdo->prepare('SELECT nama_lengkap, username, role FROM pengguna WHERE id_pengguna = :id LIMIT 1');
        $stmtUser->execute(['id' => $userId]);
        $pengguna = $stmtUser->fetch();
    } catch (PDOException $e2) {
        error_log($e2->getMessage());
    }
}

if (!$pengguna) {
    unset($_SESSION['user_id']);
    header('Location: login.php', true, 303);
    exit;
}

$userRole = strtolower(trim((string) ($pengguna['role'] ?? 'pelanggan')));
$isAdmin = ($userRole === 'admin');
$userRoleDisplay = ($userRole === 'pelanggan' || $userRole === '') ? 'Player' : ucfirst($userRole);

$fotoDb = trim((string) ($pengguna['foto'] ?? ''));
if ($fotoDb !== '' && $fotoDb !== 'default' && $fotoDb !== 'default.png' && $fotoDb !== 'default-avatar.svg') {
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

/* 3. Handle perubahan dan pembatalan booking milik user */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(input('action'), ['update_booking', 'cancel_booking'], true)) {
    if (!csrf_valid()) {
        $_SESSION['booking_error'] = 'Token keamanan formulir tidak valid. Muat ulang halaman.';
        header('Location: booking.php', true, 303);
        exit;
    }

    $bookingId = (int) input('booking_id');
    if ($bookingId <= 0) {
        $_SESSION['booking_error'] = 'Booking yang dipilih tidak valid.';
        header('Location: booking.php', true, 303);
        exit;
    }

    $action = input('action');
    $newPcId = (int) input('pc_id');
    $tglBooking = trim(input('booking_date'));
    $jamMulai = (int) input('start_hour');
    $durasi = (int) input('duration');
    $isNight = input('is_night') === '1';

    if ($action === 'update_booking') {
        if (
            $newPcId <= 0
            || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tglBooking, $dateMatch)
            || !checkdate((int) $dateMatch[2], (int) $dateMatch[3], (int) $dateMatch[1])
            || $jamMulai < 0
            || $jamMulai > 23
            || !in_array($durasi, [1, 2, 3, 6], true)
            || ($isNight && $durasi !== 6)
        ) {
            $_SESSION['booking_error'] = 'Data perubahan booking tidak lengkap atau tidak valid.';
            header('Location: booking.php', true, 303);
            exit;
        }

        $startTs = strtotime(sprintf('%s %02d:00:00', $tglBooking, $jamMulai));
        if ($startTs === false || $startTs <= time()) {
            $_SESSION['booking_error'] = 'Waktu booking harus berada di masa depan.';
            header('Location: booking.php', true, 303);
            exit;
        }
        $waktuMulai = date('Y-m-d H:i:s', $startTs);
        $waktuSelesai = date('Y-m-d H:i:s', $startTs + ($durasi * 3600));
    }

    try {
        $hasTarifCol = false;
        if ($action === 'update_booking') {
            $bookingCols = $pdo->query('SHOW COLUMNS FROM booking')->fetchAll(PDO::FETCH_COLUMN);
            $hasTarifCol = in_array('tarif_per_jam', $bookingCols, true);
        }

        $pdo->beginTransaction();

        $stmtBooking = $pdo->prepare(
            'SELECT id_booking, id_meja, status, waktu_mulai
             FROM booking
             WHERE id_booking = :id_booking AND id_pengguna = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $stmtBooking->execute([
            'id_booking' => $bookingId,
            'user_id' => $userId,
        ]);
        $bookingRow = $stmtBooking->fetch();

        if (
            !$bookingRow
            || $bookingRow['status'] !== 'dipesan'
            || strtotime((string) $bookingRow['waktu_mulai']) <= time()
        ) {
            $pdo->rollBack();
            $_SESSION['booking_error'] = 'Booking tidak ditemukan atau sudah tidak dapat diubah.';
            header('Location: booking.php', true, 303);
            exit;
        }

        $oldPcId = (int) $bookingRow['id_meja'];
        if ($action === 'cancel_booking') {
            $stmtPc = $pdo->prepare('SELECT status FROM meja_pc WHERE id_meja = :id FOR UPDATE');
            $stmtPc->execute(['id' => $oldPcId]);
            $oldPc = $stmtPc->fetch();

            $stmtCancel = $pdo->prepare(
                "UPDATE booking SET status = 'dibatalkan'
                 WHERE id_booking = :id_booking AND id_pengguna = :user_id"
            );
            $stmtCancel->execute([
                'id_booking' => $bookingId,
                'user_id' => $userId,
            ]);

            if ($oldPc && $oldPc['status'] === 'dipakai') {
                $stmtActive = $pdo->prepare(
                    "SELECT COUNT(*) FROM booking
                     WHERE id_meja = :id_meja AND status IN ('berlangsung', 'dipesan')"
                );
                $stmtActive->execute(['id_meja' => $oldPcId]);
                if ((int) $stmtActive->fetchColumn() === 0) {
                    $stmtFreePc = $pdo->prepare("UPDATE meja_pc SET status = 'tersedia' WHERE id_meja = :id");
                    $stmtFreePc->execute(['id' => $oldPcId]);
                }
            }

            $pdo->commit();
            $_SESSION['booking_success'] = 'Booking berhasil dihapus.';
            header('Location: booking.php', true, 303);
            exit;
        }

        $pcIds = array_values(array_unique([$oldPcId, $newPcId]));
        sort($pcIds, SORT_NUMERIC);
        $placeholders = implode(', ', array_fill(0, count($pcIds), '?'));
        $stmtPcsLock = $pdo->prepare(
            "SELECT id_meja, nomor_meja, tarif_per_jam, status
             FROM meja_pc
             WHERE id_meja IN ($placeholders)
             ORDER BY id_meja
             FOR UPDATE"
        );
        $stmtPcsLock->execute($pcIds);
        $lockedPcs = [];
        foreach ($stmtPcsLock->fetchAll() as $lockedPc) {
            $lockedPcs[(int) $lockedPc['id_meja']] = $lockedPc;
        }

        $targetPc = $lockedPcs[$newPcId] ?? null;
        if (!$targetPc) {
            $pdo->rollBack();
            $_SESSION['booking_error'] = 'Unit PC yang dipilih tidak ditemukan.';
            header('Location: booking.php', true, 303);
            exit;
        }

        if ($newPcId !== $oldPcId) {
            $stmtActive = $pdo->prepare(
                "SELECT COUNT(*) FROM booking
                 WHERE id_meja = :id_meja
                   AND id_booking <> :id_booking
                   AND status IN ('berlangsung', 'dipesan')"
            );
            $stmtActive->execute([
                'id_meja' => $newPcId,
                'id_booking' => $bookingId,
            ]);
            if ($targetPc['status'] !== 'tersedia' || (int) $stmtActive->fetchColumn() > 0) {
                $pdo->rollBack();
                $_SESSION['booking_error'] = 'PC tersebut sudah tidak tersedia. Silakan pilih PC lain.';
                header('Location: booking.php', true, 303);
                exit;
            }
        } elseif ($targetPc['status'] === 'maintenance') {
            $pdo->rollBack();
            $_SESSION['booking_error'] = 'Booking tidak dapat diubah karena PC sedang dalam maintenance.';
            header('Location: booking.php', true, 303);
            exit;
        }

        $totalBiaya = ($isNight && $durasi === 6)
            ? 30000.0
            : ((float) $targetPc['tarif_per_jam'] * $durasi);
        if ($hasTarifCol) {
            $stmtUpdate = $pdo->prepare(
                'UPDATE booking
                 SET id_meja = :id_meja,
                     waktu_mulai = :mulai,
                     waktu_selesai = :selesai,
                     tarif_per_jam = :tarif,
                     total_biaya = :total
                 WHERE id_booking = :id_booking AND id_pengguna = :user_id'
            );
            $stmtUpdate->execute([
                'id_meja' => $newPcId,
                'mulai' => $waktuMulai,
                'selesai' => $waktuSelesai,
                'tarif' => $targetPc['tarif_per_jam'],
                'total' => $totalBiaya,
                'id_booking' => $bookingId,
                'user_id' => $userId,
            ]);
        } else {
            $stmtUpdate = $pdo->prepare(
                'UPDATE booking
                 SET id_meja = :id_meja,
                     waktu_mulai = :mulai,
                     waktu_selesai = :selesai,
                     total_biaya = :total
                 WHERE id_booking = :id_booking AND id_pengguna = :user_id'
            );
            $stmtUpdate->execute([
                'id_meja' => $newPcId,
                'mulai' => $waktuMulai,
                'selesai' => $waktuSelesai,
                'total' => $totalBiaya,
                'id_booking' => $bookingId,
                'user_id' => $userId,
            ]);
        }

        if ($newPcId !== $oldPcId) {
            $stmtSetPc = $pdo->prepare("UPDATE meja_pc SET status = 'dipakai' WHERE id_meja = :id");
            $stmtSetPc->execute(['id' => $newPcId]);

            $oldPc = $lockedPcs[$oldPcId] ?? null;
            if ($oldPc && $oldPc['status'] === 'dipakai') {
                $stmtOldActive = $pdo->prepare(
                    "SELECT COUNT(*) FROM booking
                     WHERE id_meja = :id_meja AND status IN ('berlangsung', 'dipesan')"
                );
                $stmtOldActive->execute(['id_meja' => $oldPcId]);
                if ((int) $stmtOldActive->fetchColumn() === 0) {
                    $stmtFreePc = $pdo->prepare("UPDATE meja_pc SET status = 'tersedia' WHERE id_meja = :id");
                    $stmtFreePc->execute(['id' => $oldPcId]);
                }
            }
        }

        $pdo->commit();
        $_SESSION['booking_success'] = 'Booking berhasil diperbarui.';
        header('Location: booking.php', true, 303);
        exit;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $_SESSION['booking_error'] = 'Terjadi kesalahan sistem saat memproses booking. Coba lagi.';
        header('Location: booking.php', true, 303);
        exit;
    }
}

/* 4. Handle POST: Konfirmasi Booking dari Member */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') === 'book_pc') {
    if (!csrf_valid()) {
        $_SESSION['booking_error'] = 'Token keamanan formulir tidak valid. Muat ulang halaman.';
        header('Location: booking.php', true, 303);
        exit;
    }

    $pcId = (int) input('pc_id');
    $tglBooking = trim(input('booking_date'));
    $jamMulai = (int) input('start_hour');
    $durasi = (int) input('duration');
    $isNight = (input('is_night') === '1');

    if (
        $pcId <= 0
        || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tglBooking, $dateMatch)
        || !checkdate((int) $dateMatch[2], (int) $dateMatch[3], (int) $dateMatch[1])
        || $jamMulai < 0
        || $jamMulai > 23
        || !in_array($durasi, [1, 2, 3, 6], true)
    ) {
        $_SESSION['booking_error'] = 'Data pemesanan tidak lengkap atau tidak valid.';
        header('Location: booking.php', true, 303);
        exit;
    }

    $waktuMulai = sprintf('%s %02d:00:00', $tglBooking, $jamMulai);
    $startTs = strtotime($waktuMulai);
    if ($startTs === false || $startTs <= time()) {
        $_SESSION['booking_error'] = 'Waktu booking harus berada di masa depan.';
        header('Location: booking.php', true, 303);
        exit;
    }
    $waktuSelesai = date('Y-m-d H:i:s', $startTs + ($durasi * 3600));

    try {
        // Cek kolom pada tabel booking sebelum memulai transaksi agar lock tetap singkat
        $bookingCols = $pdo->query('SHOW COLUMNS FROM booking')->fetchAll(PDO::FETCH_COLUMN);
        $hasKodeBooking = in_array('kode_booking', $bookingCols, true);
        $hasTarifCol = in_array('tarif_per_jam', $bookingCols, true);

        $pdo->beginTransaction();

        // Lock record PC untuk mencegah double booking bersamaan
        $stmtCheck = $pdo->prepare('SELECT id_meja, nomor_meja, tarif_per_jam, status FROM meja_pc WHERE id_meja = :id FOR UPDATE');
        $stmtCheck->execute(['id' => $pcId]);
        $pcData = $stmtCheck->fetch();

        if (!$pcData) {
            $pdo->rollBack();
            $_SESSION['booking_error'] = 'Unit PC tidak ditemukan.';
            header('Location: booking.php', true, 303);
            exit;
        }

        if ($pcData['status'] !== 'tersedia') {
            $pdo->rollBack();
            $_SESSION['booking_error'] = 'Maaf, ' . $pcData['nomor_meja'] . ' saat ini sudah tidak tersedia (' . $pcData['status'] . ').';
            header('Location: booking.php', true, 303);
            exit;
        }

        // Hitung total biaya di sisi server agar aman dari manipulasi client
        $tarifPc = (float) $pcData['tarif_per_jam'];
        $totalBiaya = ($isNight && $durasi === 6) ? 30000.0 : ($tarifPc * $durasi);

        // Generate kode booking unik
        $kodeBooking = 'BK-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        // 1. Simpan ke tabel booking
        if ($hasKodeBooking && $hasTarifCol) {
            $stmtBook = $pdo->prepare(
                "INSERT INTO booking (kode_booking, id_pengguna, id_meja, waktu_mulai, waktu_selesai, tarif_per_jam, total_biaya, status)
                 VALUES (:kode, :id_user, :id_meja, :mulai, :selesai, :tarif, :total, 'dipesan')"
            );
            $stmtBook->execute([
                'kode' => $kodeBooking,
                'id_user' => $userId,
                'id_meja' => $pcId,
                'mulai' => $waktuMulai,
                'selesai' => $waktuSelesai,
                'tarif' => $pcData['tarif_per_jam'],
                'total' => $totalBiaya
            ]);
        } else {
            $stmtBook = $pdo->prepare(
                "INSERT INTO booking (id_pengguna, id_meja, waktu_mulai, waktu_selesai, total_biaya, status)
                 VALUES (:id_user, :id_meja, :mulai, :selesai, :total, 'dipesan')"
            );
            $stmtBook->execute([
                'id_user' => $userId,
                'id_meja' => $pcId,
                'mulai' => $waktuMulai,
                'selesai' => $waktuSelesai,
                'total' => $totalBiaya
            ]);
        }

        // 2. Ubah status PC di tabel meja_pc menjadi 'dipakai'
        $stmtUpdPc = $pdo->prepare("UPDATE meja_pc SET status = 'dipakai' WHERE id_meja = :id");
        $stmtUpdPc->execute(['id' => $pcId]);

        $pdo->commit();

        $_SESSION['booking_success'] = 'Booking ' . $pcData['nomor_meja'] . ' berhasil dikonfirmasi! Kode Booking: ' . $kodeBooking;
        header('Location: booking.php', true, 303);
        exit;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $_SESSION['booking_error'] = 'Terjadi kesalahan sistem saat memproses booking. Coba lagi.';
        header('Location: booking.php', true, 303);
        exit;
    }
}

/* 4. Ambil Daftar Semua PC dari Database untuk Dirender ke Peta/Denah
 *    Diurutkan berdasarkan tipe/kategori (Reguler -> VIP -> VVIP), lalu nomor PC */
$computers = [];
try {
    $stmtPcs = $pdo->query(
        "SELECT id_meja, nomor_meja, kategori, tarif_per_jam, status
         FROM meja_pc
         ORDER BY FIELD(LOWER(TRIM(kategori)), 'reguler', 'vip', 'vvip'),
                  CAST(SUBSTRING_INDEX(nomor_meja, '-', -1) AS UNSIGNED) ASC,
                  nomor_meja ASC,
                  id_meja ASC"
    );
    $computers = $stmtPcs->fetchAll();
} catch (PDOException $e) {
    // Fallback jika tabel meja_pc belum memiliki kolom kategori (versi SQL lama)
    try {
        $stmtPcs = $pdo->query(
            "SELECT id_meja, nomor_meja, tarif_per_jam, status
             FROM meja_pc
             ORDER BY CAST(SUBSTRING_INDEX(nomor_meja, '-', -1) AS UNSIGNED) ASC,
                      nomor_meja ASC,
                      id_meja ASC"
        );
        $computers = $stmtPcs->fetchAll();
    } catch (PDOException $e2) {
        error_log($e2->getMessage());
    }
}

// Konversi data PC untuk JavaScript client-side
$jsPcs = [];
foreach ($computers as $pc) {
    // Normalisasi status ke format: available, booked, maintenance
    $statusNorm = 'available';
    if ($pc['status'] === 'dipakai' || $pc['status'] === 'booked') {
        $statusNorm = 'booked';
    } elseif ($pc['status'] === 'maintenance') {
        $statusNorm = 'maintenance';
    }

    // Tentukan kategori dari kolom DB atau fallback berdasarkan id_meja / tarif
    $idMeja = (int) $pc['id_meja'];
    $tarif = (float) $pc['tarif_per_jam'];
    if (isset($pc['kategori']) && trim((string) $pc['kategori']) !== '') {
        $katRaw = strtolower(trim((string) $pc['kategori']));
        $typeLabel = ($katRaw === 'vip') ? 'VIP' : (($katRaw === 'vvip') ? 'VVIP' : 'Reguler');
    } else {
        if ($tarif >= 16000 || $idMeja >= 9) {
            $typeLabel = 'VVIP';
        } elseif ($tarif >= 12000 || $idMeja >= 7) {
            $typeLabel = 'VIP';
        } else {
            $typeLabel = 'Reguler';
        }
    }

    $jsPcs[] = [
        'id' => $idMeja,
        'name' => (string) $pc['nomor_meja'],
        'type' => $typeLabel,
        'rate' => $tarif,
        'status' => $statusNorm
    ];
}

// Pastikan urutan akhir selalu berkelompok sesuai tipe: Reguler -> VIP -> VVIP, lalu nomor PC
$typeOrder = ['Reguler' => 1, 'VIP' => 2, 'VVIP' => 3];
usort($jsPcs, static function (array $a, array $b) use ($typeOrder): int {
    $rankA = $typeOrder[$a['type']] ?? 99;
    $rankB = $typeOrder[$b['type']] ?? 99;
    if ($rankA !== $rankB) {
        return $rankA <=> $rankB;
    }

    $numCompare = strnatcasecmp($a['name'], $b['name']);
    if ($numCompare !== 0) {
        return $numCompare;
    }

    return $a['id'] <=> $b['id'];
});

$todayDate = date('Y-m-d');

/* Booking milik user; booking yang dihapus tidak ditampilkan lagi */
$userBookings = [];
$bookingListError = false;
try {
    $stmtUserBookings = $pdo->prepare(
        "SELECT b.id_booking, b.id_meja, b.waktu_mulai, b.waktu_selesai,
                b.total_biaya, b.status, m.nomor_meja
         FROM booking b
         LEFT JOIN meja_pc m ON m.id_meja = b.id_meja
         WHERE b.id_pengguna = :user_id
           AND b.status <> 'dibatalkan'
         ORDER BY b.waktu_mulai DESC, b.id_booking DESC"
    );
    $stmtUserBookings->execute(['user_id' => $userId]);
    $userBookings = $stmtUserBookings->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $bookingListError = true;
}

require __DIR__ . '/booking.xhtml';
