/**
 * ملف الجافاسكربت الخاص بلوحة حساب المشترك (account.php) - منصة عقاراتي
 * المسؤول عن التنقل بين التبويبات، عرض اسم ملف الصورة المختار، وتمرير محادثة الدعم لأسفل
 */

// تحديد أزرار التبويبات وألواح الأقسام وحقول التبويب النشط المخفية داخل النماذج
const tabButtons = document.querySelectorAll('.tab-btn');
const panels = document.querySelectorAll('.section-panel');
const activeTabInputs = document.querySelectorAll('input[name="active_tab"]');

/**
 * فتح التبويب المطلوب وتحديث حالة الأزرار والنماذج المرتبطة به
 * @param {string} targetId معرف القسم المستهدف (مثل: panel-my_bookings)
 */
function openTab(targetId) {
    // إظهار اللوح المطابق وإخفاء البقية
    panels.forEach(panel => {
        panel.classList.toggle('active', panel.id === targetId);
    });

    // تفعيل الزر المطابق في شريط التبويبات
    tabButtons.forEach(btn => {
        btn.classList.toggle('active', btn.dataset.target === targetId);
    });

    // تحديث الحقل المخفي active_tab داخل جميع النماذج للحفاظ على التبويب بعد الإرسال
    const tabName = targetId.replace('panel-', '');
    activeTabInputs.forEach(input => {
        input.value = tabName;
    });

    // عند فتح تبويب الدعم التقني، يتم تمرير صندوق الرسائل تلقائياً إلى أحدث رسالة
    if (targetId === 'panel-support') {
        const chatBox = document.getElementById('supplierChatBox');
        if (chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
        }
    }
}

// ربط حدث النقر لكل زر في شريط التبويبات
tabButtons.forEach(btn => {
    btn.addEventListener('click', () => {
        openTab(btn.dataset.target);
    });
});

// عرض اسم ملف الصورة المختار لتحديث الصورة الشخصية
const avatarInput = document.getElementById('avatarFileInput');
const avatarLabel = document.getElementById('avatarFileLabel');
if (avatarInput && avatarLabel) {
    avatarInput.addEventListener('change', () => {
        if (avatarInput.files && avatarInput.files.length > 0) {
            avatarLabel.textContent = avatarInput.files[0].name;
        } else {
            avatarLabel.textContent = 'اختيار صورة';
        }
    });
}

// تمرير محادثة الدعم التقني لأسفل تلقائياً عند فتح الصفحة مباشرة على تبويب الدعم
const initialChatBox = document.getElementById('supplierChatBox');
if (initialChatBox) {
    initialChatBox.scrollTop = initialChatBox.scrollHeight;
}
