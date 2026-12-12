<?php
session_start();
require_once __DIR__ . '/config/db.php';

$message = "";
$messageType = ""; // "success" or "error"
$activeMode = "login"; // "login" or "register"

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "login";

    // ===== 1. LOGIN LOGIC (Email + Password verification using PDO) =====
    if ($action === "login") {
        $activeMode = "login";
        $email = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";

        if ($email === "" || $password === "") {
            $message = "يرجى إدخال البريد الإلكتروني وكلمة المرور.";
            $messageType = "error";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "صيغة البريد الإلكتروني غير صحيحة.";
            $messageType = "error";
        } else {
            $stmt = $pdo->prepare("SELECT supplier_id, name, email, password FROM suppliers WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            $row = $stmt->fetch();

            if ($row) {
                if (password_verify($password, $row["password"])) {
                    $_SESSION["supplier_id"] = $row["supplier_id"];
                    $_SESSION["supplier_name"] = $row["name"];
                    $_SESSION["supplier_email"] = $row["email"];

                    // إكمال أي حجز معلق كان المستخدم قد ضغط عليه قبل تسجيل الدخول
                    $pendingPropId = (int)($_SESSION["pending_booking_property_id"] ?? ($_GET["property_id"] ?? 0));
                    if ($pendingPropId > 0) {
                        unset($_SESSION["pending_booking_property_id"]);
                        $tmpErr = "";
                        if (createBookingRecordPdo($pdo, (int)$row["supplier_id"], $pendingPropId, 30, $tmpErr)) {
                            $pdo = null;
                            header("Location: account.php?tab=my_bookings&booked=1");
                            exit;
                        }
                    }

                    $pdo = null;
                    header("Location: account.php");
                    exit;
                } else {
                    $message = "كلمة المرور غير صحيحة.";
                    $messageType = "error";
                }
            } else {
                $message = "هذا البريد الإلكتروني غير مسجل في قاعدة البيانات.";
                $messageType = "error";
            }
        }
    }

    // ===== 2. REGISTER LOGIC (Insert name, email, password into suppliers using PDO) =====
    if ($action === "register") {
        $activeMode = "register";
        $name = trim($_POST["name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";

        if ($name === "" || $email === "" || $password === "") {
            $message = "يرجى تعبئة جميع الحقول المطلوبة (الاسم، البريد الإلكتروني، كلمة المرور).";
            $messageType = "error";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "يرجى إدخال بريد إلكتروني صالح.";
            $messageType = "error";
        } elseif (strlen($password) < 6) {
            $message = "يجب أن تتكون كلمة المرور من 6 أحرف على الأقل.";
            $messageType = "error";
        } else {
            // التحقق من وجود البريد الإلكتروني مسبقاً عبر PDO
            $checkStmt = $pdo->prepare("SELECT supplier_id FROM suppliers WHERE email = :email LIMIT 1");
            $checkStmt->execute([':email' => $email]);

            if ($checkStmt->fetch()) {
                $message = "البريد الإلكتروني مسجل مسبقاً، يرجى تسجيل الدخول.";
                $messageType = "error";
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $generatedNumber = (int)(substr((string)time(), -6) . random_int(10, 99));

                try {
                    $insertStmt = $pdo->prepare("
                        INSERT INTO suppliers (name, email, number, password)
                        VALUES (:name, :email, :number, :password)
                    ");
                    $insertStmt->execute([
                        ':name'     => $name,
                        ':email'    => $email,
                        ':number'   => $generatedNumber,
                        ':password' => $hashedPassword,
                    ]);

                    $message = "تم إنشاء الحساب بنجاح في جدول suppliers، يمكنك الآن تسجيل الدخول.";
                    $messageType = "success";
                    $activeMode = "login";
                } catch (PDOException $e) {
                    $message = "حدث خطأ أثناء إنشاء الحساب: " . $e->getMessage();
                    $messageType = "error";
                }
            }
        }
    }
}

$pdo = null;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول وإنشاء حساب | منصة عقاراتي</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/login.css">
</head>
<body>

    <div class="login-container">
        <section class="login-form-section">
            <div class="form-wrapper">
                <a href="index.php" class="brand-logo">
                    <i class="fa-solid fa-building-columns"></i>
                    <span>عقاراتي</span>
                </a>

                <!-- زرين منفصلين: تسجيل الدخول وإنشاء حساب -->
                <div class="auth-mode-buttons">
                    <button type="button" id="btnLoginMode" class="mode-btn <?php echo $activeMode === 'login' ? 'active-login' : ''; ?>" onclick="switchMode('login')">
                        <i class="fa-solid fa-right-to-bracket"></i>
                        <span>تسجيل الدخول</span>
                    </button>
                    <button type="button" id="btnRegisterMode" class="mode-btn <?php echo $activeMode === 'register' ? 'active-register' : ''; ?>" onclick="switchMode('register')">
                        <i class="fa-solid fa-user-plus"></i>
                        <span>إنشاء حساب</span>
                    </button>
                </div>

                <?php if ($message !== ""): ?>
                    <div class="alert-box <?php echo $messageType === 'success' ? 'alert-success' : 'alert-error'; ?>">
                        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="form-header">
                    <h1 id="formHeading"><?php echo $activeMode === 'register' ? 'إنشاء حساب جديد' : 'مرحباً بعودتك'; ?></h1>
                    <p id="formDesc"><?php echo $activeMode === 'register' ? 'أدخل بياناتك لإضافتها إلى جدول المزودين (suppliers)' : 'تحقق من البريد الإلكتروني وكلمة المرور للدخول'; ?></p>
                </div>

                <!-- 1. نموذج تسجيل الدخول (تحقق من email و password) -->
                <form id="loginForm" method="POST" action="login.php" class="auth-form <?php echo $activeMode === 'login' ? 'active' : ''; ?>">
                    <input type="hidden" name="action" value="login">

                    <div class="input-group">
                        <label for="loginEmail">البريد الإلكتروني (email)</label>
                        <div class="input-field">
                            <i class="fa-regular fa-envelope icon-right"></i>
                            <input type="email" id="loginEmail" name="email" placeholder="example@aqarati.com" required>
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="loginPassword">كلمة المرور (password)</label>
                        <div class="input-field">
                            <i class="fa-solid fa-lock icon-right"></i>
                            <input type="password" id="loginPassword" name="password" placeholder="••••••••" required>
                            <button type="button" class="toggle-password" onclick="togglePassword('loginPassword', 'loginEye')" title="إظهار/إخفاء كلمة المرور">
                                <i class="fa-regular fa-eye" id="loginEye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit">
                        <span>تسجيل الدخول</span>
                        <i class="fa-solid fa-arrow-left"></i>
                    </button>
                </form>

                <!-- 2. نموذج إنشاء حساب (إضافة name, email, password في suppliers) -->
                <form id="registerForm" method="POST" action="login.php" class="auth-form <?php echo $activeMode === 'register' ? 'active' : ''; ?>">
                    <input type="hidden" name="action" value="register">

                    <div class="input-group">
                        <label for="regName">الاسم (name)</label>
                        <div class="input-field">
                            <i class="fa-regular fa-user icon-right"></i>
                            <input type="text" id="regName" name="name" placeholder="أدخل الاسم الكامل" required>
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="regEmail">البريد الإلكتروني (email)</label>
                        <div class="input-field">
                            <i class="fa-regular fa-envelope icon-right"></i>
                            <input type="email" id="regEmail" name="email" placeholder="example@aqarati.com" required>
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="regPassword">كلمة المرور (password)</label>
                        <div class="input-field">
                            <i class="fa-solid fa-lock icon-right"></i>
                            <input type="password" id="regPassword" name="password" placeholder="6 أحرف أو أكثر" minlength="6" required>
                            <button type="button" class="toggle-password" onclick="togglePassword('regPassword', 'regEye')" title="إظهار/إخفاء كلمة المرور">
                                <i class="fa-regular fa-eye" id="regEye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit btn-register">
                        <span>إنشاء حساب</span>
                        <i class="fa-solid fa-user-plus"></i>
                    </button>
                </form>
            </div>
        </section>

        <section class="login-banner-section">
            <div class="banner-badge">
                <i class="fa-solid fa-shield-halved"></i>
                <span>منصة عقارية موثوقة ومعتمدة</span>
            </div>

            <div class="banner-content">
                <h2>بوابتك الذكية نحو <span>الاستثمار العقاري</span> الآمن</h2>
                <p>استكشف آلاف الوحدات السكنية والتجارية الموثقة، وتواصل مباشرة مع الملاك والمطورين العقاريين بكل شفافية وسهولة.</p>

                <div class="banner-stats">
                    <div class="stat-item">
                        <h3>+15,000</h3>
                        <span>عقار متاح</span>
                    </div>
                    <div class="stat-item">
                        <h3>+850</h3>
                        <span>مكتب وشركة معتمدة</span>
                    </div>
                    <div class="stat-item">
                        <h3>99%</h3>
                        <span>رضا العملاء</span>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <script src="assets/js/login.js"></script>
</body>
</html>
