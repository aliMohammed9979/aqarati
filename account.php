<?php
session_start();
require_once __DIR__ . '/config/db.php';

// التحقق من الجلسة (مع دعم تبديل تجريبي مؤقت عند عدم وجود جلسة عبر ?supplier_id=1 أو 2)
if (!isset($_SESSION['supplier_id'])) {
    if (isset($_GET['supplier_id']) && in_array((int)$_GET['supplier_id'], [1, 2, 3], true)) {
        $_SESSION['supplier_id'] = (int)$_GET['supplier_id'];
    } else {
        header('Location: login.php');
        exit;
    }
}

$supplier_id = (int)$_SESSION['supplier_id'];

// تأكد من وجود مجلدات رفع الصور
$avatarsDir    = __DIR__ . '/uploads/avatars';
$propertiesDir = __DIR__ . '/uploads/properties';
$receiptsDir   = __DIR__ . '/uploads/receipts';
if (!is_dir($avatarsDir)) {
    mkdir($avatarsDir, 0777, true);
}
if (!is_dir($propertiesDir)) {
    mkdir($propertiesDir, 0777, true);
}
if (!is_dir($receiptsDir)) {
    mkdir($receiptsDir, 0777, true);
}

$flash_success = '';
$flash_error   = '';

// القسم النشط افتراضياً: حجوزاتي
$active_tab = $_POST['active_tab'] ?? ($_GET['tab'] ?? 'my_bookings');
$allowed_tabs = ['my_bookings', 'add_property', 'my_properties', 'incoming_bookings', 'support'];
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'my_bookings';
}

// جلب بيانات المشترك من جدول suppliers عبر PDO
$stmt = $pdo->prepare('SELECT supplier_id, name, email, number, image, created_at FROM suppliers WHERE supplier_id = :sid LIMIT 1');
$stmt->execute([':sid' => $supplier_id]);
$supplier = $stmt->fetch();

if (!$supplier) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

// معالجة تسجيل الخروج الآمن المباشر
if (($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') || (($_GET['action'] ?? '') === 'logout')) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    header('Location: login.php?logged_out=1');
    exit;
}

// معالجة طلبات POST باستخدام PDO
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. تحديث الصورة الدائرية في suppliers.image
    if ($action === 'update_avatar') {
        $uploadErr = '';
        $newAvatarPath = aqarati_upload_image($_FILES['avatar_image'] ?? [], $avatarsDir, 'uploads/avatars', 'sup_' . $supplier_id, $uploadErr);
        if ($uploadErr !== '') {
            $flash_error = $uploadErr;
        } elseif ($newAvatarPath !== null) {
            if (!empty($supplier['image']) && str_starts_with($supplier['image'], 'uploads/avatars/')) {
                $oldFull = __DIR__ . '/' . $supplier['image'];
                if (is_file($oldFull)) {
                    @unlink($oldFull);
                }
            }

            $upd = $pdo->prepare('UPDATE suppliers SET image = :img WHERE supplier_id = :sid');
            $upd->execute([
                ':img' => $newAvatarPath,
                ':sid' => $supplier_id,
            ]);
            $supplier['image'] = $newAvatarPath;
            $flash_success = 'تم تحديث الصورة بنجاح.';
        } else {
            $flash_error = 'يرجى اختيار صورة أولاً.';
        }
    }

    // 2. إضافة عقار جديد في جدول properties
    if ($action === 'add_property') {
        $active_tab = 'add_property';
        $title = trim($_POST['title'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $listing_type = ($_POST['listing_type'] ?? 'sale') === 'rent' ? 'rent' : 'sale';
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($title === '' || $location === '' || $price <= 0) {
            $flash_error = 'يرجى إدخال عنوان العقار والموقع وسعر أكبر من الصفر.';
        } else {
            $uploadErr = '';
            $propImage = aqarati_upload_image($_FILES['property_image'] ?? [], $propertiesDir, 'uploads/properties', 'prop_' . $supplier_id, $uploadErr);

            if ($uploadErr !== '') {
                $flash_error = $uploadErr;
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO properties (supplier_id, original_owner_id, title, price, listing_type, location, description, image, approval_status, availability_status)
                    VALUES (:sid, :orig_sid, :title, :price, :listing_type, :location, :description, :image, 'pending_approval', 'pending_approval')
                ");
                $ins->execute([
                    ':sid'          => $supplier_id,
                    ':orig_sid'     => $supplier_id,
                    ':title'        => $title,
                    ':price'        => round($price, 2),
                    ':listing_type' => $listing_type,
                    ':location'     => $location,
                    ':description'  => $description !== '' ? $description : null,
                    ':image'        => $propImage,
                ]);
                $flash_success = 'تمت إضافة العقار وهو الآن معلق وغير مفعل بانتظار تحديد العمولة وموافقة الأدمن على النشر.';
                $active_tab = 'my_properties';
            }
        }
    }

    // 2B. طلب نشر عنصر مملوك للمشترك للبيع
    if ($action === 'list_purchased_for_sale') {
        $active_tab = 'my_properties';
        $prop_id = (int)($_POST['property_id'] ?? 0);
        $sale_price = (float)($_POST['sale_price'] ?? 0);

        $ownStmt = $pdo->prepare('
            SELECT property_id, supplier_id, original_owner_id, current_renter_id, rental_end_date, listing_type, approval_status, availability_status
            FROM properties
            WHERE property_id = :pid
            LIMIT 1
        ');
        $ownStmt->execute([':pid' => $prop_id]);
        $ownItem = $ownStmt->fetch();

        $isCurrentlyRented = (
            ($ownItem['availability_status'] ?? '') === 'rented'
            || (($ownItem['listing_type'] ?? '') === 'rent' && !empty($ownItem['current_renter_id']))
            || (!empty($ownItem['rental_end_date']) && $ownItem['rental_end_date'] > date('Y-m-d'))
        );

        if (!$ownItem || (int)$ownItem['supplier_id'] !== $supplier_id) {
            $flash_error = 'العنصر غير موجود أو لا يخص حسابك.';
        } elseif ($isCurrentlyRented || (int)($ownItem['current_renter_id'] ?? 0) === $supplier_id) {
            $flash_error = 'لا يمكن بيع أو إعادة نشر عقار مستأجر؛ العقار يعود تلقائياً للمالك الأصلي بعد انتهاء مدة الإيجار.';
        } elseif ((int)($ownItem['original_owner_id'] ?? $supplier_id) !== $supplier_id) {
            $flash_error = 'لا تملك حق التصرف بالبيع في هذا العقار لأنه يعود لمالكه الأصلي.';
        } elseif ($sale_price <= 0) {
            $flash_error = 'يرجى إدخال سعر بيع صحيح أكبر من الصفر.';
        } elseif (($ownItem['availability_status'] ?? '') === 'pending_transfer') {
            $flash_error = 'لا يمكن طرح العنصر للبيع حالياً لوجود تحويل مالي قيد المراجعة.';
        } else {
            $updSale = $pdo->prepare("
                UPDATE properties
                SET price = :price,
                    listing_type = 'sale',
                    approval_status = 'pending_approval',
                    availability_status = 'pending_approval'
                WHERE property_id = :pid AND supplier_id = :sid AND availability_status != 'rented' AND current_renter_id IS NULL
            ");
            $updSale->execute([
                ':price' => round($sale_price, 2),
                ':pid'   => $prop_id,
                ':sid'   => $supplier_id,
            ]);
            if ($updSale->rowCount() > 0) {
                $flash_success = 'تم إرسال طلب نشر العنصر للبيع؛ سيظهر في صفحة العقارات (properties) بعد موافقة الأدمن.';
            } else {
                $flash_error = 'تعذر طرح العقار للبيع لارتباطه بعقد إيجار نشط.';
            }
        }
    }

    // 3. حذف عقار خاص بالمشترك الحالي
    if ($action === 'delete_property') {
        $active_tab = 'my_properties';
        $prop_id = (int)($_POST['property_id'] ?? 0);

        $check = $pdo->prepare('SELECT property_id, image, availability_status, current_renter_id FROM properties WHERE property_id = :pid AND supplier_id = :sid LIMIT 1');
        $check->execute([':pid' => $prop_id, ':sid' => $supplier_id]);
        $targetProp = $check->fetch();

        if (!$targetProp) {
            $flash_error = 'تعذر حذف العقار.';
        } elseif (($targetProp['availability_status'] ?? '') === 'rented' || !empty($targetProp['current_renter_id'])) {
            $flash_error = 'لا يمكن حذف عقار مؤجر حالياً قبل انتهاء فترة الإيجار.';
        } else {
            if (!empty($targetProp['image']) && str_starts_with($targetProp['image'], 'uploads/properties/')) {
                $oldPropImg = __DIR__ . '/' . $targetProp['image'];
                if (is_file($oldPropImg)) {
                    @unlink($oldPropImg);
                }
            }
            $del = $pdo->prepare('DELETE FROM properties WHERE property_id = :pid AND supplier_id = :sid');
            $del->execute([':pid' => $prop_id, ':sid' => $supplier_id]);
            $flash_success = 'تم حذف العقار بنجاح.';
        }
    }

    // 4. تحديث حالة حجز وارد على عقار يملكه المشترك الحالي
    if ($action === 'update_incoming_status') {
        $active_tab = 'incoming_bookings';
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $new_status = $_POST['status'] ?? 'pending';
        $allowed_statuses = ['pending', 'confirmed', 'cancelled'];

        if (!in_array($new_status, $allowed_statuses, true)) {
            $flash_error = 'حالة الحجز غير صالحة.';
        } else {
            $chkInc = $pdo->prepare('
                SELECT b.booking_id, b.payment_status, b.transfer_amount
                FROM bookings b
                INNER JOIN properties p ON b.property_id = p.property_id
                WHERE b.booking_id = :bid AND COALESCE(p.original_owner_id, p.supplier_id) = :sid
                LIMIT 1
            ');
            $chkInc->execute([':bid' => $booking_id, ':sid' => $supplier_id]);
            $incRow = $chkInc->fetch();

            if (!$incRow) {
                $flash_error = 'تعذر العثور على الطلب.';
            } elseif ($new_status === 'confirmed' && ($incRow['payment_status'] ?? 'unpaid') !== 'approved') {
                $flash_error = 'لا يمكن تأكيد الصفقة أو تفعيلها إلا بعد اعتماد التحويل المالي وموافقة الأدمن.';
            } else {
                $updBooking = $pdo->prepare('
                    UPDATE bookings b
                    INNER JOIN properties p ON b.property_id = p.property_id
                    SET b.status = :status
                    WHERE b.booking_id = :bid AND COALESCE(p.original_owner_id, p.supplier_id) = :sid
                ');
                $updBooking->execute([
                    ':status' => $new_status,
                    ':bid'    => $booking_id,
                    ':sid'    => $supplier_id,
                ]);

                if ($new_status === 'cancelled' && ($incRow['payment_status'] ?? 'unpaid') !== 'approved') {
                    $pdo->prepare('
                        UPDATE properties p
                        INNER JOIN bookings b ON b.property_id = p.property_id
                        SET p.availability_status = "available"
                        WHERE b.booking_id = :bid AND p.approval_status = "approved"
                    ')->execute([':bid' => $booking_id]);
                }

                $flash_success = 'تم تحديث حالة الطلب بنجاح.';
            }
        }
    }

    // 5. إلغاء حجز قام به المشترك الحالي
    if ($action === 'cancel_my_booking') {
        $active_tab = 'my_bookings';
        $booking_id = (int)($_POST['booking_id'] ?? 0);

        $cancelStmt = $pdo->prepare('
            UPDATE bookings
            SET status = "cancelled"
            WHERE booking_id = :bid AND supplier_id = :sid AND status != "cancelled" AND payment_status != "approved"
        ');
        $cancelStmt->execute([
            ':bid' => $booking_id,
            ':sid' => $supplier_id,
        ]);

        if ($cancelStmt->rowCount() > 0) {
            $pdo->prepare('
                UPDATE properties p
                INNER JOIN bookings b ON b.property_id = p.property_id
                SET p.availability_status = "available"
                WHERE b.booking_id = :bid AND p.approval_status = "approved" AND p.availability_status = "pending_transfer"
            ')->execute([':bid' => $booking_id]);
            $flash_success = 'تم إلغاء الحجز بنجاح.';
        } else {
            $flash_error = 'تعذر إلغاء الحجز.';
        }
    }

    // 6. إرسال مبلغ التحويل وصورة الإيصال ومدة الإيجار
    if ($action === 'submit_transfer') {
        $active_tab = 'my_bookings';
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $amount = (float)($_POST['transfer_amount'] ?? 0);
        $rental_days = max(1, min(3650, (int)($_POST['rental_days'] ?? 30)));

        if ($booking_id <= 0 || $amount <= 0) {
            $flash_error = 'يرجى إدخال مبلغ تحويل صحيح أكبر من الصفر.';
        } else {
            $chkBooking = $pdo->prepare('
                SELECT b.booking_id, b.property_id, b.receipt_image, b.payment_status, p.listing_type
                FROM bookings b
                INNER JOIN properties p ON b.property_id = p.property_id
                WHERE b.booking_id = :bid AND b.supplier_id = :sid
                LIMIT 1
            ');
            $chkBooking->execute([':bid' => $booking_id, ':sid' => $supplier_id]);
            $currentBooking = $chkBooking->fetch();

            if (!$currentBooking) {
                $flash_error = 'الحجز غير موجود أو لا يخص حسابك.';
            } elseif (($currentBooking['payment_status'] ?? 'unpaid') === 'approved') {
                $flash_error = 'تم اعتماد هذا التحويل مسبقاً.';
            } else {
                $uploadErr = '';
                $receiptPath = aqarati_upload_image(
                    $_FILES['receipt_image'] ?? [],
                    $receiptsDir,
                    'uploads/receipts',
                    'rec_' . $supplier_id,
                    $uploadErr
                );

                if ($uploadErr !== '') {
                    $flash_error = $uploadErr;
                } elseif ($receiptPath === null) {
                    $flash_error = 'يرجى إرفاق صورة التحويل المالي.';
                } else {
                    if (!empty($currentBooking['receipt_image']) && str_starts_with($currentBooking['receipt_image'], 'uploads/receipts/')) {
                        $oldReceipt = __DIR__ . '/' . $currentBooking['receipt_image'];
                        if (is_file($oldReceipt)) {
                            @unlink($oldReceipt);
                        }
                    }

                    $isRentBooking = (($currentBooking['listing_type'] ?? 'sale') === 'rent');
                    $daysToSave = $isRentBooking ? $rental_days : 0;

                    $pdo->beginTransaction();
                    try {
                        $updTransfer = $pdo->prepare('
                            UPDATE bookings
                            SET transfer_amount = :amt,
                                receipt_image = :rec,
                                rental_days = :rdays,
                                payment_status = "pending_review"
                            WHERE booking_id = :bid AND supplier_id = :sid
                        ');
                        $updTransfer->execute([
                            ':amt'   => round($amount, 2),
                            ':rec'   => $receiptPath,
                            ':rdays' => $daysToSave,
                            ':bid'   => $booking_id,
                            ':sid'   => $supplier_id,
                        ]);

                        $freezeProp = $pdo->prepare('
                            UPDATE properties
                            SET availability_status = "pending_transfer"
                            WHERE property_id = :pid
                        ');
                        $freezeProp->execute([':pid' => (int)$currentBooking['property_id']]);

                        $pdo->commit();
                        $flash_success = 'تم إرسال التحويل للمالية؛ العنصر الآن غير مفعل ومعلق لحين مراجعة وسماح الأدمن.';
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $flash_error = 'تعذر حفظ بيانات التحويل.';
                    }
                }
            }
        }
    }

    // 7. إرسال شكوى أو رسالة دعم تقني من المزود إلى الأدمن
    if ($action === 'send_support_message') {
        $active_tab = 'support';
        $msgBody = trim($_POST['message_body'] ?? '');

        if ($msgBody === '') {
            $flash_error = 'يرجى كتابة نص الشكوى أو الرسالة قبل الإرسال.';
        } else {
            $insMsg = $pdo->prepare('
                INSERT INTO support_messages (supplier_id, sender_type, body)
                VALUES (:sid, "supplier", :body)
            ');
            $insMsg->execute([
                ':sid'  => $supplier_id,
                ':body' => $msgBody,
            ]);
            header('Location: account.php?tab=support&sent=1');
            exit;
        }
    }
}

if (isset($_GET['sent']) && $_GET['sent'] === '1') {
    $active_tab = 'support';
    $flash_success = 'تم إرسال رسالتك إلى الدعم التقني.';
}

if (isset($_GET['booked']) && $_GET['booked'] === '1') {
    $active_tab = 'my_bookings';
    $flash_success = 'تم تسجيل الحجز بنجاح، يمكنك الآن إدخال مبلغ التحويل وإرفاق صورة الإيصال.';
}

// جلب حجوزات المشترك الحالي عبر PDO
$myBookingsStmt = $pdo->prepare('
    SELECT b.booking_id, b.property_id, b.booking_date, b.rental_days, b.rental_end_date AS booking_end_date,
           b.transfer_amount, b.receipt_image,
           b.commission_amount, b.supplier_payout, b.payment_status, b.status, b.created_at,
           p.title, p.price, p.listing_type, p.location, p.description, p.image,
           p.supplier_id AS current_owner_id, p.original_owner_id, p.current_renter_id,
           p.rental_end_date AS prop_end_date, p.availability_status
    FROM bookings b
    INNER JOIN properties p ON b.property_id = p.property_id
    WHERE b.supplier_id = :sid
      AND NOT (
          p.listing_type = "sale"
          AND b.payment_status = "approved"
          AND (
              p.supplier_id != :sid_owner
              OR EXISTS (
                  SELECT 1
                  FROM bookings b2
                  WHERE b2.property_id = b.property_id
                    AND b2.payment_status = "approved"
                    AND b2.supplier_id != :sid_buyer
                    AND (
                        b2.booking_id > b.booking_id
                        OR b2.created_at > b.created_at
                    )
              )
          )
      )
    ORDER BY b.created_at DESC, b.booking_id DESC
');
$myBookingsStmt->execute([
    ':sid'       => $supplier_id,
    ':sid_owner' => $supplier_id,
    ':sid_buyer' => $supplier_id,
]);
$my_bookings = $myBookingsStmt->fetchAll();

// جلب العقارات / الأصناف المملوكة أصلاً للمشترك الحالي فقط
$myPropsStmt = $pdo->prepare('
    SELECT p.property_id, p.title, p.price, p.listing_type, p.location, p.description, p.image,
           p.approval_status, p.availability_status, p.original_owner_id, p.current_renter_id, p.rental_end_date, p.created_at,
           renter.name AS renter_name
    FROM properties p
    LEFT JOIN suppliers renter ON p.current_renter_id = renter.supplier_id
    WHERE COALESCE(p.original_owner_id, p.supplier_id) = :sid
    ORDER BY p.created_at DESC, p.property_id DESC
');
$myPropsStmt->execute([':sid' => $supplier_id]);
$my_properties = $myPropsStmt->fetchAll();

// جلب الطلبات الواردة على عقارات يملكها المشترك أصلاً
$incomingStmt = $pdo->prepare('
    SELECT b.booking_id, b.booking_date, b.rental_days, b.rental_end_date, b.transfer_amount, b.receipt_image,
           b.commission_amount, b.supplier_payout, b.payment_status, b.status, b.created_at,
           p.title AS property_title, p.price, p.listing_type, p.location, p.availability_status,
           s_buyer.number AS buyer_phone
    FROM bookings b
    INNER JOIN properties p ON b.property_id = p.property_id
    INNER JOIN suppliers s_buyer ON b.supplier_id = s_buyer.supplier_id
    WHERE COALESCE(p.original_owner_id, p.supplier_id) = :sid AND b.supplier_id != :sid2
    ORDER BY b.created_at DESC, b.booking_id DESC
');
$incomingStmt->execute([':sid' => $supplier_id, ':sid2' => $supplier_id]);
$incoming_bookings = $incomingStmt->fetchAll();

// جلب رسائل المحادثة بين هذا المزود والأدمن
$chatStmt = $pdo->prepare('
    SELECT message_id, sender_type, body, created_at
    FROM support_messages
    WHERE supplier_id = :sid
    ORDER BY created_at ASC, message_id ASC
');
$chatStmt->execute([':sid' => $supplier_id]);
$support_chat = $chatStmt->fetchAll();

function e(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

function listing_type_label(string $type): string {
    return $type === 'rent' ? 'للإيجار' : 'للبيع';
}

function status_badge(string $status): array {
    return match ($status) {
        'confirmed' => ['مؤكد ونشط', 'badge-confirmed'],
        'completed' => ['منتهي المدة', 'badge-sale'],
        'cancelled' => ['ملغي', 'badge-cancelled'],
        default     => ['قيد الانتظار', 'badge-pending'],
    };
}

function payment_status_label(string $pStatus, string $listingType = 'sale'): array {
    if ($pStatus === 'approved') {
        return $listingType === 'rent'
            ? ['عقد إيجار معتمد (غير قابل للبيع)', 'badge-rent']
            : ['معتمد ومنقول الملكية', 'badge-confirmed'];
    }
    return match ($pStatus) {
        'pending_review' => ['غير مفعل — بانتظار سماح الأدمن', 'badge-pending'],
        default          => ['لم يُرسل تحويل بعد', 'badge-sale'],
    };
}

function incoming_admin_status_badge(string $pStatus, string $bookingStatus = 'pending'): array {
    if ($pStatus === 'approved' || $bookingStatus === 'confirmed') {
        return ['تم الاعتماد من قبل المشرف', 'badge-confirmed'];
    }
    return ['قيد انتظار المشرف', 'badge-pending'];
}

function item_activation_label(string $approval, string $avail, ?string $endDate = null): array {
    if ($approval !== 'approved') {
        return ['غير مفعل — بانتظار موافقة الأدمن للنشر', 'badge-pending'];
    }
    if ($avail === 'rented') {
        $until = $endDate ? (' حتى ' . $endDate) : '';
        return ['مؤجر حالياً (يعود تلقائياً بعد انتهاء المدة' . $until . ')', 'badge-rent'];
    }
    return match ($avail) {
        'pending_transfer' => ['غير مفعل — قيد مراجعة المالية', 'badge-pending'],
        'sold'             => ['مباع ومنقول الملكية', 'badge-confirmed'],
        default            => ['مفعل ومتاح', 'badge-sale'],
    };
}

$avatarUrl = (!empty($supplier['image'])) ? $supplier['image'] : '';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الحساب - عقاراتي</title>
    <link rel="stylesheet" href="assets/css/account.css">
</head>
<body>

<header class="top-navbar">
    <div class="nav-inner">
        <a href="index.php" class="brand">عقار<span class="accent">اتي</span></a>
        <nav class="nav-links">
            <a href="index.php" class="nav-link">الرئيسية</a>
            <a href="properties.php" class="nav-link">تصفح العقارات والحجز</a>
            <a href="properties.php?listing_type=sale" class="nav-link">عقارات للبيع</a>
            <a href="properties.php?listing_type=rent" class="nav-link">عقارات للإيجار</a>
            <form method="POST" action="account.php" style="display:inline;" onsubmit="return confirm('هل تريد تسجيل الخروج؟');">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="nav-link logout">تسجيل الخروج</button>
            </form>
        </nav>
    </div>
</header>

<main class="page-container">

    <section class="account-header-card">
        <div class="avatar-zone">
            <div class="avatar-circle">
                <?php if ($avatarUrl !== ''): ?>
                    <img id="avatarPreview" src="<?= e($avatarUrl) ?>" alt="">
                <?php else: ?>
                    <svg id="avatarIcon" class="avatar-placeholder-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                    </svg>
                <?php endif; ?>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="update_avatar">
                <input type="hidden" name="active_tab" value="<?= e($active_tab) ?>">
                <div class="avatar-upload-controls">
                    <label for="avatarFileInput" class="file-label" id="avatarFileLabel">اختيار صورة</label>
                    <input type="file" name="avatar_image" id="avatarFileInput" class="hidden-file" accept="image/jpeg,image/png,image/webp,image/gif">
                    <button type="submit" class="btn-gold">حفظ الصورة</button>
                </div>
            </form>
        </div>

        <div class="quick-stats">
            <div class="stat-pill">
                <span class="num"><?= count($my_bookings) ?></span>
                <span class="lbl">حجوزاتي</span>
            </div>
            <div class="stat-pill">
                <span class="num"><?= count($my_properties) ?></span>
                <span class="lbl">عقاراتي</span>
            </div>
            <div class="stat-pill">
                <span class="num"><?= count($incoming_bookings) ?></span>
                <span class="lbl">طلبات واردة</span>
            </div>
            <div class="stat-pill">
                <span class="num"><?= count($support_chat) ?></span>
                <span class="lbl">رسائل الدعم</span>
            </div>
        </div>
    </section>

    <div class="switcher-bar" role="tablist">
        <button type="button" class="tab-btn <?= $active_tab === 'my_bookings' ? 'active' : '' ?>" data-target="panel-my_bookings">
            <span>حجوزاتي</span>
            <span class="count-chip"><?= count($my_bookings) ?></span>
        </button>

        <button type="button" class="tab-btn <?= $active_tab === 'add_property' ? 'active' : '' ?>" data-target="panel-add_property">
            <span>إضافة عقار</span>
        </button>

        <button type="button" class="tab-btn <?= $active_tab === 'my_properties' ? 'active' : '' ?>" data-target="panel-my_properties">
            <span>أصنافي / عقاراتي</span>
            <span class="count-chip"><?= count($my_properties) ?></span>
        </button>

        <button type="button" class="tab-btn <?= $active_tab === 'incoming_bookings' ? 'active' : '' ?>" data-target="panel-incoming_bookings">
            <span>الطلبات الواردة</span>
            <span class="count-chip"><?= count($incoming_bookings) ?></span>
        </button>

        <button type="button" class="tab-btn <?= $active_tab === 'support' ? 'active' : '' ?>" data-target="panel-support">
            <span>الدعم التقني</span>
            <span class="count-chip"><?= count($support_chat) ?></span>
        </button>
    </div>

    <?php if ($flash_success !== ''): ?>
        <div class="alert alert-success"><?= e($flash_success) ?></div>
    <?php endif; ?>

    <?php if ($flash_error !== ''): ?>
        <div class="alert alert-error"><?= e($flash_error) ?></div>
    <?php endif; ?>

    <!-- القسم 1: حجوزاتي -->
    <section id="panel-my_bookings" class="section-panel <?= $active_tab === 'my_bookings' ? 'active' : '' ?>">
        <div class="section-title">
            <span>العناصر التي قمت بحجزها (شراء أو إيجار)</span>
            <a href="properties.php" class="btn-gold">حجز عنصر جديد</a>
        </div>

        <?php if (empty($my_bookings)): ?>
            <div class="empty-state">
                <p>لا توجد حجوزات مسجلة على حسابك حتى الآن.</p>
                <a href="properties.php" class="btn-navy">استعراض العقارات المتاحة</a>
            </div>
        <?php else: ?>
            <div class="items-grid">
                <?php foreach ($my_bookings as $b): ?>
                    <?php
                        $propTitle = trim((string)$b['title']) !== '' ? $b['title'] : ('عقار #' . $b['property_id']);
                        $lType = (string)($b['listing_type'] ?? 'sale');
                        [$stLabel, $stClass] = status_badge((string)$b['status']);
                        $payStatus = (string)($b['payment_status'] ?? 'unpaid');
                        [$payLabel, $payClass] = payment_status_label($payStatus, $lType);
                        $endDateDisplay = $b['booking_end_date'] ?? ($b['prop_end_date'] ?? null);
                    ?>
                    <article class="item-card">
                        <div class="item-media">
                            <span class="booking-id-pill">#<?= (int)$b['booking_id'] ?></span>
                            <?php if (!empty($b['image'])): ?>
                                <img src="<?= e($b['image']) ?>" alt="<?= e($propTitle) ?>">
                            <?php else: ?>
                                <div class="item-media-placeholder">بدون صورة</div>
                            <?php endif; ?>
                        </div>

                        <div class="item-body">
                            <div class="item-badges">
                                <span class="badge <?= $lType === 'rent' ? 'badge-rent' : 'badge-sale' ?>">
                                    <?= e(listing_type_label($lType)) ?>
                                </span>
                                <span class="badge <?= e($stClass) ?>"><?= e($stLabel) ?></span>
                                <span class="badge <?= e($payClass) ?>"><?= e($payLabel) ?></span>
                            </div>

                            <h3 class="item-heading"><?= e($propTitle) ?></h3>
                            <p class="item-location"><?= e($b['location']) ?></p>

                            <div class="item-price">
                                السعر: <?= number_format((float)$b['price'], 2) ?>
                            </div>

                            <?php if ($payStatus === 'approved' && $lType === 'rent'): ?>
                                <div class="rent-lock-summary">
                                    <span>المبلغ المحوّل: <?= number_format((float)$b['transfer_amount'], 2) ?></span>
                                    <span>مدة الإيجار: <?= (int)($b['rental_days'] ?? 30) ?> يوم</span>
                                    <?php if (!empty($endDateDisplay)): ?>
                                        <span>تاريخ انتهاء الإيجار: <?= e((string)$endDateDisplay) ?></span>
                                    <?php endif; ?>
                                    <span>هذا العقار مستأجر لك لفترة محددة فقط؛ لا يمكن بيعه أو إعادة نشره، وسيعود تلقائياً للمالك الأصلي بعد انتهاء المدة.</span>
                                </div>
                            <?php elseif ($payStatus === 'approved'): ?>
                                <div class="approved-summary">
                                    <span>المبلغ المحوّل: <?= number_format((float)$b['transfer_amount'], 2) ?></span>
                                    <span>العمولة: <?= number_format((float)$b['commission_amount'], 2) ?></span>
                                    <span>صافي المزود السابق: <?= number_format((float)$b['supplier_payout'], 2) ?></span>
                                    <span>أصبح العنصر مملوكاً لك في قسم (أصنافي / عقاراتي)، ويمكنك طرحه للبيع بعد موافقة الأدمن.</span>
                                </div>
                            <?php elseif ($payStatus === 'pending_review'): ?>
                                <div class="locked-notice">
                                    <span>تم إرسال التحويل إلى المالية؛ العنصر غير مفعل حالياً حتى سماح الأدمن.</span>
                                    <span>المبلغ المرسل: <?= number_format((float)$b['transfer_amount'], 2) ?></span>
                                    <?php if ($lType === 'rent'): ?>
                                        <span>مدة الإيجار المطلوبة: <?= (int)($b['rental_days'] ?? 30) ?> يوم</span>
                                    <?php endif; ?>
                                    <?php if (!empty($b['receipt_image'])): ?>
                                        <a href="<?= e($b['receipt_image']) ?>" target="_blank" class="receipt-preview-link">
                                            <img src="<?= e($b['receipt_image']) ?>" alt="إيصال التحويل" class="receipt-thumb-sm">
                                            <span>معاينة الإيصال المرسل</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php elseif (($b['status'] ?? 'pending') !== 'cancelled'): ?>
                                <form method="POST" enctype="multipart/form-data" class="transfer-box">
                                    <span class="transfer-box-title">إرسال التحويل للمالية (يبقى غير مفعل حتى سماح الأدمن)</span>
                                    <input type="hidden" name="action" value="submit_transfer">
                                    <input type="hidden" name="active_tab" value="my_bookings">
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">

                                    <input type="number" name="transfer_amount" step="0.01" min="0.01"
                                           value="<?= $b['transfer_amount'] !== null ? e((string)$b['transfer_amount']) : e((string)$b['price']) ?>"
                                           placeholder="المبلغ المحوّل" required>

                                    <?php if ($lType === 'rent'): ?>
                                        <input type="number" name="rental_days" min="1" max="3650"
                                               value="<?= (int)($b['rental_days'] ?? 30) ?>"
                                               placeholder="مدة الإيجار بالأيام (مثال: 30)" required>
                                    <?php endif; ?>

                                    <input type="file" name="receipt_image" accept="image/jpeg,image/png,image/webp,image/gif" required>

                                    <?php if (!empty($b['receipt_image'])): ?>
                                        <a href="<?= e($b['receipt_image']) ?>" target="_blank" class="receipt-preview-link">
                                            <img src="<?= e($b['receipt_image']) ?>" alt="إيصال التحويل" class="receipt-thumb-sm">
                                            <span>معاينة الإيصال المرفق حالياً</span>
                                        </a>
                                    <?php endif; ?>

                                    <button type="submit" class="btn-gold">إرسال التحويل والإيصال</button>
                                </form>
                            <?php endif; ?>

                            <div class="item-meta-box">
                                <span>تاريخ الحجز: <?= e($b['booking_date']) ?></span>
                                <?php if (($b['status'] ?? 'pending') !== 'cancelled' && $payStatus !== 'approved'): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء هذا الحجز؟');">
                                        <input type="hidden" name="action" value="cancel_my_booking">
                                        <input type="hidden" name="active_tab" value="my_bookings">
                                        <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                        <button type="submit" class="btn-outline-danger">إلغاء</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- القسم 2: إضافة عقار -->
    <section id="panel-add_property" class="section-panel <?= $active_tab === 'add_property' ? 'active' : '' ?>">
        <div class="section-title">
            <span>إضافة عقار / صنف جديد (يُفعّل بعد موافقة الأدمن)</span>
        </div>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_property">
            <input type="hidden" name="active_tab" value="add_property">

            <div class="form-grid">
                <div class="form-group">
                    <label for="title" class="field-label">عنوان العقار / الصنف</label>
                    <input type="text" id="title" name="title" required placeholder="مثال: شقة 3 غرف أو أرض سكنية">
                </div>

                <div class="form-group">
                    <label for="listing_type" class="field-label">حالة / نوع العرض</label>
                    <select id="listing_type" name="listing_type" required>
                        <option value="sale">بيع (Sale)</option>
                        <option value="rent">إيجار (Rent)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="price" class="field-label">السعر</label>
                    <input type="number" id="price" name="price" step="0.01" min="0.01" required placeholder="0.00">
                </div>

                <div class="form-group">
                    <label for="location" class="field-label">الموقع</label>
                    <input type="text" id="location" name="location" required placeholder="المدينة / الحي">
                </div>

                <div class="form-group">
                    <label for="property_image" class="field-label">صورة العقار</label>
                    <input type="file" id="property_image" name="property_image" accept="image/jpeg,image/png,image/webp,image/gif">
                </div>

                <div class="form-group full-width">
                    <label for="description" class="field-label">الوصف</label>
                    <textarea id="description" name="description" placeholder="تفاصيل إضافية عن العقار أو الصنف..."></textarea>
                </div>

                <div class="form-group full-width">
                    <button type="submit" class="btn-gold">إرسال للمراجعة والتفعيل</button>
                </div>
            </div>
        </form>
    </section>

    <!-- القسم 3: أصنافي / عقاراتي -->
    <section id="panel-my_properties" class="section-panel <?= $active_tab === 'my_properties' ? 'active' : '' ?>">
        <div class="section-title">
            <span>العقارات / الأصناف المملوكة لي أصلاً (تُحظر إعادة النشر أثناء الإيجار وتعود تلقائياً بعد انتهاء المدة)</span>
            <button type="button" class="btn-gold" onclick="openTab('panel-add_property')">+ إضافة عقار</button>
        </div>

        <?php if (empty($my_properties)): ?>
            <div class="empty-state">
                <p>لا توجد عقارات أو أصناف مملوكة لحسابك حالياً.</p>
                <button type="button" class="btn-navy" onclick="openTab('panel-add_property')">إضافة أول عقار الآن</button>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الصورة</th>
                            <th>العنوان</th>
                            <th>نوع العرض</th>
                            <th>حالة التفعيل والإيجار</th>
                            <th>الموقع</th>
                            <th>السعر</th>
                            <th>نشر للبيع (بموافقة الأدمن)</th>
                            <th>إجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($my_properties as $p): ?>
                            <?php
                                $propTitle = trim((string)$p['title']) !== '' ? $p['title'] : ('عقار #' . $p['property_id']);
                                $appStat = (string)($p['approval_status'] ?? 'approved');
                                $avStat  = (string)($p['availability_status'] ?? 'available');
                                $endDate = $p['rental_end_date'] ?? null;
                                $isRentedNow = ($avStat === 'rented' || !empty($p['current_renter_id']));
                                [$actLabel, $actClass] = item_activation_label($appStat, $avStat, $endDate);
                            ?>
                            <tr>
                                <td><?= (int)$p['property_id'] ?></td>
                                <td>
                                    <?php if (!empty($p['image'])): ?>
                                        <img src="<?= e($p['image']) ?>" alt="" class="thumb-img">
                                    <?php else: ?>
                                        <div class="thumb-img"></div>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= e($propTitle) ?></strong></td>
                                <td>
                                    <span class="badge <?= $p['listing_type'] === 'rent' ? 'badge-rent' : 'badge-sale' ?>">
                                        <?= e(listing_type_label((string)$p['listing_type'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($actClass) ?>"><?= e($actLabel) ?></span>
                                    <?php if ($isRentedNow && !empty($p['renter_name'])): ?>
                                        <div style="font-size:0.78rem;color:#6b7280;margin-top:4px;">المستأجر: <?= e((string)$p['renter_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($p['location']) ?></td>
                                <td><?= number_format((float)$p['price'], 2) ?></td>
                                <td>
                                    <?php if ($isRentedNow): ?>
                                        <span class="badge badge-rent">مقفل أثناء الإيجار (لا يُباع ولا يُعاد نشره)</span>
                                    <?php elseif ($appStat === 'pending_approval'): ?>
                                        <span class="badge badge-pending">بانتظار موافقة الأدمن للنشر</span>
                                    <?php elseif ($avStat === 'pending_transfer'): ?>
                                        <span class="badge badge-pending">قيد مراجعة المالية</span>
                                    <?php else: ?>
                                        <form method="POST" class="resell-form" onsubmit="return confirm('إرسال هذا العنصر للبيع في properties بعد موافقة الأدمن؟');">
                                            <input type="hidden" name="action" value="list_purchased_for_sale">
                                            <input type="hidden" name="active_tab" value="my_properties">
                                            <input type="hidden" name="property_id" value="<?= (int)$p['property_id'] ?>">
                                            <input type="number" name="sale_price" step="0.01" min="0.01"
                                                   value="<?= e((string)$p['price']) ?>" placeholder="سعر البيع" required>
                                            <button type="submit" class="btn-gold" style="padding:6px 11px;font-size:0.82rem;">طلب نشر للبيع</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isRentedNow): ?>
                                        <span style="font-size:0.8rem;color:#92400e;font-weight:700;">مؤجر</span>
                                    <?php else: ?>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذا العقار؟');">
                                            <input type="hidden" name="action" value="delete_property">
                                            <input type="hidden" name="active_tab" value="my_properties">
                                            <input type="hidden" name="property_id" value="<?= (int)$p['property_id'] ?>">
                                            <button type="submit" class="btn-outline-danger">حذف</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- القسم 4: الطلبات الواردة -->
    <section id="panel-incoming_bookings" class="section-panel <?= $active_tab === 'incoming_bookings' ? 'active' : '' ?>">
        <div class="section-title">
            <span>طلبات الحجز الواردة على عقاراتي</span>
        </div>

        <?php if (empty($incoming_bookings)): ?>
            <div class="empty-state">
                <p>لا توجد طلبات حجز واردة على عقاراتك حالياً.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>العقار</th>
                            <th>نوع العرض</th>
                            <th>هاتف الطالب</th>
                            <th>حالة اعتماد المشرف</th>
                            <th>تاريخ الحجز / الانتهاء</th>
                            <th>حالة الطلب</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($incoming_bookings as $inc): ?>
                            <?php
                                $incTitle = trim((string)$inc['property_title']) !== '' ? $inc['property_title'] : 'عقار';
                                [$adminStLabel, $adminStClass] = incoming_admin_status_badge(
                                    (string)($inc['payment_status'] ?? 'unpaid'),
                                    (string)($inc['status'] ?? 'pending')
                                );
                            ?>
                            <tr>
                                <td><?= (int)$inc['booking_id'] ?></td>
                                <td><strong><?= e($incTitle) ?></strong></td>
                                <td>
                                    <span class="badge <?= $inc['listing_type'] === 'rent' ? 'badge-rent' : 'badge-sale' ?>">
                                        <?= e(listing_type_label((string)$inc['listing_type'])) ?>
                                    </span>
                                </td>
                                <td><?= e((string)$inc['buyer_phone']) ?></td>
                                <td><span class="badge <?= e($adminStClass) ?>"><?= e($adminStLabel) ?></span></td>
                                <td>
                                    <div>من: <?= e($inc['booking_date']) ?></div>
                                    <?php if (!empty($inc['rental_end_date'])): ?>
                                        <div style="font-size:0.8rem;color:#92400e;">إلى: <?= e((string)$inc['rental_end_date']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= e($adminStClass) ?>"><?= e($adminStLabel) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- القسم 5: الدعم التقني -->
    <section id="panel-support" class="section-panel <?= $active_tab === 'support' ? 'active' : '' ?>">
        <div class="section-title">
            <span>الدعم التقني — محادثة مباشرة مع الإدارة</span>
        </div>

        <div class="messenger-box">
            <div class="messenger-header">
                <span>الإدارة (الأدمن)</span>
                <span><?= e($supplier['name']) ?></span>
            </div>

            <div class="messenger-messages" id="supplierChatBox">
                <?php if (empty($support_chat)): ?>
                    <div class="empty-state">
                        <p>اكتب شكواك أو استفسارك التقني ليصل مباشرة إلى الأدمن.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($support_chat as $m): ?>
                        <?php $isSupplier = ($m['sender_type'] === 'supplier'); ?>
                        <div class="msg-row <?= $isSupplier ? 'supplier' : 'admin' ?>">
                            <div class="msg-bubble"><?= e($m['body']) ?></div>
                            <div class="msg-meta">
                                <?= $isSupplier ? 'أنت (' . e($supplier['name']) . ')' : 'الأدمن' ?> • <?= e($m['created_at']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <form method="POST" class="messenger-form">
                <input type="hidden" name="action" value="send_support_message">
                <input type="hidden" name="active_tab" value="support">
                <textarea name="message_body" required placeholder="اكتب شكواك أو رسالتك للأدمن..."></textarea>
                <button type="submit" class="btn-gold">إرسال</button>
            </form>
        </div>
    </section>

</main>

<script src="assets/js/account.js"></script>
</body>
</html>
<?php
$pdo = null;
?>
