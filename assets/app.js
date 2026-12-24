// منصة أثر — سلوكيات خفيفة: تأكيد الإجراءات، تصغير الصور قبل الرفع، الطباعة، وحدّ اختيار الرغبات.
(function () {
  'use strict';

  // تأكيد قبل الإجراءات التي لا يُتراجع عنها
  document.addEventListener('submit', function (e) {
    var b = e.submitter;
    var msg = (b && b.getAttribute('data-confirm')) || e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // نسخ رابط إلى الحافظة
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-copy]');
    if (!c || !navigator.clipboard) return;
    navigator.clipboard.writeText(c.getAttribute('data-copy')).then(function () {
      var old = c.textContent; c.textContent = 'نُسخ الرابط';
      setTimeout(function () { c.textContent = old; }, 1800);
    });
  });

  // زر الطباعة في الوثائق
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-print]');
    if (t) { e.preventDefault(); window.print(); }
  });

  // حدّ أقصى لعدد الخيارات المحددة في مجموعة
  document.querySelectorAll('[data-max]').forEach(function (box) {
    var max = parseInt(box.getAttribute('data-max'), 10);
    box.addEventListener('change', function () {
      var on = box.querySelectorAll('input[type=checkbox]:checked').length;
      box.querySelectorAll('input[type=checkbox]:not(:checked)').forEach(function (c) { c.disabled = on >= max; });
    });
    box.dispatchEvent(new Event('change'));
  });

  // تصغير صور المستندات على الجهاز قبل رفعها (أطول ضلع 1800 بكسل)
  document.querySelectorAll('input[type=file]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var f = inp.files && inp.files[0];
      if (!f || !/^image\/(jpeg|png)$/.test(f.type) || f.size < 900 * 1024 || !window.DataTransfer) return;
      var img = new Image();
      img.onload = function () {
        var k = Math.min(1, 1800 / Math.max(img.width, img.height));
        var c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(function (blob) {
          if (!blob || blob.size >= f.size) return;
          var dt = new DataTransfer();
          dt.items.add(new File([blob], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
          inp.files = dt.files;
        }, 'image/jpeg', 0.82);
        URL.revokeObjectURL(img.src);
      };
      img.src = URL.createObjectURL(f);
    });
  });
})();
