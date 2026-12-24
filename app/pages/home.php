<?php
if (me()) go(home_for(role()));
if (get('ref') !== '') $_SESSION['ref'] = get('ref', 20);
page_head(setting('site_name'), ['notitle' => true]);
?>
<section class="hero">
  <img class="hero-logo" src="assets/logo.jpg" alt="<?= h(setting('owner_name')) ?>">
  <h1><?= h(setting('program_name')) ?></h1>
  <p>تسجيل واحد يوصلك بالجمعيات المشاركة. تتابع طلبك من جوالك خطوة بخطوة حتى القبول.</p>
  <div class="acts"><a class="btn gold" href="<?= url('apply') ?>">سجّل متقدمًا</a><a class="btn ghost" style="color:#fff;box-shadow:inset 0 0 0 1.5px #fff" href="<?= url('login') ?>">لديّ حساب</a></div>
</section>
<div class="grid g2">
  <div class="card"><h2>للمتقدمين</h2>
    <ol class="trk">
      <li data-n="1"><b>أسئلة الأهلية</b><small>دقيقة واحدة تعرف بعدها هل تستوفي الشروط.</small></li>
      <li data-n="2"><b>التسجيل ورفع المستندات</b><small>بياناتك وسيرتك وشهادة مؤهلك.</small></li>
      <li data-n="3"><b>المقاييس المهنية</b><small>هولاند ودسك وهيرمان داخل المنصة، وتظهر نتيجتك فورًا.</small></li>
      <li data-n="4"><b>الترشيح والمقابلة</b><small>توافق على الفرصة، ثم تتواصل معك الجمعية.</small></li>
    </ol>
  </div>
  <div class="card"><h2>للجمعيات</h2>
    <p>سجّلوا جمعيتكم وحددوا احتياجكم الوظيفي. تصلكم بطاقات المرشحين المناسبين، وتردّون عليها من الجوال.</p>
    <div class="acts"><a class="btn" href="<?= url('orgreg') ?>">سجّل جمعية</a></div>
    <p class="hint mt">الجهة المشرفة: <?= h(setting('owner_name')) ?>.</p>
  </div>
</div>
<p class="hint"><a href="<?= url('privacy') ?>">إشعار الخصوصية</a></p>
<?php page_foot();
