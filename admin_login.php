<?php
session_start();

// إعدادات الاتصال بقاعدة البيانات في XAMPP (MySQL)
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "aqarati_db";

$conn = new mysqli($host, $user, $pass, $dbname);
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die("فشل الاتصال بقاعدة البيانات: " . $conn->connect_error);
}

// إذا كان المسؤول مسجلاً للدخول بالفعل، توجيهه مباشرة إلى صفحة admin.php
if (!empty($_SESSION["admin_id"])) {
    $conn->close();
    header("Location: admin.php");
    exit;
}

$message = "";
$messageType = ""; // "success" or "error"
$emailValue = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $emailValue = $email;

    if ($email === "" || $password === "") {
        $message = "يرجى إدخال البريد الإلكتروني وكلمة المرور.";
        $messageType = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "صيغة البريد الإلكتروني غير صحيحة.";
        $messageType = "error";
    } else {
        $stmt = $conn->prepare("SELECT admin_id, name, email, number, password FROM admins WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $storedPass = (string)($row["password"] ?? "");
            $isValid = password_verify($password, $storedPass) || hash_equals($storedPass, $password);

            if ($isValid) {
                session_regenerate_id(true);
                $_SESSION["admin_id"] = (int)$row["admin_id"];
                $_SESSION["admin_name"] = $row["name"];
                $_SESSION["admin_email"] = $row["email"];
                $_SESSION["admin_number"] = (int)$row["number"];

                $stmt->close();
                $conn->close();
                header("Location: admin.php");
                exit;
            } else {
                $message = "كلمة المرور غير صحيحة.";
                $messageType = "error";
            }
        } else {
            $message = "هذا البريد الإلكتروني غير مسجل في جدول المشرفين (admins).";
            $messageType = "error";
        }
        $stmt->close();
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل دخول الإدارة | منصة عقاراتي</title>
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

                <?php if ($message !== ""): ?>
                    <div class="alert-box <?php echo $messageType === 'success' ? 'alert-success' : 'alert-error'; ?>">
                        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="form-header">
                    <h1>تسجيل دخول الإدارة</h1>
                    <p>تحقق من البريد الإلكتروني وكلمة المرور للدخول إلى لوحة الإدارة</p>
                </div>

                <form id="adminLoginForm" method="POST" action="admin_login.php">
                    <div class="input-group">
                        <label for="loginEmail">البريد الإلكتروني (email)</label>
                        <div class="input-field">
                            <i class="fa-regular fa-envelope icon-right"></i>
                            <input type="email" id="loginEmail" name="email" value="<?php echo htmlspecialchars($emailValue, ENT_QUOTES, 'UTF-8'); ?>" placeholder="admin@aqarati.com" required>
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
            </div>
        </section>

        <section class="login-banner-section">
            <div class="banner-badge">
                <i class="fa-solid fa-shield-halved"></i>
                <span>منصة عقارية موثوقة ومعتمدة</span>
            </div>

            <div class="banner-content">
                <h2>بوابتك الذكية نحو <span>الاستثمار العقاري</span> الآمن</h2>
                <p>إدارة العروض العقارية والمزودين والحجوزات والعمولات بكل دقة وموثوقية عبر لوحة تحكم الإدارة.</p>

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

    <script src="assets/js/admin_login.js"></script>
</body>
</html>