<?php
page_head('إشعار الخصوصية');
echo '<div class="card">';
foreach (preg_split('/\R/u', setting('privacy')) as $line) if (trim($line) !== '') echo '<p>' . h($line) . '</p>';
echo '<h2 class="sec">التقدّم على الفرص الوظيفية الشاغرة</h2><p>إذا تقدمت على فرصة وظيفية معلنة، فبياناتك وسيرتك الذاتية تطّلع عليها الجمعية المعلِنة لتلك الفرصة وفريق البرنامج فقط، ولغرض دراسة طلبك وإبلاغك بنتيجته. ولا تُعرض على جمعيات أخرى.</p>';
echo '<p class="hint">الجهة المسؤولة عن البيانات: ' . h(setting('owner_name')) . '.</p></div>';
page_foot();
