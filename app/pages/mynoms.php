<?php
/* ترشيحات المتقدم: يوافق على الفرصة أو يعتذر، ثم يرى بيانات الجمعية بعد قبولها المبدئي. */
$u = need('applicant');
$aid = (int) $u['applicant_id'];
if (is_post()) {
    $n = row("SELECT n.*, o.title, o.org_id FROM nominations n JOIN opportunities o ON o.id=n.opp_id WHERE n.id=? AND n.applicant_id=? AND n.status='proposed'", [(int) post('id'), $aid]);
    if ($n) {
        if (post('act') === 'yes') {
            upd('nominations', ['status' => 'sent', 'consent_at' => now(), 'sent_at' => now(), 'updated_at' => now()], 'id=?', [$n['id']]);
            foreach (rows('SELECT id FROM users WHERE org_id=? AND active=1', [$n['org_id']]) as $ou) notify((int) $ou['id'], 'بطاقة مرشح جديدة لفرصة: ' . $n['title'], 'افتح البطاقة لتقبل مبدئيًا أو تعتذر.', url('nom', ['id' => $n['id']]));
            audit('nom_consent', 'nomination', (int) $n['id']);
            flash('تمت موافقتك. أُرسلت بطاقتك إلى الجمعية دون اسمك وبيانات تواصلك.');
        } else {
            upd('nominations', ['status' => 'app_declined', 'decline_reason' => post('reason', 250), 'updated_at' => now()], 'id=?', [$n['id']]);
            notify_staff('اعتذر متقدم عن ترشيح', $n['title'], url('applicant', ['id' => $aid]));
            flash('سُجّل اعتذارك عن هذه الفرصة.');
        }
        refresh_applicant($aid);
    }
    go(url('mynoms'));
}
$list = rows('SELECT n.*, o.title, o.place, o.work_type, o.field, o.salary, g.name AS org_name, g.rec_name, g.rec_mobile FROM nominations n JOIN opportunities o ON o.id=n.opp_id JOIN orgs g ON g.id=n.org_id WHERE n.applicant_id=? ORDER BY n.id DESC', [$aid]);
page_head('ترشيحاتي');
if (!$list) echo '<div class="empty"><h2>لا ترشيحات بعد</h2><p>عندما يرشّحك فريق البرنامج لفرصة يصلك إشعار، وتظهر هنا.</p></div>';
foreach ($list as $n) {
    $open = in_array($n['status'], ['prelim', 'interview', 'evaluated', 'accepted'], true);
    echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($n['title']) . '</h2><span class="right">' . badge(NOM_STATUS[$n['status']][0], NOM_STATUS[$n['status']][1]) . '</span></div>';
    echo kv(['المجال' => $n['field'], 'المدينة' => $n['place'], 'نوع الدوام' => $n['work_type'], 'الراتب' => $n['salary'], 'الجمعية' => $open ? $n['org_name'] : ['<span class="masked">تظهر بعد قبول الجمعية</span>'], 'مسؤول التوظيف' => $open ? $n['rec_name'] . ' · ' . $n['rec_mobile'] : '', 'موعد المقابلة' => $n['interview_at'] ? fmt_date($n['interview_at'], true) . ($n['interview_place'] ? ' · ' . $n['interview_place'] : '') : '']);
    if ($n['status'] === 'proposed') {
        echo '<form method="post" class="mt">' . csrf_field() . '<input type="hidden" name="id" value="' . $n['id'] . '"><p class="hint">بموافقتك تصل بطاقتك المهنية إلى الجمعية دون اسمك وبيانات تواصلك. وإذا قبلتك مبدئيًا كُشفت بيانات التواصل للطرفين.</p>' . f_input('reason', 'سبب الاعتذار، إن اعتذرت', '') . '<div class="acts"><button class="btn" name="act" value="yes" style="flex:1">أوافق على الترشيح</button><button class="btn ghost" name="act" value="no" data-confirm="هل تعتذر عن هذه الفرصة؟">أعتذر</button></div></form>';
    } elseif ($open && $n['rec_mobile'] !== '') {
        $wa = wa_link($n['rec_mobile'], 'السلام عليكم، معكم ' . $u['name'] . ' بخصوص فرصة «' . $n['title'] . '» في ' . setting('site_name') . '.');
        echo '<div class="acts"><a class="btn sm ghost" href="tel:' . h($n['rec_mobile']) . '">اتصال</a>' . ($wa ? '<a class="btn sm ghost" href="' . h($wa) . '" target="_blank" rel="noopener">واتساب</a>' : '') . '</div>';
    }
    echo '</div>';
}
page_foot();
