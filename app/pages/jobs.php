<?php
/* الفرص الوظيفية الشاغرة: صفحة عامة يطّلع عليها الجميع دون حساب. */
$type = get('type', 20); $place = get('place', 80);
$list = live_jobs(['type' => $type, 'place' => $place]);
$places = array_values(array_unique(array_column(live_jobs(), 'place')));
page_head('الفرص الوظيفية الشاغرة', ['desc' => 'فرص عمل وتطوع تعلنها الجمعيات الأهلية عبر ' . setting('site_name') . '. تقديم إلكتروني مباشر.']);
echo '<p class="lead">فرص تعلنها الجمعيات المشاركة: تطوع بمكافأة، وعقود جزئية وموسمية، ووظائف مسجلة في التأمينات. التقديم إلكتروني، ولا يحتاج إلى حساب.</p>';
echo '<form class="filters" method="get"><input type="hidden" name="p" value="jobs"><select name="type" aria-label="نوع التعاقد"><option value="">كل أنواع التعاقد</option>';
foreach (JOB_TYPES as $k => $t) echo '<option value="' . $k . '"' . ($type === $k ? ' selected' : '') . '>' . h($t[0]) . '</option>';
echo '</select><select name="place" aria-label="المكان"><option value="">كل الأماكن</option>';
foreach ($places as $x) echo '<option' . ($place === $x ? ' selected' : '') . '>' . h($x) . '</option>';
echo '</select><button class="btn sm">تصفية</button><a class="btn sm ghost" href="' . url('jobtrack') . '">متابعة طلب سابق</a></form>';
if (!$list) echo '<div class="empty"><h2>لا فرص منشورة الآن' . ($type !== '' || $place !== '' ? ' بهذه التصفية' : '') . '</h2><p>تُنشر الفرص هنا فور اعتماد إعلانات الجمعيات. عُد لاحقًا.</p></div>';
else { echo '<p class="hint">عدد الفرص: ' . count($list) . '</p><div class="jobs">'; foreach ($list as $j) echo job_card($j); echo '</div>'; }
echo '<p class="hint mt">هل تبحث عن تدريب مدعوم ينتهي بالتوظيف؟ <a href="' . url('apply') . '">سجّل في برنامج التدريب المبتدئ بالتوظيف</a>. وللجمعيات: <a href="' . url('orgreg') . '">سجّلوا جمعيتكم</a> لنشر فرصكم.</p>';
page_foot();
