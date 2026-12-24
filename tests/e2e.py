#!/usr/bin/env python3
"""اختبار رحلة كاملة لمنصة أثر على خادم محلي: التثبيت، الجمعية، المتقدم، المقاييس، الترشيح، المقابلة، القبول، التقارير، والصلاحيات."""
import io, re, sys, json, zipfile, requests

B = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8765/'
fails = []
def check(name, cond, extra=''):
    print(('PASS ' if cond else 'FAIL ') + name + (' :: ' + str(extra)[:300] if not cond else ''))
    if not cond: fails.append(name)

class U:
    def __init__(s): s.s = requests.Session()
    def get(s, path, **kw): return s.s.get(B + path, allow_redirects=True, **kw)
    def tok(s, path):
        r = s.get(path); m = re.search(r'name="_t" value="([0-9a-f]+)"', r.text)
        assert m, 'no csrf on ' + path + ' -> ' + r.url + ' ' + r.text[:200]
        return m.group(1)
    def post(s, path, data, files=None, tokfrom=None):
        d = dict(data); d['_t'] = s.tok(tokfrom or path)
        return s.s.post(B + path, data=d, files=files, allow_redirects=True)
    def login(s, ident, pw):
        r = s.post('index.php?p=login', {'ident': ident, 'pass': pw}); return r

def flash(r): return ' | '.join(re.findall(r'class="flash[^"]*"[^>]*>([^<]+)<', r.text))
PDF = b'%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'
PNG = bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000154a24f5d0000000049454e44ae426082')

# 1) التثبيت
adm = U()
r = adm.get('index.php'); check('redirect to installer', 'install.php' in r.url)
r = adm.post('install.php', {'driver': 'sqlite', 'host': '', 'name': '', 'user': '', 'dbpass': '', 'site': 'منصة أثر', 'admin': 'مدير المنصة', 'mobile': '0500000001', 'email': 'admin@example.org', 'pass': 'Admin#2026x'})
check('install -> dashboard', 'p=dash' in r.url and 'المؤشرات' in r.text, r.url + flash(r))
r = adm.get('install.php'); check('installer locked', 'install.php' not in r.url)

# 2) تسجيل جمعية
org = U()
r = org.post('index.php?p=orgreg', {'name': 'جمعية الاختبار الأهلية', 'specialty': 'تنموي', 'place': 'عيون الجواء', 'scope': 'المحافظة', 'license_no': '9001', 'license_end': '2028-01-01', 'chair_name': 'رئيس المجلس', 'chair_mobile': '0500000002', 'ceo_name': 'المدير التنفيذي', 'ceo_mobile': '0500000003', 'seats': '3', 'rec_name': 'مسؤول التوظيف', 'rec_mobile': '0511111111', 'rec_email': 'rec@example.org', 'pass': 'OrgPass#1', 'consent': '1', 'website': ''}, files={'license': ('lic.pdf', PDF, 'application/pdf')})
check('org registered', 'p=opps' in r.url, r.url + flash(r))
r = org.post('index.php?p=opp', {'title': 'منسق برامج', 'field': 'برامج ومشاريع', 'seats': '1', 'place': 'عيون الجواء', 'section': 'any', 'min_qual': 'ثانوية عامة', 'majors': 'إدارة', 'work_type': 'دوام كامل', 'salary': '4000', 'supervisor': 'المشرف', 'closes_at': '', 'tasks': 'تنسيق البرامج ومتابعتها', 'skills': 'الحاسب الإكسل التواصل', 'terms': ''})
check('opp saved (draft, org pending)', 'حُفظت الفرصة' in flash(r), flash(r))
r = org.post('index.php?p=opp', {'title': 'محاسب', 'field': 'مالية ومحاسبة', 'seats': '1', 'place': 'بريدة', 'section': 'any', 'min_qual': 'بكالوريوس', 'majors': 'محاسبة', 'work_type': 'دوام كامل', 'salary': '5000', 'supervisor': '', 'closes_at': '', 'tasks': 'القيود والتقارير', 'skills': 'المحاسبة', 'terms': ''})

# 3) اعتماد الجمعية ونشر الفرص
r = adm.get('index.php?p=orgs'); oid = re.search(r'p=orgview&id=(\d+)', r.text).group(1)
r = adm.post('index.php?p=orgview&id=' + oid, {'act': 'approved'}); check('org approved', 'تم تحديث حالة الجمعية' in flash(r), flash(r))
r = adm.get('index.php?p=opps&st=pending'); ids = re.findall(r'name="id" value="(\d+)"', r.text); check('2 opps pending', len(set(ids)) == 2, ids)
for i in sorted(set(ids)): adm.post('index.php?p=opps', {'id': i, 'to': 'open'}, tokfrom='index.php?p=opps&st=pending')
r = adm.get('index.php?p=opps&st=open'); check('opps open', r.text.count('منشورة') >= 2)
opp1, opp2 = sorted(set(ids), key=int)
ref = re.search(r'ref=([0-9A-F]{6})', org.get('index.php?p=orgprofile').text); check('org ref link shown', bool(ref))

# 4) تسجيل متقدم: أهلية ثم أربع شاشات
def register(name, mobile, email, gender='ذكر', qual='بكالوريوس', ref=None, place='عيون الجواء', major='إدارة أعمال', prefs=('برامج ومشاريع',), exp='2', skills='الحاسب، الإكسل، التواصل'):
    a = U()
    if ref: a.get('index.php?p=apply&ref=' + ref)
    r = a.post('index.php?p=apply&s=0', {'nationality': 'سعودي', 'birth': '2000-05-01', 'qual': qual, 'gosi': '0', 'cr': '0', 'hadaf': '0', 'jadarat': '1'}, tokfrom='index.php?p=apply')
    assert 's=1' in r.url, (r.url, flash(r))
    r = a.post('index.php?p=apply&s=1', {'name': name, 'gender': gender, 'mobile': mobile, 'email': email, 'pin': '123456', 'pin2': '123456', 'consent': '1', 'website': ''})
    assert 's=2' in r.url, (r.url, flash(r))
    r = a.post('index.php?p=apply&s=2', {'place': place, 'major': major, 'school': 'جامعة القصيم', 'grad_year': '2023', 'gpa': '4.2', 'gpa_scale': '5'})
    assert 's=3' in r.url, (r.url, flash(r))
    r = a.s.post(B + 'index.php?p=apply&s=3', data=[('_t', a.tok('index.php?p=apply&s=3')), ('exp_years', exp), ('exp_text', 'عمل تطوعي'), ('skills', skills)] + [('prefs[]', p) for p in prefs])
    assert 's=4' in r.url, (r.url, flash(r))
    r = a.post('index.php?p=apply&s=4', {}, files={'cv': ('cv.pdf', PDF, 'application/pdf'), 'cert': ('cert.png', PNG, 'image/png')})
    return a, r

r0 = U().post('index.php?p=apply&s=0', {'nationality': 'سعودي', 'birth': '2000-05-01', 'qual': 'بكالوريوس', 'gosi': '1', 'cr': '0', 'hadaf': '0', 'jadarat': '0'}, tokfrom='index.php?p=apply')
check('ineligible (GOSI) stopped at gate', 'لا تنطبق عليك شروط البرنامج' in r0.text and 'التأمينات' in r0.text)
a1, r = register('محمد بن عبدالله بن صالح الحربي', '0522222221', 'm.harbi@example.org')
check('applicant 1 submitted', 'p=me' in r.url and 'بانتظار الفرز' in r.text, r.url + flash(r))
a2, r = register('سارة أحمد علي المطيري', '0522222222', 'sara@example.org', gender='أنثى', qual='بكالوريوس', place='بريدة', major='محاسبة', prefs=('مالية ومحاسبة', 'إدارة وسكرتارية'), exp='0', skills='المحاسبة')
check('applicant 2 submitted', 'p=me' in r.url)
a3, r = register('خالد فهد ناصر العتيبي', '0522222223', 'khalid@example.org', ref=ref.group(1), qual='ثانوية عامة', major='عام', exp='0', skills='')
check('applicant 3 (direct track) submitted', 'p=me' in r.url)

# 5) الفرز
r = adm.get('index.php?p=applicants&st=pending'); aids = sorted(set(re.findall(r'p=applicant&id=(\d+)', r.text)), key=int); check('3 pending', len(aids) == 3, aids)
A1, A2, A3 = aids
for i in aids:
    r = adm.post('index.php?p=applicant&id=' + i, {'act': 'screen', 'to': 'eligible', 'note': ''})
check('screened eligible', 'سُجّلت نتيجة الفرز' in flash(r), flash(r))
r = a1.get('index.php?p=me'); check('applicant sees assessments block', 'المقاييس المهنية' in r.text and 'لم يبدأ' in r.text and 'ابدأ المقياس' in r.text)

r = a1.get('index.php?p=notif'); check('stage notifications', 'بدأت مرحلة «التسجيل والأهلية»' in r.text and 'وبدأت مرحلة «التقييم المهني والمواءمة»' in r.text)
r = adm.get('index.php?p=assess&tab=sources'); check('apps script shown', 'onFormSubmit' in r.text and 'hook.php?k=' in r.text)
check('logo served', adm.get('assets/logo.jpg').status_code == 200)

# 6) المقاييس: استقبال مباشر JSON، واستيراد CSV، ومحاولة سابقة، واسم مقارب، ووارد غير مطابق
hook = re.search(r'hook\.php\?k=([0-9a-f]+)', adm.get('index.php?p=assess&tab=sources').text).group(1)
def hol(vals): return [str(v) for v in vals]
ans_new = [0] * 30
for q in (6, 13, 14, 20, 24): ans_new[q - 1] = 9      # S
for q in (4, 10, 17, 27, 28): ans_new[q - 1] = 8      # E
for q in (5, 21, 22, 25, 30): ans_new[q - 1] = 5      # C
ans_old = [3] * 30
r = requests.post(B + 'hook.php?k=' + hook + '&t=holland', json=[{'email': 'm.harbi@example.org', 'time': '2026-11-01 10:00:00', 'answers': hol(ans_old)}, {'email': 'M.Harbi@Example.org', 'time': '2026-12-20 09:30:00', 'answers': hol(ans_new)}])
check('hook holland: 2 new', r.status_code == 200 and r.json().get('new') == 2, r.text)
r = requests.post(B + 'hook.php?k=' + hook + '&t=holland', json={'email': 'm.harbi@example.org', 'time': '2026-12-20 09:30:00', 'answers': hol(ans_new)})
check('hook duplicate ignored', r.json().get('dup') == 1, r.text)
check('hook bad token refused', requests.post(B + 'hook.php?k=bad&t=holland', json={}).status_code == 403)
disc_rows = ['Timestamp,Email Address,' + ','.join('س%d' % i for i in range(1, 45))]
disc_rows.append('12/21/2026 14:05:00,m.harbi@example.org,' + ','.join(str(5 if i % 4 == 2 else (3 if i % 4 == 3 else 1)) for i in range(1, 45)))   # I ثم S
disc_rows.append('12/21/2026 15:00:00,sara@example.org,' + ','.join(str(5 if i % 4 == 0 else 2) for i in range(1, 45)))                                   # C
disc_rows.append('12/21/2026 16:00:00,ghost@example.org,' + ','.join('2' for i in range(1, 45)))                                                         # غير مطابق
r = adm.post('index.php?p=assess&tab=sources', {'act': 'upload', 'tool': 'disc'}, files={'csv': ('disc.csv', '\n'.join(disc_rows).encode('utf-8-sig'), 'text/csv')})
check('disc csv: 3 new', 'جديد 3' in flash(r), flash(r))
her = ['طابع زمني,الاسم,' + ','.join('q%d' % i for i in range(1, 57))]
HK = {'A': [1,3,9,13,17,22,26,29,37,38,46,50,51,56], 'B': [6,10,15,18,20,23,27,34,35,39,42,44,47,53], 'C': [2,4,7,11,19,21,24,28,30,32,43,49,52,55], 'D': [5,8,12,14,16,25,31,33,36,40,41,45,48,54]}
def hrow(yes): return ','.join('نعم' if i in yes else 'لا' for i in range(1, 57))
her.append('2026/12/22 10:00:00,محمد عبدالله صالح الحربي,' + hrow(set(HK['C'][:12] + HK['A'][:7])))   # اسم مقارب (بدون بن): C=12, A=7
her.append('2026/12/22 11:00:00,سارة أحمد علي المطيري,' + hrow(set(HK['B'][:13] + HK['A'][:12])))            # اسم مطابق: B=13, A=12
r = adm.post('index.php?p=assess&tab=sources', {'act': 'upload', 'tool': 'herrmann'}, files={'csv': ('h.csv', '\n'.join(her).encode('utf-8'), 'text/csv')})
check('herrmann csv: 2 new', 'جديد 2' in flash(r), flash(r))
r = requests.post(B + 'hook.php?k=' + hook + '&t=holland', json={'email': 'sara@example.org', 'time': '2026-12-22 12:00:00', 'scores': {'R': 10, 'I': 30, 'A': 12, 'S': 20, 'E': 15, 'C': 44}})
check('hook scores payload', r.json().get('new') == 1, r.text)
r = adm.get('index.php?p=applicant&id=' + A1)
check('A1 holland adopted newest = SEC', re.search(r'<b dir="ltr">SEC</b>(?:(?!</div>).)*معتمدة', r.text, re.S) is not None)
check('A1 older attempt kept', 'محاولة سابقة' in r.text)
check('A1 disc top IS', '<b dir="ltr">IS</b>' in r.text)
check('A1 herrmann matched by name -> CA', '<b dir="ltr">CA</b>' in r.text, re.findall(r'<b dir="ltr">(\w+)</b>', r.text))
check('A1 status assessed', 'نتائج معتمدة' in r.text)
r = adm.get('index.php?p=assess&tab=inbox'); check('inbox shows unmatched ghost', 'ghost@example.org' in r.text)
r = requests.post(B + 'hook.php?k=' + hook + '&t=herrmann', json={'name': 'خالد فهد العتيبي', 'time': '2026-12-23 08:00:00', 'scores': {'A': 3, 'B': 9, 'C': 6, 'D': 2}})
r = adm.get('index.php?p=assess&tab=inbox'); check('fuzzy name linked for review', 'ربط باسم مقارب يحتاج إلى تأكيد (1)' in r.text and 'خالد فهد ناصر العتيبي' in r.text, r.text[r.text.find('ربط باسم'):][:200])
r = adm.get('index.php?p=applicant&id=' + A2); check('A2 holland CIS + herrmann by exact name', '<b dir="ltr">CIS</b>' in r.text and '<b dir="ltr">BA</b>' in r.text, re.findall(r'<b dir="ltr">(\w+)</b>', r.text))
rid = re.search(r'name="rid" value="(\d+)"(?:(?!</form>).)*اعتماد هذه المحاولة', r.text, re.S)
r1 = adm.get('index.php?p=applicant&id=' + A1); old = re.findall(r'name="rid" value="(\d+)">\s*<button class="btn sm ghost" name="act" value="adopt">اعتماد هذه المحاولة', r1.text)
check('older attempt can be adopted', len(old) == 1, old)
r = adm.post('index.php?p=applicant&id=' + A1, {'act': 'adopt', 'rid': old[0]}); check('adopt older + lock', 'معتمدة ومثبّتة' in r.text, flash(r))
newer = re.findall(r'name="rid" value="(\d+)">\s*<button class="btn sm ghost" name="act" value="adopt">اعتماد هذه المحاولة', r.text)
r = adm.post('index.php?p=applicant&id=' + A1, {'act': 'adopt', 'rid': newer[0]}); check('re-adopt newest', '<b dir="ltr">SEC</b>' in r.text)

# 7) المواءمة والترشيح والبث
r = adm.get('index.php?p=match&opp=' + opp1); check('match lists A1 with score', 'الحربي' in r.text and 'نقطة' in r.text)
sc = re.search(r'الحربي</a> <span class="bdg[^"]*">([\d.]+) نقطة', r.text); check('A1 score > 60', sc and float(sc.group(1)) > 60, sc and sc.group(1))
check('A2 (min qual ok) but women? listed too', 'المطيري' in r.text)
r = adm.post('index.php?p=match&opp=' + opp1, {'aid': A1}); check('nominated A1', 'رُشِّح' in flash(r), flash(r))
r = org.get('index.php?p=org'); check('org sees nothing before consent', 'الحربي' not in r.text and 'مرشح رقم' not in r.text)
r = a1.get('index.php?p=mynoms'); check('applicant sees nomination, org masked', 'منسق برامج' in r.text and 'تظهر بعد قبول الجمعية' in r.text and 'جمعية الاختبار' not in r.text)
nid = re.search(r'name="id" value="(\d+)"', r.text).group(1)
r = a1.post('index.php?p=mynoms', {'id': nid, 'act': 'yes', 'reason': ''}); check('applicant consented', 'تمت موافقتك' in flash(r), flash(r))
r = org.get('index.php?p=org'); check('org sees masked card', 'مرشح رقم ' + nid in r.text and 'الحربي' not in r.text)
r = org.get('index.php?p=nom&id=' + nid); check('card masked: no name/mobile/email/files', 'الحربي' not in r.text and '0522222221' not in r.text and 'm.harbi' not in r.text and 'p=file' not in r.text and 'نتائج المقاييس المعتمدة' in r.text)
fid = re.search(r'p=file&id=(\d+)', adm.get('index.php?p=applicant&id=' + A1).text).group(1)
check('org cannot open applicant file before prelim', org.get('index.php?p=file&id=' + fid).status_code == 403)
check('org cannot print F04 before prelim', org.get('index.php?p=print&doc=F04&id=' + nid).status_code == 403)
r = org.post('index.php?p=nom&id=' + nid, {'act': 'prelim', 'reason': ''}); check('org prelim accept -> contacts revealed', 'الحربي' in r.text and '0522222221' in r.text, flash(r))
check('org can open file after prelim', org.get('index.php?p=file&id=' + fid).status_code == 200)
r = a1.get('index.php?p=mynoms'); check('applicant sees org contact', 'جمعية الاختبار' in r.text and '0511111111' in r.text)
r = org.post('index.php?p=nom&id=' + nid, {'act': 'schedule', 'at': '2026-12-28T10:00', 'place': 'مقر الجمعية'}); check('interview scheduled', 'حُفظ موعد المقابلة' in flash(r), flash(r))
ev = {'act': 'evaluate', 'recommend': 'accept', 'evaluator': 'لجنة المقابلات', 'notes': 'مناسب'}; ev.update({'c%d' % i: '4' for i in range(6)}); ev['c0'] = '5'
r = org.post('index.php?p=nom&id=' + nid, ev); check('interview evaluated 83.3%', '83.3' in flash(r), flash(r))
# ترشيح ثانٍ نشط يُغلق عند القبول
r = adm.post('index.php?p=applicant&id=' + A1, {'act': 'nominate', 'opp': opp2}); check('second nomination blocked by min qual? (bachelor ok) -> nominated', 'تم الترشيح' in flash(r), flash(r))
r = org.post('index.php?p=nom&id=' + nid, {'act': 'accept', 'reason': ''}); check('accepted', 'سُجّل قرار القبول' in flash(r), flash(r))
r = adm.get('index.php?p=applicant&id=' + A1); check('A1 accepted + other nomination closed', 'مقبول' in r.text and 'أُغلق لقبوله في جهة أخرى' in r.text)
r = adm.get('index.php?p=opps&st=filled'); check('opp filled', 'منسق برامج' in r.text)

# 8) المسار المباشر
r = adm.post('index.php?p=applicant&id=' + A3, {'act': 'nominate', 'opp': opp1}); check('direct: filled opp refused', 'غير منشورة' in flash(r), flash(r))
adm.post('index.php?p=opps', {'id': opp1, 'to': 'open'}, tokfrom='index.php?p=opps&st=filled')
r = adm.post('index.php?p=applicant&id=' + A3, {'act': 'nominate', 'opp': opp1}); check('direct track -> straight to interview', 'أُحيل إلى مقابلة جمعيته مباشرة' in flash(r), flash(r))
r = org.get('index.php?p=org'); check('org sees direct candidate by name', 'العتيبي' in r.text)
r = adm.post('index.php?p=applicant&id=' + A2, {'act': 'nominate', 'opp': opp2}); nid2 = re.search(r'p=nom&id=(\d+)', r.text).group(1)
r = a2.post('index.php?p=mynoms', {'id': nid2, 'act': 'no', 'reason': 'بعيد عن السكن'}); check('applicant decline', 'سُجّل اعتذارك' in flash(r), flash(r))
r = adm.get('index.php?p=applicant&id=' + A2); check('A2 back to assessed? (needs 3 tools: has disc, holland, herrmann)', 'نتائج معتمدة' in r.text, re.findall(r'class="bdg[^"]*">([^<]+)<', r.text)[:4])

# 8ب) المقاييس داخل المنصة: التعريف والمدة، حفظ التقدّم، رفض الإجابات النمطية، النتيجة الفورية، والتقرير
r = a3.get('index.php?p=test&t=holland'); check('test intro: count + duration + start', 'ابدأ المقياس' in r.text and '<b>30</b>' in r.text and 'تقريبًا' in r.text)
def take(u, tool, n, per, val):
    r = u.post('index.php?p=test&t=' + tool, {'act': 'start'}, tokfrom='index.php?p=test&t=' + tool)
    pages = -(-n // per)
    for pg in range(1, pages + 1):
        d = {'act': 'save', 'pg': str(pg), 'go': 'next'}
        for i in range((pg - 1) * per, min(n, pg * per)): d['q[%d]' % i] = str(val(i))
        r = u.post('index.php?p=test&t=' + tool, d, tokfrom='index.php?p=test&t=%s&pg=%d' % (tool, pg))
    return r
r = a3.post('index.php?p=test&t=holland', {'act': 'start'}, tokfrom='index.php?p=test&t=holland'); check('test started -> page 1 with progress', 'pg=1' in r.url and 'الصفحة 1 من 5' in r.text and 'class="prog"' in r.text)
d = {'act': 'save', 'pg': '1', 'go': 'next'}; d.update({'q[%d]' % i: '7' for i in range(5)})
r = a3.post('index.php?p=test&t=holland', d, tokfrom='index.php?p=test&t=holland&pg=1'); check('missing answer keeps page', 'pg=1' in r.url and 'بقيت عبارات' in flash(r), r.url + flash(r))
d['q[5]'] = '7'; r = a3.post('index.php?p=test&t=holland', d, tokfrom='index.php?p=test&t=holland&pg=1'); check('page saved -> page 2', 'pg=2' in r.url and '6 من 30' in r.text, r.url)
r = a3.get('index.php?p=test&t=holland'); check('draft resumes', 'أكمل من حيث توقفت' in r.text and 'أجبت عن 6 من 30' in r.text)
r = a3.get('index.php?p=me'); check('me shows draft progress', 'جارٍ: 20%' in r.text and 'أكمل المقياس' in r.text)
r = take(a3, 'holland', 30, 6, lambda i: 5); check('flat answers rejected', 'الإجابة نفسها' in flash(r), flash(r))
SK = {'S': [6, 13, 14, 20, 24], 'E': [4, 10, 17, 27, 28]}
r = take(a3, 'holland', 30, 6, lambda i: 9 if i + 1 in SK['S'] else (7 if i + 1 in SK['E'] else 2)); check('holland done -> instant result SE..', 'view=result' in r.url and 'الرمز' in r.text and '>SE' in r.text and 'تقدّمك في المقاييس' in r.text, r.url + flash(r))
r = a3.get('index.php?p=notif'); check('per-test progress notification', re.search(r'أتممت مقياس هولاند: \d من 3', r.text) is not None)
r = take(a3, 'disc', 44, 8, lambda i: 5 if i % 4 == 2 else (3 if i % 4 == 1 else 1)); check('disc done: primary S then I', 'view=result' in r.url and '>SI<' in r.text, r.url + flash(r))
r = take(a3, 'herrmann', 56, 8, lambda i: 1 if (i + 1) in HK['C'] or (i + 1) in HK['B'][:6] else 0); check('herrmann done: C dominant', 'view=result' in r.url and 'تفضيل أحادي' in r.text and 'تقريري المهني PDF' in r.text, r.url + flash(r))
r = a3.get('index.php?p=me'); check('me: 3 of 3 + report button', '3 من 3' in r.text and 'تقريري المهني PDF' in r.text)
r = a3.get('index.php?p=notif'); check('report ready notification', 'تقريرك المهني جاهز' in r.text)
r = a3.get('index.php?p=report'); open('/tmp/athar_run/report.pdf', 'wb').write(r.content)
check('report is a PDF', r.status_code == 200 and r.headers.get('Content-Type') == 'application/pdf' and r.content[:5] == b'%PDF-', r.status_code)
try:
    from pypdf import PdfReader
    pr = PdfReader(io.BytesIO(r.content)); check('report is exactly one A4 page', len(pr.pages) == 1 and abs(float(pr.pages[0].mediabox.width) - 595.28) < 1, len(pr.pages))
except ImportError: pass
check('staff can open applicant report', adm.get('index.php?p=report&id=' + A3).content[:5] == b'%PDF-')
r = adm.post('index.php?p=report&id=' + A3, {'act': 'mail'}, tokfrom='index.php?p=applicant&id=' + A3); check('mail off -> clear message', 'تعذّر الإرسال' in flash(r), flash(r))
r = adm.get('index.php?p=applicant&id=' + A3); check('staff sees platform attempts', 'داخل المنصة' in r.text and 'تقرير المقاييس PDF' in r.text)

# 9) الصلاحيات
check('applicant blocked from staff page', a1.get('index.php?p=applicants').status_code == 403)
check('applicant blocked from other applicant print', a1.get('index.php?p=print&doc=F02&id=' + A2).status_code == 403)
check('applicant own F02 ok', a1.get('index.php?p=print&doc=F02&id=' + A1).status_code == 200)
check('org blocked from talent', org.get('index.php?p=talent').status_code == 403)
check('anonymous redirected to login', 'p=login' in U().get('index.php?p=dash').url)
check('csrf required', adm.s.post(B + 'index.php?p=users', data={'act': 'add'}).status_code == 400)
check('internal dirs: config not served as text', 'driver' not in requests.get(B + 'app/config.php').text)

# 10) مستخدم مطّلع
r = adm.post('index.php?p=users', {'act': 'add', 'name': 'شريك مطّلع', 'mobile': '0533333333', 'email': '', 'urole': 'viewer', 'pass': 'Viewer#2026'}); check('viewer added', 'أُضيف المستخدم' in flash(r), flash(r))
vw = U(); r = vw.login('0533333333', 'Viewer#2026'); check('viewer dashboard', 'p=dash' in r.url)
r = vw.get('index.php?p=talent&m=qual_exp'); check('viewer talent: counts, no names', 'شبكة المربعات التسعة' in r.text and 'الحربي' not in r.text and 'المطيري' not in r.text)
check('viewer blocked from applicant', vw.get('index.php?p=applicant&id=' + A1).status_code == 403)

# 11) المواهب والوثائق والتصدير
for m in ('perf_pot', 'merit_fit', 'iv_match', 'ready_commit', 'qual_exp'):
    r = adm.get('index.php?p=talent&m=' + m); n = re.search(r'ن=(\d+) من (\d+)', r.text)
    check('talent %s renders (n=%s)' % (m, n.group(1) if n else '?'), r.status_code == 200 and n is not None and 'class="nine"' in r.text)
r = adm.get('index.php?p=talent&m=perf_pot'); check('perf_pot places A1 (has interview)', 'الحربي' in r.text.split('بيانات ناقصة لهذه الطريقة')[0])
for d, i in (('F01', oid), ('F02', A1), ('F03', opp1), ('F04', nid), ('F05', nid), ('L01', nid), ('L02', A1), ('L03', nid), ('R01', A1), ('R02', '0&m=all'), ('R03', '0'), ('R04', '0')):
    r = adm.get('index.php?p=print&doc=%s&id=%s' % (d, i)); ref_ = re.search(r'dir="ltr">(%s/2026/\d{4})<' % d, r.text)
    check('print %s (ref %s)' % (d, ref_.group(1) if ref_ else None), r.status_code == 200 and ref_ is not None and 'class="sheet' in r.text, r.text[:200])
check('R02 all = 5 sheets', adm.get('index.php?p=print&doc=R02&m=all').text.count('<section class="sheet') == 5)
for x in ('applicants', 'orgs', 'opps', 'noms', 'talent'):
    r = adm.get('index.php?p=reports&x=' + x); check('export ' + x, r.status_code == 200 and r.content[:3] == b'\xef\xbb\xbf' and r.text.count('\n') >= 2, r.text[:100])
r = adm.get('index.php?p=reports&x=backup'); z = zipfile.ZipFile(io.BytesIO(r.content)); check('backup zip has db + uploads', 'db/applicants.json' in z.namelist() and any(n.startswith('uploads/') for n in z.namelist()), z.namelist()[:5])
r = adm.get('index.php?p=dash'); check('dashboard tiles', 'نسبة الأهلية' in r.text and 'ن=3' in r.text)
r = adm.post('index.php?p=settings', {k: v for k, v in dict(site_name='منصة أثر', owner_name='مؤسسة المجمع للخدمة المجتمعية بمحافظة عيون الجواء', program_name='برنامج التدريب المبتدئ بالتوظيف', signer_name='', signer_title='مدير البرنامج', mail_from='', places='عيون الجواء\nبريدة', fields='برامج ومشاريع\nمالية ومحاسبة\nإدارة وسكرتارية', criteria='أ\nب', privacy='نص', w_geo='25', w_qual='25', w_pref='20', w_assess='20', w_skill='10', max_noms='3', sla_screen='5', sla_org='5', sla_consent='3', box_lo='50', box_hi='75', elig_age='18', upload_mb='5', elig_saudi='1', elig_gosi='1', elig_cr='1', elig_hadaf='1').items()}, files={'logo': ('logo.png', PNG, 'image/png')})
check('settings saved + logo', 'حُفظت الإعدادات' in flash(r), flash(r))
check('logo appears in print header', re.search(r'<div class="lh"><img src="index.php\?p=file', adm.get('index.php?p=print&doc=F02&id=' + A1).text) is not None)
r = adm.get('index.php?p=audit'); check('audit log has entries', r.text.count('<tr>') > 20)
r = adm.get('index.php?p=notif'); check('admin notifications', 'قرار قبول' in r.text)
# تسجيل الدخول والقفل
x = U()
for i in range(5): r = x.login('0522222221', 'wrong')
r = x.login('0522222221', '123456'); check('lockout after 5 failures', 'محاولات كثيرة' in flash(r), flash(r))

print('\n%d failed' % len(fails), fails)
sys.exit(1 if fails else 0)
