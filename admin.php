<?php
session_start();

// تسجيل الخروج من لوحة الإدارة والعودة إلى صفحة دخول الإدارة
if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'], $_SESSION['admin_number']);
    session_regenerate_id(true);
    session_write_close();
    header('Location: admin_login.php');
    exit;
}

// منع الدخول إلى شاشة الإدارة إلا بعد التأكد من تسجيل الدخول عبر admin_login.php
if (empty($_SESSION['admin_id'])) {
    session_write_close();
    header('Location: admin_login.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/config/db.php';

$propsUploadDir = __DIR__ . '/uploads/properties';
$usersUploadDir = __DIR__ . '/uploads/avatars';
if (!is_dir($propsUploadDir)) {
    mkdir($propsUploadDir, 0777, true);
}
if (!is_dir($usersUploadDir)) {
    mkdir($usersUploadDir, 0777, true);
}

$flash_success = '';
$flash_error   = '';

$allowed_views = ['items', 'add', 'approvals', 'transfers', 'users', 'edit_user', 'support'];
$active_view   = $_POST['active_view'] ?? ($_GET['view'] ?? 'items');
if (!in_array($active_view, $allowed_views, true)) {
    $active_view = 'items';
}

$edit_property = null;
if (isset($_GET['edit_property']) and (int)$_GET['edit_property'] > 0) {
    $stmtEditProp = $pdo->prepare('SELECT * FROM properties WHERE property_id = :pid LIMIT 1');
    $stmtEditProp->execute([':pid' => (int)$_GET['edit_property']]);
    $edit_property = $stmtEditProp->fetch() ?: null;
    if ($edit_property) {
        $active_view = 'add';
    }
}

$edit_supplier = null;
if (isset($_GET['edit_supplier']) and (int)$_GET['edit_supplier'] > 0) {
    $stmtEditSup = $pdo->prepare('SELECT * FROM suppliers WHERE supplier_id = :sid LIMIT 1');
    $stmtEditSup->execute([':sid' => (int)$_GET['edit_supplier']]);
    $edit_supplier = $stmtEditSup->fetch() ?: null;
    if ($edit_supplier) {
        $active_view = 'edit_user';
    }
}

function e(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_property') {
        $prop_id          = (int)($_POST['property_id'] ?? 0);
        $supplier_id      = (int)($_POST['supplier_id'] ?? 0);
        $title            = trim($_POST['title'] ?? '');
        $price            = (float)($_POST['price'] ?? 0);
        $admin_commission = round(max(0.0, (float)($_POST['admin_commission'] ?? 0)), 2);
        $listing_type     = ($_POST['listing_type'] ?? 'sale') === 'rent' ? 'rent' : 'sale';
        $location         = trim($_POST['location'] ?? '');
        $description      = trim($_POST['description'] ?? '');

        if ($title === '' or $location === '' or $price <= 0 or $supplier_id <= 0) {
            $flash_error = 'يرجى إدخال عنوان العقار، اختيار المشترك، الموقع، وسعر أكبر من الصفر.';
            $active_view = 'add';
        } else {
            $err = '';
            $uploadedImg = aqarati_upload_image($_FILES['property_image'] ?? [], $propsUploadDir, 'uploads/properties', 'prop', $err);
            if ($err !== '') {
                $flash_error = $err;
                $active_view = 'add';
            } elseif ($prop_id > 0) {
                $oldStmt = $pdo->prepare('SELECT image FROM properties WHERE property_id = :pid LIMIT 1');
                $oldStmt->execute([':pid' => $prop_id]);
                $oldRow   = $oldStmt->fetch();
                $finalImg = $uploadedImg ?? ($oldRow['image'] ?? null);

                $upd = $pdo->prepare('
                    UPDATE properties
                    SET supplier_id = :sid,
                        original_owner_id = COALESCE(original_owner_id, :sid_orig),
                        title = :title,
                        price = :price,
                        admin_commission = :comm,
                        listing_type = :ltype,
                        location = :loc,
                        description = :descr,
                        image = :img
                    WHERE property_id = :pid
                ');
                $upd->execute([
                    ':sid'      => $supplier_id,
                    ':sid_orig' => $supplier_id,
                    ':title'    => $title,
                    ':price'    => round($price, 2),
                    ':comm'     => $admin_commission,
                    ':ltype'    => $listing_type,
                    ':loc'      => $location,
                    ':descr'    => $description !== '' ? $description : null,
                    ':img'      => $finalImg,
                    ':pid'      => $prop_id,
                ]);
                $flash_success = 'تم تحديث العقار بنجاح.';
                $active_view   = 'items';
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO properties (supplier_id, original_owner_id, title, price, admin_commission, listing_type, location, description, image, approval_status, availability_status)
                    VALUES (:sid, :orig_sid, :title, :price, :comm, :listing_type, :location, :description, :image, 'approved', 'available')
                ");
                $ins->execute([
                    ':sid'          => $supplier_id,
                    ':orig_sid'     => $supplier_id,
                    ':title'        => $title,
                    ':price'        => round($price, 2),
                    ':comm'         => $admin_commission,
                    ':listing_type' => $listing_type,
                    ':location'     => $location,
                    ':description'  => $description !== '' ? $description : null,
                    ':image'        => $uploadedImg,
                ]);
                $flash_success = 'تمت إضافة العقار ونشره بنجاح.';
                $active_view   = 'items';
            }
        }
    }

    // موافقة الأدمن على نشر العنصر المعلق وتحديد العمولة
    if ($action === 'approve_listing') {
        $active_view = 'approvals';
        $propId = (int)($_POST['property_id'] ?? 0);
        $commissionVal = round((float)($_POST['admin_commission'] ?? 0), 2);

        if ($propId <= 0 || $commissionVal < 0) {
            $flash_error = 'يرجى إدخال قيمة عمولة صحيحة غير سالبة.';
        } else {
            $updListing = $pdo->prepare("
                UPDATE properties
                SET admin_commission = :comm,
                    approval_status = 'approved',
                    availability_status = 'available'
                WHERE property_id = :pid
                  AND availability_status != 'rented'
                  AND current_renter_id IS NULL
            ");
            $updListing->execute([
                ':comm' => $commissionVal,
                ':pid'  => $propId,
            ]);

            if ($updListing->rowCount() > 0) {
                $flash_success = 'تمت إضافة العمولة والموافقة على نشر العنصر ليظهر في شاشة العقارات.';
            } else {
                $flash_error = 'تعذر اعتماد العنصر (قد يكون مرتبطاً بعقد إيجار نشط).';
            }
        }
    }

    // موافقة الأدمن النهائية على التحويل المالي ونقل الملكية أو تفعيل الإيجار
    if ($action === 'approve_transfer') {
        $active_view = 'transfers';
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $overrideComm = isset($_POST['commission_amount']) && $_POST['commission_amount'] !== ''
            ? round((float)$_POST['commission_amount'], 2)
            : null;
        $rentalDaysInput = isset($_POST['rental_days']) && (int)$_POST['rental_days'] > 0
            ? min(3650, (int)$_POST['rental_days'])
            : 0;

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('
                SELECT b.booking_id, b.supplier_id AS buyer_id, b.property_id, b.transfer_amount, b.payment_status, b.rental_days,
                       p.supplier_id AS seller_id, p.original_owner_id, p.price AS seller_price, p.admin_commission, p.listing_type
                FROM bookings b
                INNER JOIN properties p ON b.property_id = p.property_id
                WHERE b.booking_id = :bid
                FOR UPDATE
            ');
            $stmt->execute([':bid' => $bookingId]);
            $row = $stmt->fetch();

            if (!$row) {
                throw new RuntimeException('الحجز غير موجود.');
            }
            if ($row['payment_status'] === 'approved') {
                throw new RuntimeException('تم اعتماد هذا التحويل مسبقاً.');
            }

            $transferAmount = (float)($row['transfer_amount'] ?? 0);
            if ($transferAmount <= 0) {
                throw new RuntimeException('لم يقم طالب الحجز بإرسال مبلغ التحويل بعد.');
            }

            $sellerPayout = round((float)$row['seller_price'], 2);
            $commissionAmount = $overrideComm !== null
                ? $overrideComm
                : round(max((float)$row['admin_commission'], $transferAmount - $sellerPayout), 2);

            if ($commissionAmount < 0 || $commissionAmount > $transferAmount) {
                throw new RuntimeException('قيمة ربح/عمولة الأدمن غير صالحة مقارنة بالمبلغ المحوّل.');
            }

            $buyerId = (int)$row['buyer_id'];
            $propertyId = (int)$row['property_id'];
            $isRent = (($row['listing_type'] ?? 'sale') === 'rent');

            if ($isRent) {
                $finalRentalDays = $rentalDaysInput > 0 ? $rentalDaysInput : max(1, (int)($row['rental_days'] ?? 30));
                $rentalEndDate = date('Y-m-d', strtotime('+' . $finalRentalDays . ' days'));
                $originalOwnerId = (int)($row['original_owner_id'] ?: $row['seller_id']);

                $updBooking = $pdo->prepare("
                    UPDATE bookings
                    SET commission_amount = :comm,
                        supplier_payout   = :payout,
                        rental_days       = :rdays,
                        rental_end_date   = :rend,
                        payment_status    = 'approved',
                        status            = 'confirmed',
                        verified_at       = NOW()
                    WHERE booking_id = :bid
                ");
                $updBooking->execute([
                    ':comm'   => $commissionAmount,
                    ':payout' => $sellerPayout,
                    ':rdays'  => $finalRentalDays,
                    ':rend'   => $rentalEndDate,
                    ':bid'    => $bookingId,
                ]);

                $updProp = $pdo->prepare("
                    UPDATE properties
                    SET supplier_id         = :orig_owner,
                        original_owner_id   = :orig_owner2,
                        current_renter_id   = :renter_id,
                        rental_end_date     = :rend,
                        availability_status = 'rented'
                    WHERE property_id = :pid
                ");
                $updProp->execute([
                    ':orig_owner'  => $originalOwnerId,
                    ':orig_owner2' => $originalOwnerId,
                    ':renter_id'   => $buyerId,
                    ':rend'        => $rentalEndDate,
                    ':pid'         => $propertyId,
                ]);

                $pdo->commit();
                $flash_success = 'تم اعتماد عقد الإيجار لمدة (' . $finalRentalDays . ' يوم) حتى ' . $rentalEndDate . '؛ العقار مقفل عن البيع وإعادة النشر وسيعود تلقائياً للمالك الأصلي بعد انتهاء المدة.';
            } else {
                $updBooking = $pdo->prepare("
                    UPDATE bookings
                    SET commission_amount = :comm,
                        supplier_payout   = :payout,
                        payment_status    = 'approved',
                        status            = 'confirmed',
                        verified_at       = NOW()
                    WHERE booking_id = :bid
                ");
                $updBooking->execute([
                    ':comm'   => $commissionAmount,
                    ':payout' => $sellerPayout,
                    ':bid'    => $bookingId,
                ]);

                $updProp = $pdo->prepare("
                    UPDATE properties
                    SET supplier_id         = :buyer_id,
                        original_owner_id   = :buyer_id2,
                        current_renter_id   = NULL,
                        rental_end_date     = NULL,
                        availability_status = 'sold'
                    WHERE property_id = :pid
                ");
                $updProp->execute([
                    ':buyer_id'  => $buyerId,
                    ':buyer_id2' => $buyerId,
                    ':pid'       => $propertyId,
                ]);

                $pdo->commit();
                $flash_success = 'تم اعتماد البيع بنجاح: مستحق البائع (' . number_format($sellerPayout, 2) . ')، ربح الأدمن (' . number_format($commissionAmount, 2) . ')، وتم نقل الملكية للمشتري.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $flash_error = $e->getMessage();
        }
    }

    // إنهاء الإيجار وإرجاع العقار للمالك الأصلي يدوياً
    if ($action === 'return_rented_property') {
        $active_view = 'items';
        $prop_id = (int)($_POST['property_id'] ?? 0);
        if ($prop_id > 0) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE bookings
                    SET status = 'completed'
                    WHERE property_id = :pid AND payment_status = 'approved' AND status = 'confirmed'
                ")->execute([':pid' => $prop_id]);

                $pdo->prepare("
                    UPDATE properties
                    SET supplier_id         = COALESCE(original_owner_id, supplier_id),
                        current_renter_id   = NULL,
                        rental_end_date     = NULL,
                        availability_status = 'available'
                    WHERE property_id = :pid
                ")->execute([':pid' => $prop_id]);

                $pdo->commit();
                $flash_success = 'تم إنهاء فترة الإيجار وإرجاع العقار للمالك الأصلي وإتاحته من جديد.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flash_error = 'تعذر إرجاع العقار.';
            }
        }
    }

    if ($action === 'delete_property') {
        $prop_id = (int)($_POST['property_id'] ?? 0);
        if ($prop_id > 0) {
            $del = $pdo->prepare('DELETE FROM properties WHERE property_id = :pid');
            $del->execute([':pid' => $prop_id]);
            $flash_success = 'تم حذف العقار بنجاح.';
        }
        $active_view = 'items';
    }

    if ($action === 'update_supplier') {
        $sid          = (int)($_POST['supplier_id'] ?? 0);
        $name         = trim($_POST['name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $number       = trim($_POST['number'] ?? '');
        $new_password = $_POST['new_password'] ?? '';

        if ($sid <= 0 or $name === '' or $email === '' or $number === '') {
            $flash_error = 'يرجى تعبئة الاسم والبريد الإلكتروني ورقم الهاتف.';
            $active_view = 'edit_user';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_error = 'صيغة البريد الإلكتروني غير صحيحة.';
            $active_view = 'edit_user';
        } else {
            $err = '';
            $uploadedAvatar = aqarati_upload_image($_FILES['user_image'] ?? [], $usersUploadDir, 'uploads/avatars', 'sup_' . $sid, $err);
            if ($err !== '') {
                $flash_error = $err;
                $active_view = 'edit_user';
            } else {
                $curStmt = $pdo->prepare('SELECT * FROM suppliers WHERE supplier_id = :sid LIMIT 1');
                $curStmt->execute([':sid' => $sid]);
                $curRow = $curStmt->fetch();
                $finalAvatar = $uploadedAvatar ?? ($curRow['image'] ?? null);

                if ($new_password !== '') {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $updSup = $pdo->prepare('UPDATE suppliers SET name = :name, email = :email, number = :num, password = :pass, image = :img WHERE supplier_id = :sid');
                    $updSup->execute([
                        ':name'  => $name,
                        ':email' => $email,
                        ':num'   => $number,
                        ':pass'  => $hashed,
                        ':img'   => $finalAvatar,
                        ':sid'   => $sid,
                    ]);
                } else {
                    $updSup = $pdo->prepare('UPDATE suppliers SET name = :name, email = :email, number = :num, image = :img WHERE supplier_id = :sid');
                    $updSup->execute([
                        ':name'  => $name,
                        ':email' => $email,
                        ':num'   => $number,
                        ':img'   => $finalAvatar,
                        ':sid'   => $sid,
                    ]);
                }
                $flash_success = 'تم تحديث بيانات المستخدم بنجاح.';
                $active_view   = 'users';
            }
        }
    }

    if ($action === 'delete_supplier') {
        $sid = (int)($_POST['supplier_id'] ?? 0);
        if ($sid > 0) {
            $delSup = $pdo->prepare('DELETE FROM suppliers WHERE supplier_id = :sid');
            $delSup->execute([':sid' => $sid]);
            $flash_success = 'تم حذف المستخدم بنجاح.';
        }
        $active_view = 'users';
    }

    if ($action === 'admin_support_reply') {
        $active_view = 'support';
        $targetSid   = (int)($_POST['supplier_id'] ?? 0);
        $replyBody   = trim($_POST['reply_body'] ?? '');

        if ($targetSid <= 0 or $replyBody === '') {
            $flash_error = 'يرجى اختيار مستخدم وكتابة نص الرد.';
        } else {
            $insReply = $pdo->prepare('
                INSERT INTO support_messages (supplier_id, sender_type, body)
                VALUES (:sid, "admin", :body)
            ');
            $insReply->execute([
                ':sid'  => $targetSid,
                ':body' => $replyBody,
            ]);
            header('Location: admin.php?view=support&supplier_id=' . $targetSid . '&replied=1');
            exit;
        }
    }
}

if (isset($_GET['replied']) and $_GET['replied'] === '1') {
    $active_view = 'support';
    $flash_success = 'تم إرسال رد الأدمن بنجاح.';
}

$properties_list = $pdo->query('
    SELECT p.*,
           s.name AS supplier_name,
           orig.name AS original_owner_name,
           renter.name AS renter_name
    FROM properties p
    LEFT JOIN suppliers s ON p.supplier_id = s.supplier_id
    LEFT JOIN suppliers orig ON COALESCE(p.original_owner_id, p.supplier_id) = orig.supplier_id
    LEFT JOIN suppliers renter ON p.current_renter_id = renter.supplier_id
    ORDER BY p.property_id DESC
')->fetchAll();

$pending_approvals = $pdo->query("
    SELECT p.*, s.name AS supplier_name
    FROM properties p
    LEFT JOIN suppliers s ON p.supplier_id = s.supplier_id
    WHERE p.approval_status = 'pending_approval'
      AND p.availability_status != 'rented'
      AND p.current_renter_id IS NULL
    ORDER BY p.property_id DESC
")->fetchAll();

$financial_transfers = $pdo->query('
    SELECT b.booking_id, b.property_id, b.supplier_id AS buyer_id, b.booking_date,
           b.rental_days, b.rental_end_date,
           b.transfer_amount, b.receipt_image, b.commission_amount, b.supplier_payout,
           b.payment_status, b.status,
           p.title AS property_title, p.price AS seller_price, p.admin_commission,
           p.listing_type,
           COALESCE(p.original_owner_id, p.supplier_id) AS current_owner_id,
           p.availability_status,
           buyer.name AS buyer_name,
           owner.name AS owner_name
    FROM bookings b
    INNER JOIN properties p ON b.property_id = p.property_id
    INNER JOIN suppliers buyer ON b.supplier_id = buyer.supplier_id
    LEFT JOIN suppliers owner ON COALESCE(p.original_owner_id, p.supplier_id) = owner.supplier_id
    ORDER BY b.booking_id DESC
')->fetchAll();

$suppliers_list = $pdo->query('SELECT * FROM suppliers ORDER BY supplier_id DESC')->fetchAll();

$support_users = $pdo->query("
    SELECT s.supplier_id, s.name, s.email, s.number, s.image,
           MAX(m.created_at) AS last_msg_time,
           (SELECT body FROM support_messages m2
            WHERE m2.supplier_id = s.supplier_id
            ORDER BY m2.created_at DESC, m2.message_id DESC LIMIT 1) AS last_msg_body
    FROM suppliers s
    INNER JOIN support_messages m ON s.supplier_id = m.supplier_id
    GROUP BY s.supplier_id, s.name, s.email, s.number, s.image
    ORDER BY last_msg_time DESC, s.supplier_id DESC
")->fetchAll();

$selected_support_sid = isset($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : 0;
if ($selected_support_sid <= 0 and !empty($support_users)) {
    $selected_support_sid = (int)$support_users[0]['supplier_id'];
}

$active_support_user = null;
if ($selected_support_sid > 0) {
    $supStmt = $pdo->prepare('SELECT supplier_id, name, email, number, image FROM suppliers WHERE supplier_id = :sid LIMIT 1');
    $supStmt->execute([':sid' => $selected_support_sid]);
    $active_support_user = $supStmt->fetch() ?: null;
}

$support_conversation = [];
if ($active_support_user) {
    $convStmt = $pdo->prepare('
        SELECT message_id, sender_type, body, created_at
        FROM support_messages
        WHERE supplier_id = :sid
        ORDER BY created_at ASC, message_id ASC
    ');
    $convStmt->execute([':sid' => (int)$active_support_user['supplier_id']]);
    $support_conversation = $convStmt->fetchAll();
}

$total_props     = count($properties_list);
$pending_count   = count($pending_approvals);
$transfers_count = count($financial_transfers);
$total_admin_profit = array_sum(array_map(fn($t) => ($t['payment_status'] === 'approved') ? (float)$t['commission_amount'] : 0.0, $financial_transfers));
$total_users     = count($suppliers_list);
$support_count   = count($support_users);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>الإدارة | عقاراتي</title>
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>

<header class="topbar">
  <a class="logo" href="index.php">🏠 عقاراتي</a>
  <nav class="toplinks">
    <a href="index.php">الرئيسية</a>
    <a href="properties.php">العقارات</a>
    <a href="account.php">حسابي</a>
    <a href="admin.php?logout=1">تسجيل الخروج</a>
  </nav>
</header>

<div class="layout">
  <aside class="sidebar">
    <div class="profile">
      <h1>لوحة الإدارة</h1>
      <div class="avatar">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c.5-4 3.5-6 8-6s7.5 2 8 6"/></svg>
      </div>
      <small><?= e($_SESSION['admin_name'] ?? 'aqarati_db') ?></small>
    </div>

    <div class="sidebar-label">الإدارة</div>
    <nav class="menu">
      <a href="admin.php?view=items" class="nav-btn <?= $active_view === 'items' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M3 10l9-7 9 7v10H3zM9 20v-7h6v7"/></svg>
        <span>عرض الأصناف / العقارات</span>
      </a>
      <a href="admin.php?view=approvals" class="nav-btn <?= $active_view === 'approvals' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M9 12l2 2 4-4M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z"/></svg>
        <span>اعتماد النشر والعمولة (<?= $pending_count ?>)</span>
      </a>
      <a href="admin.php?view=transfers" class="nav-btn <?= $active_view === 'transfers' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        <span>التفاصيل المالية والملكية (<?= $transfers_count ?>)</span>
      </a>
      <a href="admin.php?view=add" class="nav-btn <?= $active_view === 'add' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
        <span>إضافة عقار</span>
      </a>
      <a href="admin.php?view=users" class="nav-btn <?= ($active_view === 'users' or $active_view === 'edit_user') ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5"/></svg>
        <span>المستخدمون (<?= $total_users ?>)</span>
      </a>
      <a href="admin.php?view=support" class="nav-btn <?= $active_view === 'support' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        <span>الدعم التقني (<?= $support_count ?>)</span>
      </a>
    </nav>

    <div class="bottom">
      <div class="side-foot">نظام إدارة عقاراتي</div>
    </div>
  </aside>

  <main>
    <div class="heading">
      <div>
        <div class="eyebrow">عقاراتي / الإدارة</div>
        <h2 class="page-title">إدارة العقارات والتحويلات والإيجارات</h2>
        <p class="intro">اعتماد نشر العناصر، منع بيع العقارات المستأجرة، وإعادتها تلقائياً للمالك الأصلي عند انتهاء المدة.</p>
      </div>
      <div class="date" id="date"></div>
    </div>

    <div class="cards">
      <div class="stat">
        <span class="stat-label">إجمالي العقارات / الأصناف</span>
        <strong><?= $total_props ?></strong>
        <small>properties</small>
      </div>
      <div class="stat">
        <span class="stat-label">معلقة بانتظار النشر</span>
        <strong><?= $pending_count ?></strong>
        <small><a href="admin.php?view=approvals" style="text-decoration:underline;color:#1a3c5e">اعتماد النشر</a></small>
      </div>
      <div class="stat">
        <span class="stat-label">التحويلات والحجوزات</span>
        <strong><?= $transfers_count ?></strong>
        <small><a href="admin.php?view=transfers" style="text-decoration:underline;color:#1a3c5e">عرض التفاصيل المالية</a></small>
      </div>
      <div class="stat">
        <span class="stat-label">أرباح / عمولات الأدمن المعتمدة</span>
        <strong><?= number_format($total_admin_profit, 2) ?></strong>
        <small>commission_amount</small>
      </div>
    </div>

    <?php if ($flash_success !== ''): ?>
      <div class="alert alert-ok"><?= e($flash_success) ?></div>
    <?php endif; ?>
    <?php if ($flash_error !== ''): ?>
      <div class="alert alert-err"><?= e($flash_error) ?></div>
    <?php endif; ?>

    <?php if ($active_view === 'items'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>قائمة العقارات / الأصناف</h2>
            <p>بحث، فلترة، متابعة المالك الأصلي والمستأجر الحالي، تعديل، وحذف.</p>
          </div>
          <a class="pill" href="admin.php?view=add">+ إضافة عقار</a>
        </div>

        <div class="toolbar">
          <input id="search" type="search" placeholder="ابحث بالعنوان، الموقع، المالك، أو المستأجر...">
          <select id="filter" style="width:auto">
            <option value="">كل العروض</option>
            <option value="sale">للبيع (sale)</option>
            <option value="rent">للإيجار (rent)</option>
          </select>
        </div>

        <?php if (empty($properties_list)): ?>
          <div class="empty">لا توجد عقارات مسجلة حالياً.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>الصورة</th>
                  <th>العنوان</th>
                  <th>الموقع</th>
                  <th>العرض</th>
                  <th>سعر البائع</th>
                  <th>العمولة</th>
                  <th>التوفر / الإيجار</th>
                  <th>المالك الأصلي</th>
                  <th>المستأجر الحالي</th>
                  <th>الإجراءات</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($properties_list as $p): ?>
                  <?php
                    $pTitle = trim((string)($p['title'] ?? '')) !== '' ? $p['title'] : ('عقار #' . $p['property_id']);
                    $isRent = ($p['listing_type'] ?? '') === 'rent';
                    $isRentedNow = (($p['availability_status'] ?? '') === 'rented');
                  ?>
                  <tr class="prop-row"
                      data-search="<?= e(strtolower($pTitle . ' ' . ($p['location'] ?? '') . ' ' . ($p['original_owner_name'] ?? '') . ' ' . ($p['renter_name'] ?? ''))) ?>"
                      data-type="<?= e($p['listing_type'] ?? 'sale') ?>">
                    <td><?= (int)$p['property_id'] ?></td>
                    <td>
                      <?php if (!empty($p['image'])): ?>
                        <img class="thumb" src="<?= e($p['image']) ?>" alt="">
                      <?php else: ?>
                        <div class="thumb"></div>
                      <?php endif; ?>
                    </td>
                    <td><strong><?= e($pTitle) ?></strong></td>
                    <td><?= e($p['location'] ?? '') ?></td>
                    <td><span class="badge <?= $isRent ? 'badge-rent' : '' ?>"><?= $isRent ? 'للإيجار' : 'للبيع' ?></span></td>
                    <td><?= number_format((float)($p['price'] ?? 0), 2) ?></td>
                    <td><?= number_format((float)($p['admin_commission'] ?? 0), 2) ?></td>
                    <td>
                      <div><?= e((string)($p['availability_status'] ?? 'available')) ?></div>
                      <?php if ($isRentedNow && !empty($p['rental_end_date'])): ?>
                        <small style="color:#92400e;font-weight:700;">ينتهي: <?= e((string)$p['rental_end_date']) ?></small>
                      <?php endif; ?>
                    </td>
                    <td><?= e($p['original_owner_name'] ?? ('#' . ($p['supplier_id'] ?? ''))) ?></td>
                    <td><?= !empty($p['renter_name']) ? e((string)$p['renter_name']) : '—' ?></td>
                    <td>
                      <div class="row-actions">
                        <a class="btn-edit" href="admin.php?edit_property=<?= (int)$p['property_id'] ?>">تعديل</a>
                        <?php if ($isRentedNow): ?>
                          <form method="POST" style="display:inline" onsubmit="return confirm('إنهاء فترة الإيجار وإعادة العقار للمالك الأصلي الآن؟');">
                            <input type="hidden" name="action" value="return_rented_property">
                            <input type="hidden" name="property_id" value="<?= (int)$p['property_id'] ?>">
                            <button type="submit" class="btn-return">إرجاع للمالك</button>
                          </form>
                        <?php endif; ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('حذف هذا العقار؟');">
                          <input type="hidden" name="action" value="delete_property">
                          <input type="hidden" name="property_id" value="<?= (int)$p['property_id'] ?>">
                          <button type="submit" class="btn-del">حذف</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="empty" id="no-match" style="display:none">لا توجد نتائج مطابقة.</div>
        <?php endif; ?>
      </section>

    <?php elseif ($active_view === 'approvals'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>العناصر المعلقة بانتظار إضافة العمولة والموافقة على النشر</h2>
            <p>أي عنصر يضيفه المزود يظل معلقاً حتى تحدد العمولة وتوافق على نشره.</p>
          </div>
        </div>

        <?php if (empty($pending_approvals)): ?>
          <div class="empty">لا توجد عناصر معلقة بانتظار اعتماد النشر حالياً.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>العنصر</th>
                  <th>نوع العرض</th>
                  <th>المزود</th>
                  <th>سعر البائع</th>
                  <th>الموقع</th>
                  <th>العمولة والموافقة</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pending_approvals as $pp): ?>
                  <tr>
                    <td><?= (int)$pp['property_id'] ?></td>
                    <td><strong><?= e($pp['title'] ?? '') ?></strong></td>
                    <td><span class="badge <?= ($pp['listing_type'] ?? '') === 'rent' ? 'badge-rent' : '' ?>"><?= ($pp['listing_type'] ?? '') === 'rent' ? 'للإيجار' : 'للبيع' ?></span></td>
                    <td><?= e($pp['supplier_name'] ?? ('#' . ($pp['supplier_id'] ?? ''))) ?></td>
                    <td><?= number_format((float)($pp['price'] ?? 0), 2) ?></td>
                    <td><?= e($pp['location'] ?? '') ?></td>
                    <td>
                      <form method="POST" style="display:flex;gap:8px;align-items:center">
                        <input type="hidden" name="action" value="approve_listing">
                        <input type="hidden" name="active_view" value="approvals">
                        <input type="hidden" name="property_id" value="<?= (int)$pp['property_id'] ?>">
                        <input type="number" name="admin_commission" step="0.01" min="0"
                               value="<?= e((string)($pp['admin_commission'] ?? 0)) ?>"
                               placeholder="العمولة" style="width:120px" required>
                        <button type="submit" class="pill">موافقة ونشر</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($active_view === 'transfers'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>التفاصيل المالية، مراجعة الإيصالات، ونقل الملكية أو تفعيل الإيجار</h2>
            <p>في البيع: تُنقل الملكية للمشتري. في الإيجار: يُقفل العقار طوال المدة المحددة ويعود تلقائياً للمالك الأصلي.</p>
          </div>
        </div>

        <?php if (empty($financial_transfers)): ?>
          <div class="empty">لا توجد حجوزات أو تفاصيل مالية مسجلة حتى الآن.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>العنصر</th>
                  <th>النوع</th>
                  <th>الطالب</th>
                  <th>المالك الأصلي</th>
                  <th>السعر</th>
                  <th>المحوّل</th>
                  <th>الإيصال</th>
                  <th>الاعتماد</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($financial_transfers as $t): ?>
                  <?php
                    $suggestedProfit = max(0, round(((float)($t['transfer_amount'] ?? 0)) - ((float)($t['seller_price'] ?? 0)), 2));
                    $defaultProfit = ((float)($t['commission_amount'] ?? 0)) > 0 ? (float)$t['commission_amount'] : $suggestedProfit;
                    $isRentRow = (($t['listing_type'] ?? 'sale') === 'rent');
                  ?>
                  <tr>
                    <td><?= (int)$t['booking_id'] ?></td>
                    <td><strong><?= e($t['property_title'] ?? '') ?></strong></td>
                    <td><span class="badge <?= $isRentRow ? 'badge-rent' : '' ?>"><?= $isRentRow ? 'إيجار' : 'بيع' ?></span></td>
                    <td><?= e($t['buyer_name'] ?? '') ?> (#<?= (int)$t['buyer_id'] ?>)</td>
                    <td><?= e($t['owner_name'] ?? 'غير محدد') ?> (#<?= (int)$t['current_owner_id'] ?>)</td>
                    <td><?= number_format((float)($t['seller_price'] ?? 0), 2) ?></td>
                    <td><?= $t['transfer_amount'] !== null ? number_format((float)$t['transfer_amount'], 2) : '—' ?></td>
                    <td>
                      <?php if (!empty($t['receipt_image'])): ?>
                        <a href="<?= e($t['receipt_image']) ?>" target="_blank">
                          <img src="<?= e($t['receipt_image']) ?>" alt="إيصال التحويل" class="receipt-thumb">
                        </a>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (($t['payment_status'] ?? '') === 'approved'): ?>
                        <span class="badge <?= $isRentRow ? 'badge-rent' : 'badge-ok' ?>">
                          <?= $isRentRow ? ('مؤجر حتى ' . ($t['rental_end_date'] ?? '')) : 'معتمد ومنقول' ?>
                        </span>
                      <?php elseif ($t['transfer_amount'] !== null): ?>
                        <form method="POST" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                          <input type="hidden" name="action" value="approve_transfer">
                          <input type="hidden" name="active_view" value="transfers">
                          <input type="hidden" name="booking_id" value="<?= (int)$t['booking_id'] ?>">
                          <input type="number" name="commission_amount" step="0.01" min="0"
                                 max="<?= e((string)$t['transfer_amount']) ?>"
                                 value="<?= e((string)$defaultProfit) ?>"
                                 title="ربح الأدمن"
                                 style="width:95px" required>
                          <?php if ($isRentRow): ?>
                            <input type="number" name="rental_days" min="1" max="3650"
                                   value="<?= (int)($t['rental_days'] ?? 30) ?>"
                                   title="مدة الإيجار بالأيام"
                                   style="width:80px" required>
                          <?php endif; ?>
                          <button type="submit" class="pill"><?= $isRentRow ? 'تفعيل الإيجار' : 'اعتماد ونقل' ?></button>
                        </form>
                      <?php else: ?>
                        <span class="badge badge-pending">بانتظار التحويل</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($active_view === 'add'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2><?= $edit_property ? ('تعديل العقار #' . (int)$edit_property['property_id']) : 'إضافة عقار جديد' ?></h2>
            <p>أدخل بيانات العقار واحفظه في جدول properties.</p>
          </div>
        </div>

        <?php if (empty($suppliers_list)): ?>
          <div class="alert alert-err">لا يوجد مستخدمون في جدول suppliers حالياً.</div>
        <?php else: ?>
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save_property">
            <input type="hidden" name="active_view" value="add">
            <input type="hidden" name="property_id" value="<?= (int)($edit_property['property_id'] ?? 0) ?>">

            <div class="field-grid">
              <div class="field">
                <label class="lbl" for="title">عنوان العقار</label>
                <input id="title" name="title" type="text" required maxlength="150"
                       value="<?= e($edit_property['title'] ?? '') ?>" placeholder="مثال: شقة أو أرض سكنية">
              </div>

              <div class="field">
                <label class="lbl" for="supplier_id">المشترك المالك الأصلي (supplier)</label>
                <select id="supplier_id" name="supplier_id" required>
                  <?php foreach ($suppliers_list as $sup): ?>
                    <?php $selectedSup = (int)($edit_property['original_owner_id'] ?? $edit_property['supplier_id'] ?? ($suppliers_list[0]['supplier_id'] ?? 1)); ?>
                    <option value="<?= (int)$sup['supplier_id'] ?>" <?= $selectedSup === (int)$sup['supplier_id'] ? 'selected' : '' ?>>
                      #<?= (int)$sup['supplier_id'] ?> - <?= e($sup['name'] ?? '') ?> (<?= e($sup['email'] ?? '') ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="field">
                <label class="lbl" for="listing_type">نوع العرض</label>
                <select id="listing_type" name="listing_type">
                  <option value="sale" <?= (($edit_property['listing_type'] ?? 'sale') === 'sale') ? 'selected' : '' ?>>للبيع (sale)</option>
                  <option value="rent" <?= (($edit_property['listing_type'] ?? '') === 'rent') ? 'selected' : '' ?>>للإيجار (rent)</option>
                </select>
              </div>

              <div class="field">
                <label class="lbl" for="price">سعر البائع</label>
                <input id="price" name="price" type="number" step="0.01" min="0.01" required
                       value="<?= e(isset($edit_property['price']) ? (string)$edit_property['price'] : '') ?>" placeholder="0.00">
              </div>

              <div class="field">
                <label class="lbl" for="admin_commission">عمولة الأدمن</label>
                <input id="admin_commission" name="admin_commission" type="number" step="0.01" min="0"
                       value="<?= e(isset($edit_property['admin_commission']) ? (string)$edit_property['admin_commission'] : '0.00') ?>" placeholder="0.00">
              </div>

              <div class="field">
                <label class="lbl" for="location">الموقع</label>
                <input id="location" name="location" type="text" required maxlength="150"
                       value="<?= e($edit_property['location'] ?? '') ?>" placeholder="المدينة / المنطقة">
              </div>

              <div class="field">
                <label class="lbl" for="property_image">صورة العقار</label>
                <input id="property_image" name="property_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
              </div>

              <div class="field full">
                <label class="lbl" for="description">الوصف</label>
                <textarea id="description" name="description" placeholder="تفاصيل العقار..."><?= e($edit_property['description'] ?? '') ?></textarea>
              </div>
            </div>

            <div class="form-actions">
              <button class="pill" type="submit"><?= $edit_property ? 'حفظ التعديلات' : 'حفظ العقار' ?></button>
              <a class="pill muted-button" href="admin.php?view=items">رجوع للقائمة</a>
            </div>
          </form>
        <?php endif; ?>
      </section>

    <?php elseif ($active_view === 'users'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>المستخدمون المسجلون (suppliers)</h2>
            <p>عرض جميع المستخدمين في جدول suppliers مع إمكانية التعديل والحذف.</p>
          </div>
        </div>

        <div class="toolbar">
          <input id="user-search" type="search" placeholder="ابحث بالاسم، البريد الإلكتروني، أو رقم الهاتف...">
        </div>

        <?php if (empty($suppliers_list)): ?>
          <div class="empty">لا يوجد مستخدمون في جدول suppliers حالياً.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>الصورة</th>
                  <th>الاسم</th>
                  <th>البريد الإلكتروني</th>
                  <th>رقم الهاتف</th>
                  <th>الإجراءات</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($suppliers_list as $u): ?>
                  <tr class="user-row"
                      data-search="<?= e(strtolower(($u['name'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . ($u['number'] ?? ''))) ?>">
                    <td><?= (int)$u['supplier_id'] ?></td>
                    <td>
                      <?php if (!empty($u['image'])): ?>
                        <img class="user-thumb" src="<?= e($u['image']) ?>" alt="">
                      <?php else: ?>
                        <div class="user-thumb"></div>
                      <?php endif; ?>
                    </td>
                    <td><strong><?= e($u['name'] ?? '') ?></strong></td>
                    <td><?= e($u['email'] ?? '') ?></td>
                    <td><?= e((string)($u['number'] ?? '')) ?></td>
                    <td>
                      <div class="row-actions">
                        <a class="btn-edit" href="admin.php?edit_supplier=<?= (int)$u['supplier_id'] ?>">تعديل</a>
                        <form method="POST" style="display:inline" onsubmit="return confirm('هل أنت متأكد من حذف هذا المستخدم؟');">
                          <input type="hidden" name="action" value="delete_supplier">
                          <input type="hidden" name="supplier_id" value="<?= (int)$u['supplier_id'] ?>">
                          <button type="submit" class="btn-del">حذف</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="empty" id="user-no-match" style="display:none">لا يوجد مستخدم مطابق.</div>
        <?php endif; ?>
      </section>

    <?php elseif ($active_view === 'edit_user'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>تعديل بيانات المستخدم <?= $edit_supplier ? ('#' . (int)$edit_supplier['supplier_id']) : '' ?></h2>
            <p>تعديل بيانات المشترك في جدول suppliers.</p>
          </div>
        </div>

        <?php if ($edit_supplier): ?>
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="update_supplier">
            <input type="hidden" name="active_view" value="edit_user">
            <input type="hidden" name="supplier_id" value="<?= (int)$edit_supplier['supplier_id'] ?>">

            <div class="field-grid">
              <div class="field">
                <label class="lbl" for="sup_name">الاسم</label>
                <input id="sup_name" name="name" type="text" required maxlength="100"
                       value="<?= e($edit_supplier['name'] ?? '') ?>">
              </div>

              <div class="field">
                <label class="lbl" for="sup_email">البريد الإلكتروني</label>
                <input id="sup_email" name="email" type="email" required maxlength="100"
                       value="<?= e($edit_supplier['email'] ?? '') ?>">
              </div>

              <div class="field">
                <label class="lbl" for="sup_number">رقم الهاتف</label>
                <input id="sup_number" name="number" type="text" required
                       value="<?= e((string)($edit_supplier['number'] ?? '')) ?>">
              </div>

              <div class="field">
                <label class="lbl" for="sup_password">كلمة مرور جديدة (اختياري)</label>
                <input id="sup_password" name="new_password" type="password" placeholder="••••••••">
              </div>

              <div class="field full">
                <label class="lbl" for="user_image">صورة الحساب</label>
                <input id="user_image" name="user_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
              </div>
            </div>

            <div class="form-actions">
              <button class="pill" type="submit">حفظ التعديلات</button>
              <a class="pill muted-button" href="admin.php?view=users">رجوع للمستخدمين</a>
            </div>
          </form>
        <?php endif; ?>
      </section>

    <?php elseif ($active_view === 'support'): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>الدعم التقني — محادثات المستخدمين (suppliers)</h2>
            <p>اختر أي مستخدم لعرض شكواه وصورته الشخصية والرد عليه مباشرة.</p>
          </div>
        </div>

        <div class="support-grid">
          <aside class="support-users">
            <div class="support-users-head">
              <span>المستخدمون</span>
              <span><?= $support_count ?></span>
            </div>

            <div class="support-user-list">
              <?php if (empty($support_users)): ?>
                <div class="empty">لا توجد شكاوى أو رسائل من المستخدمين حتى الآن.</div>
              <?php else: ?>
                <?php foreach ($support_users as $su): ?>
                  <?php
                    $suId = (int)$su['supplier_id'];
                    $isSel = ($active_support_user and (int)$active_support_user['supplier_id'] === $suId);
                    $suInitial = mb_substr((string)($su['name'] ?? ''), 0, 1, 'UTF-8') ?: 'م';
                  ?>
                  <a href="admin.php?view=support&supplier_id=<?= $suId ?>" class="support-user-item <?= $isSel ? 'active' : '' ?>">
                    <div class="sup-avatar">
                      <?php if (!empty($su['image'])): ?>
                        <img src="<?= e($su['image']) ?>" alt="<?= e($su['name'] ?? '') ?>">
                      <?php else: ?>
                        <span><?= e($suInitial) ?></span>
                      <?php endif; ?>
                    </div>
                    <div class="sup-meta">
                      <div class="sup-name"><?= e($su['name'] ?? '') ?></div>
                      <div class="sup-last"><?= e((string)($su['last_msg_body'] ?? '')) ?></div>
                    </div>
                  </a>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </aside>

          <div class="support-chat">
            <?php if ($active_support_user): ?>
              <?php $actInitial = mb_substr((string)($active_support_user['name'] ?? ''), 0, 1, 'UTF-8') ?: 'م'; ?>
              <div class="support-chat-top">
                <div class="sup-avatar">
                  <?php if (!empty($active_support_user['image'])): ?>
                    <img src="<?= e($active_support_user['image']) ?>" alt="<?= e($active_support_user['name'] ?? '') ?>">
                  <?php else: ?>
                    <span><?= e($actInitial) ?></span>
                  <?php endif; ?>
                </div>
                <div>
                  <div class="title"><?= e($active_support_user['name'] ?? '') ?></div>
                  <div class="sub"><?= e((string)($active_support_user['email'] ?? '')) ?> • <?= e((string)($active_support_user['number'] ?? '')) ?></div>
                </div>
              </div>

              <div class="support-messages" id="adminSupportMessages">
                <?php foreach ($support_conversation as $cm): ?>
                  <?php $isSup = ($cm['sender_type'] === 'supplier'); ?>
                  <div class="chat-msg <?= $isSup ? 'supplier' : 'admin' ?>">
                    <div class="chat-bubble"><?= e($cm['body'] ?? '') ?></div>
                    <div class="chat-time">
                      <?= $isSup ? e($active_support_user['name'] ?? 'مستخدم') : 'الأدمن' ?> • <?= e($cm['created_at'] ?? '') ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>

              <form method="POST" class="support-reply">
                <input type="hidden" name="action" value="admin_support_reply">
                <input type="hidden" name="active_view" value="support">
                <input type="hidden" name="supplier_id" value="<?= (int)$active_support_user['supplier_id'] ?>">
                <textarea name="reply_body" required placeholder="اكتب رد الأدمن على <?= e($active_support_user['name'] ?? '') ?>..."></textarea>
                <button type="submit" class="pill">إرسال الرد</button>
              </form>
            <?php else: ?>
              <div class="empty" style="margin:auto">اختر مستخدماً من القائمة لعرض المحادثة والرد عليه.</div>
            <?php endif; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>
  </main>
</div>

<script src="assets/js/admin.js"></script>
</body>
</html>
<?php
$pdo = null;
?>
```[cite: 30]

هل نختبر دخول `admin_login.php` ثم الانتقال لـ `admin.php`، أم هناك صفحة أخرى تحتاج تعديلاً؟