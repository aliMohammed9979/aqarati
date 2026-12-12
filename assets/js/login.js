/**
 * ملف الجافاسكربت الخاص بصفحة تسجيل الدخول وإنشاء حساب (login.php) - منصة عقاراتي
 * المسؤول عن التبديل بين وضعي الدخول والتسجيل وإظهار/إخفاء كلمة المرور
 */

/**
 * التبديل بين نموذج تسجيل الدخول ونموذج إنشاء حساب جديد
 * @param {string} mode وضع النموذج المطلوب ('login' أو 'register')
 */
function switchMode(mode) {
    const btnLogin = document.getElementById("btnLoginMode");
    const btnRegister = document.getElementById("btnRegisterMode");
    const loginForm = document.getElementById("loginForm");
    const registerForm = document.getElementById("registerForm");
    const heading = document.getElementById("formHeading");
    const desc = document.getElementById("formDesc");

    // إزالة حالات التفعيل السابقة من الأزرار
    btnLogin.classList.remove("active-login");
    btnRegister.classList.remove("active-register");

    if (mode === "login") {
        // تفعيل وضع تسجيل الدخول
        btnLogin.classList.add("active-login");
        loginForm.classList.add("active");
        registerForm.classList.remove("active");
        heading.textContent = "مرحباً بعودتك";
        desc.textContent = "تحقق من البريد الإلكتروني وكلمة المرور للدخول";
    } else {
        // تفعيل وضع إنشاء حساب جديد
        btnRegister.classList.add("active-register");
        registerForm.classList.add("active");
        loginForm.classList.remove("active");
        heading.textContent = "إنشاء حساب جديد";
        desc.textContent = "أدخل بياناتك لإضافتها إلى جدول المزودين (suppliers)";
    }
}

/**
 * إظهار أو إخفاء نص كلمة المرور في حقول الإدخال
 * @param {string} inputId معرف حقل كلمة المرور
 * @param {string} iconId معرف أيقونة العين
 */
function togglePassword(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);

    if (input.type === "password") {
        input.type = "text";
        icon.classList.remove("fa-eye");
        icon.classList.add("fa-eye-slash");
    } else {
        input.type = "password";
        icon.classList.remove("fa-eye-slash");
        icon.classList.add("fa-eye");
    }
}
