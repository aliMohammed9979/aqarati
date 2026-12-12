<?php
/**
 * ملف الاتصال الموحد بقاعدة البيانات باستخدام PDO
 * وإدارة دوال دورة حياة الإيجار والحجوزات في نظام عقاراتي (aqarati_db)
 */

$db_host    = 'sql102.infinityfree.com';
$db_port    = '3306';
$db_name    = 'if0_43681504_aqar';
$db_user    = 'if0_43681504';
$db_pass    = 'ضع_كلمة_مرور_MySQL_هنا'; // أدخل كلمة مرور MySQL الظاهرة في لوحة InfinityFree
$db_charset = 'utf8mb4';

$dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";
$pdo_options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $pdo_options);
} catch (PDOException $e) {
    die('تعذر الاتصال بقاعدة البيانات if0_43681504_aqar: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

/**
 * ضمان وجود جدول الدعم التقني وأعمدة دورة حياة الإيجار والملكية الأصلية بأمان عبر PDO
 */
function ensure_rental_schema_pdo(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS support_messages (
            message_id INT AUTO_INCREMENT PRIMARY KEY,
            supplier_id INT NOT NULL,
            sender_type ENUM('supplier', 'admin') NOT NULL,
            body TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_supplier_created (supplier_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $colsProps = $pdo->query("SHOW COLUMNS FROM properties")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('approval_status', $colsProps, true)) {
        $pdo->exec("ALTER TABLE properties ADD COLUMN approval_status VARCHAR(25) NOT NULL DEFAULT 'approved' AFTER image");
    }
    if (!in_array('admin_commission', $colsProps, true)) {
        $pdo->exec("ALTER TABLE properties ADD COLUMN admin_commission DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER price");
    }
    if (!in_array('original_owner_id', $colsProps, true)) {
        $pdo->exec("ALTER TABLE properties ADD COLUMN original_owner_id INT(11) DEFAULT NULL AFTER supplier_id");
        $pdo->exec("UPDATE properties SET original_owner_id = supplier_id WHERE original_owner_id IS NULL");
    }
    if (!in_array('current_renter_id', $colsProps, true)) {
        $pdo->exec("ALTER TABLE properties ADD COLUMN current_renter_id INT(11) DEFAULT NULL AFTER original_owner_id");
    }
    if (!in_array('rental_end_date', $colsProps, true)) {
        $pdo->exec("ALTER TABLE properties ADD COLUMN rental_end_date DATE DEFAULT NULL AFTER current_renter_id");
    }

    $colsBookings = $pdo->query("SHOW COLUMNS FROM bookings")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('rental_days', $colsBookings, true)) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN rental_days INT(11) NOT NULL DEFAULT 30 AFTER booking_date");
    }
    if (!in_array('rental_end_date', $colsBookings, true)) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN rental_end_date DATE DEFAULT NULL AFTER rental_days");
    }
}

/**
 * فحص تلقائي للعقارات المؤجرة التي انتهت مدتها وإرجاعها للمالك الأصلي عبر PDO
 */
function release_expired_rentals_pdo(PDO $pdo): void {
    $pdo->exec("
        UPDATE bookings b
        INNER JOIN properties p ON b.property_id = p.property_id
        SET b.status = 'completed'
        WHERE p.listing_type = 'rent'
          AND p.availability_status = 'rented'
          AND p.rental_end_date IS NOT NULL
          AND p.rental_end_date <= CURDATE()
          AND b.payment_status = 'approved'
          AND b.status = 'confirmed'
    ");

    $pdo->exec("
        UPDATE properties
        SET supplier_id = COALESCE(original_owner_id, supplier_id),
            current_renter_id = NULL,
            rental_end_date = NULL,
            availability_status = 'available'
        WHERE listing_type = 'rent'
          AND availability_status = 'rented'
          AND rental_end_date IS NOT NULL
          AND rental_end_date <= CURDATE()
    ");
}

/**
 * إدراج حجز في جدول bookings بأمان عبر PDO دون تكرار أو حجز ذاتي
 */
function createBookingRecordPdo(PDO $pdo, int $supplierId, int $propertyId, int $rentalDays, string &$errorMsg): bool {
    if ($supplierId <= 0 || $propertyId <= 0) {
        $errorMsg = "بيانات الحجز غير مكتملة.";
        return false;
    }

    $propStmt = $pdo->prepare("
        SELECT property_id, supplier_id, original_owner_id, current_renter_id, rental_end_date, listing_type, approval_status, availability_status
        FROM properties
        WHERE property_id = :pid
        LIMIT 1
    ");
    $propStmt->execute([':pid' => $propertyId]);
    $propRow = $propStmt->fetch();

    if (!$propRow) {
        $errorMsg = "العقار أو الصنف المطلوب غير موجود.";
        return false;
    }

    if (
        ($propRow["approval_status"] ?? "approved") !== "approved"
        || ($propRow["availability_status"] ?? "available") !== "available"
        || !empty($propRow["current_renter_id"])
    ) {
        $errorMsg = "هذا العنصر مؤجر أو غير متاح للحجز حالياً.";
        return false;
    }

    $realOwnerId = (int)($propRow["original_owner_id"] ?: $propRow["supplier_id"]);
    if ($realOwnerId === $supplierId || (int)$propRow["supplier_id"] === $supplierId) {
        $errorMsg = "لا يمكنك حجز عقار أو صنف يخص حسابك.";
        return false;
    }

    $dupStmt = $pdo->prepare("
        SELECT booking_id FROM bookings
        WHERE supplier_id = :sid AND property_id = :pid AND status IN ('pending', 'confirmed')
        LIMIT 1
    ");
    $dupStmt->execute([
        ':sid' => $supplierId,
        ':pid' => $propertyId,
    ]);
    if ($dupStmt->fetch()) {
        return true;
    }

    $isRent = (($propRow["listing_type"] ?? "sale") === "rent");
    $daysToInsert = $isRent ? max(1, min(3650, $rentalDays)) : 0;

    try {
        $insStmt = $pdo->prepare("
            INSERT INTO bookings (supplier_id, property_id, booking_date, rental_days, status)
            VALUES (:sid, :pid, CURDATE(), :rdays, 'pending')
        ");
        return $insStmt->execute([
            ':sid'   => $supplierId,
            ':pid'   => $propertyId,
            ':rdays' => $daysToInsert,
        ]);
    } catch (PDOException $e) {
        $errorMsg = "حدث خطأ أثناء تسجيل الحجز: " . $e->getMessage();
        return false;
    }
}

/**
 * دالة موحدة لرفع الصور والتحقق من نوعها وحجمها بأمان
 */
function aqarati_upload_image(array $file, string $targetDir, string $webPrefix, string $prefix, string &$errorMsg): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = 'حدث خطأ أثناء رفع الصورة.';
        return null;
    }

    $maxBytes = 3 * 1024 * 1024; // 3MB
    if ($file['size'] > $maxBytes) {
        $errorMsg = 'حجم الصورة يتجاوز الحد المسموح (3 ميجابايت).';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!isset($allowedMimes[$mime])) {
        $errorMsg = 'صيغة الصورة غير مدعومة (المسموح: JPG, PNG, WEBP, GIF).';
        return null;
    }

    $ext = $allowedMimes[$mime];
    $filename = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $fullPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        $errorMsg = 'تعذر حفظ الصورة على الخادم.';
        return null;
    }

    return rtrim($webPrefix, '/') . '/' . $filename;
}

ensure_rental_schema_pdo($pdo);
release_expired_rentals_pdo($pdo);
