<?php
session_start();
require_once __DIR__ . '/config/db.php';

function h(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

// قراءة معاملات البحث لتعبئة الحقول عند العودة إن وجدت
$q_location = trim($_GET['q'] ?? '');
$q_type     = trim($_GET['type'] ?? '');
$q_listing  = trim($_GET['listing_type'] ?? '');
if (!in_array($q_listing, ['', 'sale', 'rent'], true)) {
    $q_listing = '';
}

$db_properties = [];

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM properties")->fetchAll(PDO::FETCH_COLUMN);
        $has_approval_col = in_array('approval_status', $cols, true);
        $has_avail_col    = in_array('availability_status', $cols, true);
        $has_renter_col   = in_array('current_renter_id', $cols, true);
        $has_end_col      = in_array('rental_end_date', $cols, true);

        $where = [];
        if ($has_approval_col) {
            $where[] = "approval_status = 'approved'";
        }
        if ($has_avail_col) {
            $where[] = "availability_status = 'available'";
        }
        if ($has_renter_col) {
            $where[] = "current_renter_id IS NULL";
        }
        if ($has_end_col) {
            $where[] = "(rental_end_date IS NULL OR rental_end_date <= CURDATE())";
        }

        $sql = "SELECT * FROM properties";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY property_id DESC LIMIT 6";

        $stmt = $pdo->query($sql);
        $db_properties = $stmt->fetchAll();
    } catch (PDOException $e) {
        $db_properties = [];
    }
}

// بطاقات افتراضية في حال عدم وجود سجلات بعد في قاعدة البيانات
$fallback_properties = [
    [
        'title'        => 'فيلا فاخرة — الرياض',
        'location'     => 'حي النرجس، الرياض',
        'price'        => '2,500,000',
        'listing_type' => 'sale',
        'image'        => 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=600&q=80',
    ],
    [
        'title'        => 'شقة عصرية — جدة',
        'location'     => 'حي الشاطئ، جدة',
        'price'        => '3,500 / شهر',
        'listing_type' => 'rent',
        'image'        => 'https://images.unsplash.com/photo-1512917774080-9991f1c4c750?w=600&q=80',
    ],
    [
        'title'        => 'منزل عائلي — الدمام',
        'location'     => 'حي الفيصلية، الدمام',
        'price'        => '1,800,000',
        'listing_type' => 'sale',
        'image'        => 'https://images.unsplash.com/photo-1600596542815-ffad4c1539a9?w=600&q=80',
    ],
    [
        'title'        => 'استوديو مفروش — مكة المكرمة',
        'location'     => 'العزيزية، مكة المكرمة',
        'price'        => '1,800 / شهر',
        'listing_type' => 'rent',
        'image'        => 'https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?w=600&q=80',
    ],
    [
        'title'        => 'دوبلكس فاخر — المدينة المنورة',
        'location'     => 'العوالي، المدينة المنورة',
        'price'        => '950,000',
        'listing_type' => 'sale',
        'image'        => 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?w=600&q=80',
    ],
    [
        'title'        => 'مكتب تجاري — الرياض',
        'location'     => 'طريق الملك فهد، الرياض',
        'price'        => '8,000 / شهر',
        'listing_type' => 'rent',
        'image'        => 'https://images.unsplash.com/photo-1486325212027-8081e485255e?w=600&q=80',
    ],
];

$cards_to_show = [];
if (!empty($db_properties)) {
    foreach ($db_properties as $row) {
        $lType = strtolower((string)($row['listing_type'] ?? 'sale'));
        $priceNum = (float)($row['price'] ?? 0) + (float)($row['admin_commission'] ?? 0);
        $formattedPrice = number_format($priceNum, 2) . ($lType === 'rent' ? ' / شهر' : '');
        $imgSrc = trim((string)($row['image'] ?? ''));
        if ($imgSrc === '') {
            $imgSrc = 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=600&q=80';
        }
        $cards_to_show[] = [
            'title'        => (string)($row['title'] ?? 'عقار'),
            'location'     => (string)($row['location'] ?? ''),
            'price'        => $formattedPrice,
            'listing_type' => $lType === 'rent' ? 'rent' : 'sale',
            'image'        => $imgSrc,
        ];
    }
} else {
    $cards_to_show = $fallback_properties;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>عقاراتي</title>
  <link rel="stylesheet" href="assets/css/index.css">
</head>
<body>

  <header>
    <div class="logo">🏠 <span id="brand-name" class="typing-cursor" aria-label="عقاراتي"></span></div>
    <nav>
      <ul>
        <li><a href="index.php">الرئيسية</a></li>
        <li><a href="properties.php">العقارات</a></li>
        <li><a href="properties.php?listing_type=sale">للبيع</a></li>
        <li><a href="properties.php?listing_type=rent">للإيجار</a></li>
        <li><a href="account.php?tab=support">تواصل معنا</a></li>
      </ul>
    </nav>
  </header>

  <section class="hero">
    <img src="https://images.unsplash.com/photo-1570129477492-45c003edd2be?w=1400&q=80" alt="عقار مميز" />
    <div class="hero-text">
      <h1 id="hero-title" class="typing-cursor">اعثر على منزل أحلامك</h1>
      <p>آلاف العقارات في مختلف المدن — للبيع والإيجار</p>
      <a href="properties.php">تصفح العقارات</a>
    </div>
  </section>

  <form class="search-section" method="GET" action="properties.php">
    <input type="text" name="q" value="<?= h($q_location) ?>" placeholder="المدينة أو الحي..." />
    <select name="type">
      <option value="">نوع العقار</option>
      <option value="Apartment" <?= $q_type === 'Apartment' ? 'selected' : '' ?>>شقة</option>
      <option value="Villa" <?= $q_type === 'Villa' ? 'selected' : '' ?>>فيلا</option>
      <option value="Land" <?= $q_type === 'Land' ? 'selected' : '' ?>>أرض</option>
      <option value="Office" <?= $q_type === 'Office' ? 'selected' : '' ?>>مكتب</option>
    </select>
    <select name="listing_type">
      <option value="">نوع العرض</option>
      <option value="sale" <?= $q_listing === 'sale' ? 'selected' : '' ?>>للبيع</option>
      <option value="rent" <?= $q_listing === 'rent' ? 'selected' : '' ?>>للإيجار</option>
    </select>
    <button type="submit">🔍 بحث</button>
  </form>

  <h2 class="section-title">عقارات مميزة</h2>
  <div class="properties-grid">
    <?php foreach ($cards_to_show as $item): ?>
      <div class="property-card">
        <img src="<?= h($item['image']) ?>" alt="<?= h($item['title']) ?>" />
        <div class="card-info">
          <span class="badge"><?= $item['listing_type'] === 'rent' ? 'للإيجار' : 'للبيع' ?></span>
          <h3><?= h($item['title']) ?></h3>
          <p class="location">📍 <?= h($item['location']) ?></p>
          <p class="price"><?= h($item['price']) ?></p>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <section class="about-section">
    <h2>من نحن</h2>
    <p>
      عقاراتي منصة عقارية رائدة توفر لك طريقة سهلة للعثور على العقار المناسب للبيع أو الإيجار.
      استكشف آلاف العروض الموثوقة في مختلف المدن مع دعم متواصل لمساعدتك في كل خطوة.
    </p>
  </section>

  <footer>
    <div class="social-links">
      <a href="#">📘 فيسبوك</a>
      <a href="#">🐦 إكس / تويتر</a>
      <a href="#">📸 إنستغرام</a>
      <a href="#">▶️ يوتيوب</a>
      <a href="#">💬 واتساب</a>
    </div>
    <p>© 2026 عقاراتي — جميع الحقوق محفوظة</p>
  </footer>

  <script src="assets/js/index.js"></script>
</body>
</html>
<?php
$pdo = null;
?>
