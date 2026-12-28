<?php
/* الصفحة الرئيسية العامة: تعريف بالمبادرة وأهدافها، ومدخلان لنموذجي التوظيف، وأحدث الفرص، والشركاء. */
if (me()) go(home_for(role()));
if (get('ref') !== '') $_SESSION['ref'] = get('ref', 20);
$jobs = live_jobs([], 3); $njobs = count(live_jobs());
$norgs = (int) val("SELECT COUNT(*) FROM orgs WHERE status='approved'");
$owner = setting('owner_name'); $prog = setting('program_name'); $ist = intake_state();
page_head(setting('site_name'), ['notitle' => true, 'class' => 'landing', 'desc' => 'منصة أثر تصل الباحثين عن عمل بالجمعيات الأهلية عبر مسارين: ' . $prog . '، والفرص الوظيفية الشاغرة.']);
?>
<section class="lp-hero"><div class="in">
  <img class="lp-logo" src="assets/logo.jpg" alt="<?= h($owner) ?>">
  <h1>طريقان إلى العمل في الجمعيات الأهلية</h1>
  <p class="lp-sub"><?= h(setting('site_name')) ?> مبادرة تصل الباحثين عن عمل بالجمعيات الأهلية: تدريب مدعوم ينتهي بالتوظيف، وفرص وظيفية شاغرة تعلنها الجمعيات. اختر الطريق الذي يناسبك.</p>
  <div class="doors">
    <a class="door a" href="<?= url('apply') ?>">
      <h2><?= h($prog) ?></h2>
      <p>للباحث عن بداية مهنية. تسجّل مرة واحدة، وتؤدي ثلاثة مقاييس مهنية تعرّفك بميولك، ثم نرشّحك للجمعية الأنسب لك.</p>
      <span class="go"><?= $ist['open'] ? 'سجّل متقدمًا' : 'الاستقبال متوقف حاليًّا' ?></span>
    </a>
    <a class="door b" href="<?= url('jobs') ?>">
      <h2>الفرص الوظيفية الشاغرة</h2>
      <p>تطوع بمكافأة، وعقود جزئية وموسمية، ووظائف مسجلة في التأمينات. تتقدم مباشرة على ما يناسبك، دون حساب.</p>
      <span class="go"><?= $njobs ? 'تصفّح ' . h(ar_count($njobs, 'الفرصة المنشورة', 'الفرصتين المنشورتين', 'فرص منشورة')) : 'تصفّح الفرص' ?></span>
    </a>
  </div>
  <?php if ($ist['msg'] !== ''): ?><p class="lp-closed"><?= h($prog) ?>: <?= h($ist['msg']) ?></p><?php endif ?>
  <p class="lp-have">لديك حساب؟ <a href="<?= url('login') ?>">ادخل من هنا</a>. قدّمت على وظيفة؟ <a href="<?= url('jobtrack') ?>">تابع طلبك</a>.</p>
</div></section>

<section class="lp-band"><div class="in lp-about">
  <div>
    <h2>عن المبادرة</h2>
    <p>تجمع برامج التوظيف في القطاع غير الربحي أطرافًا متعددة: باحثين عن فرصة، وجمعيات تحتاج إلى كفاءات، وجهة مشرفة تنسّق بينهما وتتابع الالتزامات. وكانت بيانات هؤلاء موزعة بين نماذج وجداول وقنوات متفرقة، والتوفيق بين المتقدم والفرصة يعتمد على الاجتهاد الفردي.</p>
    <p>جاءت «<?= h(setting('site_name')) ?>» لتدير ذلك كله من مكان واحد يعمل من الجوال: يعرف المتقدم أين وصل طلبه، وتصل إلى الجمعية الكفاءة التي تناسب احتياجها، ويرى فريق البرنامج الرحلة كاملة.</p>
    <p class="lp-owner">بإشراف <?= h($owner) ?>.</p>
  </div>
  <div>
    <h2>أهدافها</h2>
    <dl class="goals">
      <div><dt>مسار واحد واضح</dt><dd>أتمتة إجراءات التسجيل والفرز والترشيح والمقابلة حتى القرار.</dd></div>
      <div><dt>بيانات موحّدة</dt><dd>قاعدة واحدة للجمعيات والمتقدمين والفرص، بدل النماذج المتفرقة.</dd></div>
      <div><dt>ترشيح مبني على تقييم</dt><dd>مقاييس هولاند ودسك وهيرمان لكل متقدم، ومواءمة مفسَّرة بينه وبين الفرصة.</dd></div>
      <div><dt>فرص معلنة للجميع</dt><dd>تنشر الجمعيات شواغرها، ويتقدم عليها من يشاء مباشرة.</dd></div>
      <div><dt>متابعة الالتزامات</dt><dd>مهل محددة للرد، وإشعار عند كل انتقال، وإبلاغ كل متقدم بنتيجته.</dd></div>
      <div><dt>قياس الأثر</dt><dd>مؤشرات وتقارير تدعم القرار وتقيس نتائج التوظيف في القطاع.</dd></div>
    </dl>
  </div>
</div></section>

<section class="lp-band alt"><div class="in">
  <h2>كيف يسير كل طريق؟</h2>
  <div class="lp-ways">
    <div>
      <h3><?= h($prog) ?></h3>
      <ol class="trk">
        <li data-n="1"><b>أسئلة الأهلية</b><small>دقيقة واحدة تعرف بعدها هل تنطبق عليك الشروط.</small></li>
        <li data-n="2"><b>التسجيل ورفع المستندات</b><small>بياناتك وسيرتك وشهادة مؤهلك.</small></li>
        <li data-n="3"><b>المقاييس المهنية</b><small>تبدؤها فور إرسال طلبك، وتظهر نتيجتك في الحال مع تقرير مهني.</small></li>
        <li data-n="4"><b>الفرز والترشيح</b><small>يراجع فريق البرنامج طلبك، ثم يرشّحك لفرصة توافق عليها.</small></li>
        <li data-n="5"><b>المقابلة والقبول</b><small>تقابلك الجمعية وتبلّغك بقرارها.</small></li>
      </ol>
      <a class="btn" href="<?= url('apply') ?>">ابدأ بأسئلة الأهلية</a>
    </div>
    <div>
      <h3>الفرص الوظيفية الشاغرة</h3>
      <ol class="trk">
        <li data-n="1"><b>تصفّح الإعلانات</b><small>كل إعلان يبيّن المهام والمؤهل والخبرة وساعات العمل والمزايا.</small></li>
        <li data-n="2"><b>قدّم بنموذج واحد</b><small>بياناتك وسيرتك الذاتية، وتستلم رقمًا لطلبك.</small></li>
        <li data-n="3"><b>تابع طلبك</b><small>تظهر لك دعوة المقابلة ونتيجتها برقم الطلب وجوالك.</small></li>
      </ol>
      <a class="btn ghost" href="<?= url('jobs') ?>">تصفّح الفرص</a>
    </div>
  </div>
</div></section>

<?php if ($jobs) { ?>
<section class="lp-band"><div class="in">
  <div class="rowflex"><h2 style="margin:0">أحدث الفرص الوظيفية</h2><a class="right" href="<?= url('jobs') ?>">كل الفرص (<?= $njobs ?>)</a></div>
  <div class="jobs mt"><?php foreach ($jobs as $j) echo job_card($j); ?></div>
</div></section>
<?php } ?>

<?php $partners = setting_list('partners'); if ($partners) { ?>
<section class="lp-band<?= $jobs ? ' alt' : '' ?>"><div class="in">
  <h2>شركاء المبادرة</h2>
  <ul class="partners">
    <?php foreach ($partners as $name) { $k = partner_key($name); $has = val("SELECT COUNT(*) FROM files WHERE owner='partner' AND owner_id=?", [$k]);
      echo '<li>' . ($has ? '<img src="' . h(url('plogo', ['k' => $k])) . '" alt="' . h($name) . '" loading="lazy">' : '<span>' . h($name) . '</span>') . '</li>'; } ?>
  </ul>
</div></section>
<?php } ?>

<section class="lp-org"><div class="in">
  <div>
    <h2>للجمعيات الأهلية</h2>
    <p>سجّلوا جمعيتكم مرة واحدة، ثم حددوا احتياجكم من متدربي البرنامج، وأعلنوا شواغركم الأخرى للجميع. تصلكم بطاقات المرشحين وطلبات المتقدمين، وتردّون عليها من الجوال.<?= $norgs ? ' ' . h(ar_count($norgs, 'جمعية واحدة معتمدة', 'جمعيتان معتمدتان', 'جمعيات معتمدة')) . ' في المنصة حتى الآن.' : '' ?></p>
  </div>
  <div class="acts"><a class="btn gold" href="<?= url('orgreg') ?>">سجّل جمعية</a><a class="btn ghost" href="<?= url('login') ?>">دخول الجمعيات</a></div>
</div></section>

<footer class="lp-foot"><div class="in">
  <span><?= h(setting('site_name')) ?>، <?= h($owner) ?></span>
  <nav><a href="<?= url('jobs') ?>">الفرص الوظيفية</a><a href="<?= url('jobtrack') ?>">متابعة طلب</a><a href="<?= url('privacy') ?>">إشعار الخصوصية</a></nav>
</div></footer>
<?php page_foot();
