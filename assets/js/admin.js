/**
 * ملف الجافاسكربت الخاص بلوحة تحكم الإدارة (admin.php) - منصة عقاراتي
 * المسؤول عن البحث الفوري في جدول العقارات والمستخدمين، وتمرير محادثة الدعم، وعرض التاريخ
 */

// 1. البحث والفلترة الفورية في جدول العقارات / الأصناف
var propSearch = document.getElementById('search');
var propFilter = document.getElementById('filter');

/**
 * تصفية صفوف جدول العقارات بناءً على نص البحث ونوع العرض (بيع / إيجار)
 */
function filterProps() {
  var q = propSearch ? propSearch.value.trim().toLowerCase() : '';
  var f = propFilter ? propFilter.value : '';
  var rows = document.querySelectorAll('.prop-row');
  var visible = 0;

  for (var i = 0; i < rows.length; i++) {
    var hay = (rows[i].getAttribute('data-search') || '').toLowerCase();
    var type = rows[i].getAttribute('data-type') || '';
    var ok = (!q || hay.indexOf(q) !== -1) && (!f || type === f);
    rows[i].style.display = ok ? '' : 'none';
    if (ok) visible++;
  }

  // إظهار رسالة عدم وجود نتائج مطابقة إذا كان العدد صفر
  var noMatch = document.getElementById('no-match');
  if (noMatch) noMatch.style.display = visible === 0 ? 'block' : 'none';
}

if (propSearch) propSearch.addEventListener('input', filterProps);
if (propFilter) propFilter.addEventListener('change', filterProps);

// 2. البحث الفوري في جدول المستخدمين (suppliers)
var userSearch = document.getElementById('user-search');
if (userSearch) {
  userSearch.addEventListener('input', function () {
    var q = userSearch.value.trim().toLowerCase();
    var rows = document.querySelectorAll('.user-row');
    var visible = 0;

    for (var i = 0; i < rows.length; i++) {
      var hay = (rows[i].getAttribute('data-search') || '').toLowerCase();
      var ok = !q || hay.indexOf(q) !== -1;
      rows[i].style.display = ok ? '' : 'none';
      if (ok) visible++;
    }

    var noMatch = document.getElementById('user-no-match');
    if (noMatch) noMatch.style.display = visible === 0 ? 'block' : 'none';
  });
}

// 3. تمرير صندوق رسائل الدعم التقني تلقائياً إلى أحدث رسالة
var supportBox = document.getElementById('adminSupportMessages');
if (supportBox) {
  supportBox.scrollTop = supportBox.scrollHeight;
}

// 4. عرض التاريخ الحالي باللغة العربية في ترويسة لوحة الإدارة
var dateEl = document.getElementById('date');
if (dateEl) {
  dateEl.textContent = new Intl.DateTimeFormat('ar', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric'
  }).format(new Date());
}
