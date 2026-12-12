/**
 * ملف الجافاسكربت الخاص بالصفحة الرئيسية (index.php) - منصة عقاراتي
 * المسؤول عن تأثير الكتابة التدريجية لشعار المنصة وعنوان الواجهة الرئيسية
 */

document.addEventListener('DOMContentLoaded', () => {
  // جلب عنصر اسم العلامة التجارية وعنوان الواجهة الرئيسية
  const brand = document.getElementById('brand-name');
  const hero = document.getElementById('hero-title');

  if (!brand) return;

  // تحويل النصوص إلى مصفوفة أحرف لدعم اللغة العربية بدقة
  const brandChars = Array.from('عقاراتي');
  const heroChars = hero ? Array.from(hero.textContent.trim()) : [];

  // تفريغ المحتوى الأولي قبل بدء الكتابة التدريجية
  brand.textContent = '';
  if (hero) {
    hero.textContent = '';
  }

  let brandIndex = 0;

  /**
   * دالة طباعة أحرف اسم المنصة (عقاراتي) حرفاً بحرف
   */
  const typeBrand = () => {
    if (brandIndex < brandChars.length) {
      brand.textContent += brandChars[brandIndex++];
      window.setTimeout(typeBrand, 150);
    } else if (hero) {
      // بدء طباعة عنوان الواجهة بعد اكتمال اسم المنصة
      window.setTimeout(typeHero, 220);
    }
  };

  let heroIndex = 0;

  /**
   * دالة طباعة عنوان الواجهة الرئيسية (اعثر على منزل أحلامك)
   */
  const typeHero = () => {
    if (hero && heroIndex < heroChars.length) {
      hero.textContent += heroChars[heroIndex++];
      window.setTimeout(typeHero, 65);
    }
  };

  // تشغيل تأثير الكتابة عند تحميل الصفحة
  typeBrand();
});
