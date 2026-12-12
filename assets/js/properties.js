/**
 * ملف الجافاسكربت الخاص بصفحة العقارات (properties.php) - منصة عقاراتي
 * المسؤول عن تأثير الكتابة التدريجية لشعار المنصة في الشريط العلوي
 */

document.addEventListener('DOMContentLoaded', () => {
  // جلب عنصر شعار المنصة في الشريط العلوي
  const brand = document.getElementById('brand-name');
  if (!brand) return;

  // تقسيم الكلمة إلى أحرف لضمان سلامة العرض باللغة العربية
  const brandChars = Array.from('عقاراتي');
  brand.textContent = '';
  let brandIndex = 0;

  /**
   * دالة كتابة اسم المنصة تدريجياً
   */
  const typeBrand = () => {
    if (brandIndex < brandChars.length) {
      brand.textContent += brandChars[brandIndex++];
      window.setTimeout(typeBrand, 150);
    }
  };

  // بدء التنفيذ فور جاهزية الصفحة
  typeBrand();
});
