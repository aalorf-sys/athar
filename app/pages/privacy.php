<?php
page_head('إشعار الخصوصية');
echo '<div class="card">';
foreach (preg_split('/\R/u', setting('privacy')) as $line) if (trim($line) !== '') echo '<p>' . h($line) . '</p>';
echo '<p class="hint">الجهة المسؤولة عن البيانات: ' . h(setting('owner_name')) . '.</p></div>';
page_foot();
