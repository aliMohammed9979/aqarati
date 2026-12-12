<?php
session_start();
require_once __DIR__ . '/config/db.php';

$bookingError = "";

// الحجز المباشر عندما يكون المستخدم مسجلاً للدخول بالفعل باستخدام PDO
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "book_property") {
    $targetPropId = (int)($_POST["property_id"] ?? 0);
    $rentalDays = (int)($_POST["rental_days"] ?? 30);
    $currentSupplierId = (int)($_SESSION["supplier_id"] ?? 0);

    if ($currentSupplierId > 0) {
        if (createBookingRecordPdo($pdo, $currentSupplierId, $targetPropId, $rentalDays, $bookingError)) {
            $pdo = null;
            session_write_close();
            header("Location: account.php?tab=my_bookings&booked=1");
            exit;
        }
    } else {
        $_SESSION["pending_booking_property_id"] = $targetPropId;
        $pdo = null;
        session_write_close();
        header("Location: login.php?property_id=" . $targetPropId);
        exit;
    }
}

// جلب العقارات المعتمدة والمتاحة وغير المؤجرة مع دعم البحث والتصفية عبر PDO
$search = isset($_GET['search']) ? trim($_GET['search']) : (isset($_GET['q']) ? trim($_GET['q']) : '');
$typeFilter = isset($_GET['type']) ? trim($_GET['type']) : '';
$listingFilter = isset($_GET['listing_type']) ? trim($_GET['listing_type']) : '';
if (!in_array($listingFilter, ['', 'sale', 'rent'], true)) {
    $listingFilter = '';
}

$sql = "
    SELECT property_id, supplier_id, original_owner_id, title, price, admin_commission, listing_type, location, description, image, created_at
    FROM properties
    WHERE approval_status = 'approved'
      AND availability_status = 'available'
      AND current_renter_id IS NULL
      AND (rental_end_date IS NULL OR rental_end_date <= CURDATE())
";

$params = [];

if ($search !== '') {
    $sql .= " AND (title LIKE :search1 OR location LIKE :search2 OR description LIKE :search3)";
    $likeParam = '%' . $search . '%';
    $params[':search1'] = $likeParam;
    $params[':search2'] = $likeParam;
    $params[':search3'] = $likeParam;
}

if ($typeFilter !== '') {
    $sql .= " AND (title LIKE :type1 OR description LIKE :type2)";
    $likeType = '%' . $typeFilter . '%';
    $params[':type1'] = $likeType;
    $params[':type2'] = $likeType;
}

if ($listingFilter !== '') {
    $sql .= " AND listing_type = :listing_type";
    $params[':listing_type'] = $listingFilter;
}

$sql .= " ORDER BY created_at DESC, property_id DESC";

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$properties = $listStmt->fetchAll();

function resolvePropertyImage(?string $imgValue): string {
    $fallback = 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?auto=format&fit=crop&w=800&q=80';
    if ($imgValue === null || trim($imgValue) === '') {
        return $fallback;
    }

    $clean = trim($imgValue);
    if (preg_match('/^https?:\/\//i', $clean)) {
        return $clean;
    }

    // توحيد الشرطات المائلة بأمان دون استخدام preg_replace
    $normalized = str_replace(['\\', '/'], '/', $clean);
    $relative = ltrim($normalized, '/');

    if ($relative === '') {
        return $fallback;
    }

    if (file_exists(__DIR__ . '/' . $relative)) {
        return $relative;
    }
    if (file_exists(__DIR__ . '/uploads/' . basename($relative))) {
        return 'uploads/' . basename($relative);
    }

    return $relative;
}

$isLoggedIn = !empty($_SESSION["supplier_id"]);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>العقارات | عقاراتي</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="assets/css/properties.css">
</head>
<body>

  <header>
    <a href="index.php" class="logo">🏠 <span id="brand-name" class="typing-cursor" aria-label="عقاراتي">عقاراتي</span></a>
    <nav>
      <ul>
        <li><a href="index.php">الرئيسية</a></li>
        <li><a href="properties.php" class="active">العقارات</a></li>
        <li><a href="account.php?tab=my_bookings">حسابي</a></li>
        <li><a href="account.php?tab=support">تواصل معنا</a></li>
      </ul>
    </nav>
  </header>

  <form method="GET" action="properties.php" class="search-section">
    <input type="text" name="search" placeholder="ابحث بالعنوان، الموقع، أو الوصف..." value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" />
    <select name="listing_type" aria-label="نوع العرض">
      <option value="">جميع العروض</option>
      <option value="sale" <?php echo $listingFilter === 'sale' ? 'selected' : ''; ?>>للبيع</option>
      <option value="rent" <?php echo $listingFilter === 'rent' ? 'selected' : ''; ?>>للإيجار</option>
    </select>
    <button type="submit">🔍 بحث</button>
  </form>

  <main class="container">
    <?php if ($bookingError !== ""): ?>
      <div class="notice-error"><?php echo htmlspecialchars($bookingError, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="section-heading">
      <h2>العقارات المتاحة</h2>
      <span class="count-badge">
        إجمالي العقارات: <?php echo count($properties); ?>
      </span>
    </div>

    <div class="properties-grid">
      <?php if (!empty($properties)): ?>
        <?php foreach ($properties as $row): ?>
          <?php
            $imgSrc = htmlspecialchars(resolvePropertyImage($row['image'] ?? ''), ENT_QUOTES, 'UTF-8');
            $displayPrice = (float)$row['price'] + (float)($row['admin_commission'] ?? 0);
            $formattedPrice = number_format($displayPrice, 2);
            $listingType = (($row['listing_type'] ?? 'sale') === 'rent') ? 'rent' : 'sale';
            $listingTypeLabel = ($listingType === 'rent') ? 'للإيجار' : 'للبيع';
            $createdDate = !empty($row['created_at']) ? date('Y-m-d', strtotime($row['created_at'])) : 'غير محدد';
            $propId = (int)$row['property_id'];
            $propTitle = trim((string)($row['title'] ?? '')) !== '' ? (string)$row['title'] : ('عقار #' . $propId);
            $locationText = trim((string)($row['location'] ?? '')) !== '' ? (string)$row['location'] : 'الموقع غير محدد';
            $loginBookUrl = 'login.php?property_id=' . $propId;
            $ownerId = (int)($row['original_owner_id'] ?: $row['supplier_id']);
          ?>
          <article class="property-item">
            <div class="item-image-box">
              <span class="item-id-badge">#<?php echo $propId; ?></span>
              <span class="item-type-badge"><?php echo htmlspecialchars($listingTypeLabel, ENT_QUOTES, 'UTF-8'); ?></span>
              <img src="<?php echo $imgSrc; ?>"
                   alt="<?php echo htmlspecialchars($propTitle, ENT_QUOTES, 'UTF-8'); ?>"
                   onerror="this.src='https://images.unsplash.com/photo-1560518883-ce09059eeffa?auto=format&fit=crop&w=800&q=80';">
            </div>

            <div class="item-content">
              <div class="item-location">
                <i class="fa-solid fa-location-dot"></i>
                <span><?php echo htmlspecialchars($locationText, ENT_QUOTES, 'UTF-8'); ?></span>
              </div>

              <h3 class="item-title"><?php echo htmlspecialchars($propTitle, ENT_QUOTES, 'UTF-8'); ?></h3>

              <p class="item-description">
                <?php echo !empty($row['description']) ? htmlspecialchars((string)$row['description'], ENT_QUOTES, 'UTF-8') : 'لا يوجد وصف متاح لهذا العقار.'; ?>
              </p>

              <div class="item-price">
                السعر: <span>$<?php echo $formattedPrice; ?></span>
              </div>

              <?php if ($isLoggedIn): ?>
                <form method="POST" action="properties.php<?php echo $search !== '' ? '?search=' . urlencode($search) : ''; ?>">
                  <input type="hidden" name="action" value="book_property">
                  <input type="hidden" name="property_id" value="<?php echo $propId; ?>">
                  <?php if ($listingType === 'rent'): ?>
                    <div class="rent-days-row">
                      <label for="days_<?php echo $propId; ?>">المدة (بالأيام):</label>
                      <input type="number" id="days_<?php echo $propId; ?>" name="rental_days" min="1" max="3650" value="30" required>
                    </div>
                  <?php endif; ?>
                  <button type="submit" class="btn-book">
                    <i class="fa-solid fa-calendar-check"></i> <?php echo $listingType === 'rent' ? 'استئجار الآن' : 'احجز الآن'; ?>
                  </button>
                </form>
              <?php else: ?>
                <a href="<?php echo htmlspecialchars($loginBookUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn-book">
                  <i class="fa-solid fa-calendar-check"></i> <?php echo $listingType === 'rent' ? 'استئجار الآن' : 'احجز الآن'; ?>
                </a>
              <?php endif; ?>

              <div class="item-extra-info">
                <span><i class="fa-solid fa-user-tie"></i> المالك: #<?php echo $ownerId; ?></span>
                <span><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($createdDate, ENT_QUOTES, 'UTF-8'); ?></span>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state">
          <i class="fa-solid fa-database"></i>
          <h3>لا توجد عقارات مطابقة</h3>
          <p>لا توجد حالياً سجلات معتمدة ومتاحة مطابقة في جدول العقارات.</p>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <footer>
    <p>© 2026 عقاراتي — جميع الحقوق محفوظة</p>
  </footer>

  <script src="assets/js/properties.js"></script>
</body>
</html>
<?php
$pdo = null;
?>