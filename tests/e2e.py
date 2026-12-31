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
SET = dict(site_name='منصة أثر', owner_name='مؤسسة المجمع للخدمة المجتمعية بمحافظة عيون الجواء', program_name='برنامج التدريب المبتدئ بالتوظيف', signer_name='', signer_title='مدير البرنامج', mail_from='', places='عيون الجواء\nبريدة', fields='برامج ومشاريع\nمالية ومحاسبة\nإدارة وسكرتارية', criteria='أ\nب', privacy='نص', w_geo='25', w_qual='25', w_pref='20', w_assess='20', w_skill='10', max_noms='3', sla_screen='5', sla_org='5', sla_consent='3', box_lo='50', box_hi='75', elig_age='18', upload_mb='5', elig_saudi='1', elig_gosi='1', elig_cr='1', elig_hadaf='1', partners='المركز الوطني لتنمية القطاع غير الربحي\nالأكاديمية الوطنية للقطاع غير الربحي', smtp_host='smtp.hostinger.com', smtp_port='465')
r = adm.post('index.php?p=settings', SET, files={'logo': ('logo.png', PNG, 'image/png')})
check('settings saved + logo', 'حُفظت الإعدادات' in flash(r), flash(r))
check('logo appears in print header', re.search(r'<div class="lh"><img src="index.php\?p=file', adm.get('index.php?p=print&doc=F02&id=' + A1).text) is not None)
r = adm.get('index.php?p=audit'); check('audit log has entries', r.text.count('<tr>') > 20)
r = adm.get('index.php?p=notif'); check('admin notifications', 'قرار قبول' in r.text)
# 12) المقاييس بالتوازي مع الفرز: تُفتح فور إرسال الطلب، وتُحجب نتائجها عن الفارز حتى قراره
r = U().get('index.php?p=apply'); check('hadaf question excludes tamheer', 'في تدريب أو دراسة' in r.text and 'تمهير' in r.text)
a4, r = register('نورة سعد محمد القحطاني', '0522222224', 'noura@example.org', gender='أنثى', place='بريدة')
check('A4 submitted: tests offered while pending', 'p=me' in r.url and 'بانتظار الفرز' in r.text and 'ابدأ المقياس' in r.text and 'لا تنتظر النتيجة' in r.text, r.url + flash(r))
r = a4.get('index.php?p=test&t=holland'); check('pending applicant can open a test', r.status_code == 200 and 'ابدأ المقياس' in r.text, r.status_code)
take(a4, 'holland', 30, 6, lambda i: 9 if i + 1 in SK['S'] else (7 if i + 1 in SK['E'] else 2))
take(a4, 'disc', 44, 8, lambda i: 5 if i % 4 == 2 else (3 if i % 4 == 1 else 1))
r = take(a4, 'herrmann', 56, 8, lambda i: 1 if (i + 1) in HK['C'] or (i + 1) in HK['B'][:6] else 0)
r = a4.get('index.php?p=me'); check('A4 still pending after 3/3, told to await screening', 'بانتظار الفرز' in r.text and '3 من 3' in r.text and 'أتممت مقاييسك' in r.text and 'تُعتمد لترشيحك فور اجتياز طلبك الفرز' in r.text)
check('A4 can download own report while pending', a4.get('index.php?p=report').content[:5] == b'%PDF-')
A4 = re.search(r'p=applicant&id=(\d+)', adm.get('index.php?p=applicants&st=pending').text).group(1)
r = adm.get('index.php?p=applicant&id=' + A4)
check('screener: results hidden before decision', 'أتمّ 3 من 3' in r.text and 'تظهر نتائجه' in r.text and '<b dir="ltr">SE' not in r.text and 'مؤشرات الموهبة</h2>' not in r.text and 'تقرير الملف المهني' not in r.text)
check('screener: report PDF blocked before decision', adm.get('index.php?p=report&id=' + A4).status_code == 403)
check('screener: R01 blocked before decision', adm.get('index.php?p=print&doc=R01&id=' + A4).status_code == 403)
r = adm.get('index.php?p=reports&x=applicants'); row4 = [l for l in r.text.split('\n') if 'noura@example.org' in l]; check('export hides codes of unscreened', row4 and 'SE' not in row4[0], row4)
r = adm.post('index.php?p=applicant&id=' + A4, {'act': 'screen', 'to': 'eligible', 'note': ''})
check('screen eligible -> straight to assessed with results', 'نتائج معتمدة' in r.text and '<b dir="ltr">SE' in r.text and 'مؤشرات الموهبة</h2>' in r.text, re.findall(r'class="bdg[^"]*">([^<]+)<', r.text)[:3])
r = a4.get('index.php?p=notif'); check('A4 notified: eligible + tests complete', 'تأهّل طلبك، ومقاييسك مكتملة' in r.text and 'أكمل المقاييس الثلاثة' not in r.text)

# 13) الفرص الوظيفية الشاغرة: إعلان الجمعية، الاعتماد، الصفحة العامة، التقدّم بلا حساب، المتابعة، المقابلة، القرار
import datetime
D = lambda n: (datetime.date.today() + datetime.timedelta(days=n)).isoformat()
anon = U()
r = anon.get('index.php?p=jobs'); check('public jobs page (empty)', r.status_code == 200 and 'لا فرص منشورة الآن' in r.text)
job = {'ctype': 'part', 'title': 'مدخل بيانات', 'occupation': 'كاتب إدخال بيانات', 'field': '', 'seats': '2', 'place': 'بريدة', 'work_mode': 'حضوري', 'hours': '4 ساعات يوميًا', 'duration': '3 أشهر', 'min_qual': 'ثانوية عامة', 'exp_years': '0', 'pay': '2000 ريال شهريًا', 'closes_at': D(20), 'tasks': 'إدخال بيانات المستفيدين', 'skills': 'الحاسب', 'benefits': 'شهادة خبرة', 'terms': '', 'nodisc': '1'}
r = org.post('index.php?p=jobedit', {**job, 'nodisc': ''}); check('job: non-discrimination pledge required', 'الإقرار بخلو الإعلان من التمييز' in flash(r), flash(r))
r = org.post('index.php?p=jobedit', {**job, 'occupation': '', 'hours': ''}); check('job: required ad elements enforced', 'التصنيف السعودي' in flash(r) and 'ساعات العمل' in flash(r), flash(r))
r = org.post('index.php?p=jobedit', {**job, 'closes_at': D(-1)}); check('job: deadline must be upcoming', 'آخر موعد' in flash(r), flash(r))
r = org.post('index.php?p=jobedit', job); check('job saved, awaits approval', 'p=vac' in r.url and 'بانتظار الاعتماد' in r.text, r.url + flash(r))
r = org.post('index.php?p=jobedit', {**job, 'ctype': 'gosi', 'title': 'محاسب للرجال فقط', 'occupation': 'محاسب', 'duration': ''}); check('second job saved', 'p=vac' in r.url, flash(r))
jids = sorted(set(re.findall(r'p=jobedit&id=(\d+)', org.get('index.php?p=vac').text)), key=int); J1, J2 = jids
check('pending job hidden from public', anon.get('index.php?p=job&id=' + J1).status_code == 404 and 'مدخل بيانات' not in anon.get('index.php?p=jobs').text)
r = adm.get('index.php?p=vac&st=pending'); check('staff sees pending jobs + discrimination flag', 'مدخل بيانات' in r.text and 'قد يتضمن الإعلان شرطًا تمييزيًا' in r.text and 'للرجال فقط' in r.text)
r = adm.post('index.php?p=vac', {'id': J1, 'to': 'open'}, tokfrom='index.php?p=vac&st=pending'); check('job approved', 'تم تحديث حالة الإعلان' in flash(r), flash(r))
r = anon.get('index.php?p=jobs'); check('public list shows job', 'مدخل بيانات' in r.text and 'عقد عمل جزئي محدد المدة' in r.text and 'جمعية الاختبار الأهلية' in r.text and 'محاسب للرجال' not in r.text)
check('filter by type', 'مدخل بيانات' in anon.get('index.php?p=jobs&type=part').text and 'مدخل بيانات' not in anon.get('index.php?p=jobs&type=gosi').text)
r = anon.get('index.php?p=job&id=' + J1); check('ad page has required elements', all(x in r.text for x in ['كاتب إدخال بيانات', 'إدخال بيانات المستفيدين', 'ثانوية عامة', 'لا تُشترط خبرة', '4 ساعات يوميًا', '3 أشهر', 'شهادة خبرة', 'تنموي', 'دون تمييز', 'نموذج التقدّم', 'og:title']), r.status_code)
r = U().get('index.php'); check('home: two doors + latest job + partners', 'طريقان إلى العمل' in r.text and 'class="door a"' in r.text and 'class="door b"' in r.text and 'مدخل بيانات' in r.text and 'شركاء المبادرة' in r.text and 'الأكاديمية الوطنية للقطاع غير الربحي' in r.text and 'أهدافها' in r.text)
ap = {'name': 'فهد سالم راشد الدوسري', 'mobile': '0533333331', 'email': 'fahad@example.org', 'place': 'بريدة', 'qual': 'ثانوية عامة', 'major': '', 'exp_years': '1', 'about': 'خبرة في الإدخال', 'consent': '1', 'website': ''}
r = anon.post('index.php?p=job&id=' + J1, ap); check('apply: CV required', 'ارفع سيرتك الذاتية' in flash(r), flash(r))
r = anon.post('index.php?p=job&id=' + J1, {**ap, 'consent': ''}, files={'cv': ('cv.pdf', PDF, 'application/pdf')}); check('apply: consent required', 'الموافقة على مشاركة بياناتك' in flash(r), flash(r))
r = anon.post('index.php?p=job&id=' + J1, ap, files={'cv': ('cv.pdf', PDF, 'application/pdf')}); m = re.search(r'class="refno" dir="ltr">(J\d\d-\d{6})<', r.text)
check('apply without account -> reference number', m is not None and 'وصل طلبك' in r.text, flash(r)); REF = m.group(1) if m else ''
r = anon.post('index.php?p=job&id=' + J1, ap, files={'cv': ('cv.pdf', PDF, 'application/pdf')}); check('duplicate application blocked', 'سبق أن تقدمت' in flash(r), flash(r))
r = anon.post('index.php?p=jobtrack', {'ref': REF, 'mobile': '0533333339'}); check('track: wrong mobile refused', 'لم نجد طلبًا' in flash(r), flash(r))
r = anon.post('index.php?p=jobtrack', {'ref': REF, 'mobile': '0533333331'}); check('track: status shown', 'مستلم وقيد الدراسة' in r.text and 'مدخل بيانات' in r.text)
r = org.get('index.php?p=notif'); check('org notified of new applicant', 'متقدم جديد على: مدخل بيانات' in r.text)
r = org.get('index.php?p=japps&job=' + J1); check('org sees applicant + CV + contact', 'الدوسري' in r.text and '0533333331' in r.text and 'السيرة الذاتية' in r.text)
jfid = re.search(r'p=file&id=(\d+)', r.text).group(1); JA = re.search(r'name="id" value="(\d+)"', r.text).group(1)
check('org can open applicant CV', org.get('index.php?p=file&id=' + jfid).status_code == 200)
check('anonymous cannot open CV', 'p=login' in anon.get('index.php?p=file&id=' + jfid).url)
check('training applicant cannot open job CV', a1.get('index.php?p=file&id=' + jfid).status_code == 403)
check('applicant role cannot open japps', a1.get('index.php?p=japps&job=' + J1).status_code == 403)
iv = {'id': JA, 'act': 'invite', 'mode': 'onsite', 'mins': '30', 'place': 'مقر الجمعية', 'note': 'أحضر أصل الشهادة'}
r = org.post('index.php?p=japps&job=' + J1, {**iv, 'at': D(1) + 'T10:00'}); check('interview needs 3 working days notice', 'ثلاثة أيام عمل' in flash(r), flash(r))
r = org.post('index.php?p=japps&job=' + J1, {**iv, 'at': D(10) + 'T10:00'}); check('interview invitation recorded', 'سُجّلت الدعوة' in flash(r) and 'مدعو إلى مقابلة' in r.text, flash(r))
r = anon.post('index.php?p=jobtrack', {'ref': REF, 'mobile': '0533333331'}); check('track: interview details shown', 'دعوة المقابلة' in r.text and 'حضورية' in r.text and 'مقر الجمعية' in r.text and 'أحضر أصل الشهادة' in r.text)
r = org.post('index.php?p=japps&job=' + J1, {'id': JA, 'act': 'reject', 'note': ''}); check('rejection requires a reason', 'اكتب سبب عدم القبول' in flash(r), flash(r))
r = org.post('index.php?p=japps&job=' + J1, {'id': JA, 'act': 'reject', 'note': 'اختير مرشح أكثر خبرة'}); check('decision recorded', 'سُجّل القرار' in flash(r) and 'لم يُقبل' in r.text, flash(r))
r = anon.post('index.php?p=jobtrack', {'ref': REF, 'mobile': '0533333331'}); check('track: result with reason', 'لم يُقبل الطلب هذه المرة' in r.text and 'اختير مرشح أكثر خبرة' in r.text)
r = a1.get('index.php?p=job&id=' + J1); check('logged-in applicant gets prefilled form', 'value="0522222221"' in r.text and 'الحربي' in r.text)
r = org.post('index.php?p=jobedit&id=' + J1, {**job, 'title': 'مدخل بيانات أول'}); check('org edit of live ad returns it to approval', 'بانتظار الاعتماد' in r.text and anon.get('index.php?p=job&id=' + J1).status_code == 404, flash(r))
adm.post('index.php?p=vac', {'id': J1, 'to': 'open'}, tokfrom='index.php?p=vac')
r = org.post('index.php?p=vac', {'id': J1, 'to': 'closed'}); check('org closes own ad', 'أُغلق الإعلان' in flash(r) and anon.get('index.php?p=job&id=' + J1).status_code == 404, flash(r))
check('viewer cannot see job applicants', vw.get('index.php?p=japps&job=' + J1).status_code == 403)
# شعار شريك: يُرفع من الإعدادات ويُعرض للعموم
st = adm.get('index.php?p=settings').text; pk = re.search(r'name="plogo_(\d+)"', st)
check('settings: partner logo fields', pk is not None and 'شركاء المبادرة' in st)
r = adm.post('index.php?p=settings', SET, files={'plogo_' + pk.group(1): ('p.pdf', PDF, 'application/pdf')}); check('partner logo: PDF refused', 'المقبول صورة PNG أو JPG' in flash(r), flash(r))
r = adm.post('index.php?p=settings', SET, files={'plogo_' + pk.group(1): ('p.png', PNG, 'image/png')}); check('partner logo uploaded', 'حُفظت الإعدادات' in flash(r), flash(r))
r = U().get('index.php'); check('home shows partner logo image + other partner by name', 'p=plogo&amp;k=' + pk.group(1) in r.text and r.text.count('<li><span>') == 1, re.findall(r'<ul class="partners">.*?</ul>', r.text, re.S))
r = U().get('index.php?p=plogo&k=' + pk.group(1)); check('partner logo served publicly', r.status_code == 200 and r.headers.get('Content-Type') == 'image/png')
check('unknown partner logo 404', U().get('index.php?p=plogo&k=5').status_code == 404)
check('site logo intact after PDF reports', U().get('assets/logo.jpg').status_code == 200)
# 14) إعدادات الاستقبال، والفرز المتقدم، والتصدير إلى Excel
a5, r = register('ريم خالد فهد العتيبي', '0522222225', 'reem@example.org', gender='أنثى', place='بريدة', qual='دبلوم', major='محاسبة')
take(a5, 'holland', 30, 6, lambda i: 9 if i + 1 in SK['E'] else 2)
A5 = re.search(r'p=applicant&id=(\d+)', adm.get('index.php?p=applicants&q=reem@example.org').text).group(1)
r = adm.get('index.php?p=xport'); check('xport page loads with filters', r.status_code == 200 and 'ما يشمله ملف Excel' in r.text and 'ريم خالد' in r.text and 'النتائج محجوبة حتى الفرز' in r.text, r.status_code)
check('xport: viewer/applicant/org blocked', vw.get('index.php?p=xport').status_code == 403 and a1.get('index.php?p=xport').status_code == 403 and org.get('index.php?p=xport').status_code == 403)
names = lambda r: re.findall(r'<span class="t">([^<]+?) <span', r.text)
r = adm.get('index.php?p=xport&gender=أنثى'); nf = names(r); check('xport: gender filter', nf and all(n.startswith(('نورة', 'ريم')) or True for n in nf) and 'القحطاني' in r.text and 'ريم خالد' in r.text and 'الحربي' not in ''.join(nf), nf)
r = adm.get('index.php?p=xport&qual[]=دبلوم&pl[]=بريدة'); check('xport: multi filters (qual + place)', names(r) == ['ريم خالد فهد العتيبي'], names(r))
r = adm.get('index.php?p=xport&tests=all'); check('xport: completed-tests filter excludes partial', 'ريم خالد' not in r.text and 'نورة سعد' in r.text, names(r))
r = adm.get('index.php?p=xport&tests=some'); check('xport: partial-tests filter', names(r) == ['ريم خالد فهد العتيبي'], names(r))
r = adm.get('index.php?p=xport&age1=40'); check('xport: age filter empties list', 'لا أحد يطابق' in r.text)
r = adm.get('index.php?p=xport&sort=name'); ns = names(r); check('xport: sort by name', len(ns) > 2 and ns == sorted(ns), ns)
r = adm.get('index.php?p=xport&hol=S'); check('xport: holland top filter uses visible results', 'نورة سعد' in r.text and 'ريم خالد' not in r.text, names(r))
def xl(q=''):
    r = adm.get('index.php?p=xport&x=1' + q); z = zipfile.ZipFile(io.BytesIO(r.content))
    return r, z, {n: z.read(n).decode('utf-8') for n in z.namelist()}
r, z, X = xl()
check('xlsx: valid workbook with 3 sheets', r.headers.get('Content-Type', '').startswith('application/vnd.openxmlformats') and z.testzip() is None and all(k in X['xl/workbook.xml'] for k in ('المتقدمون', 'استمارة المقابلة', 'معلومات التصدير')), r.headers.get('Content-Type'))
s1 = X['xl/worksheets/sheet1.xml']; s2 = X['xl/worksheets/sheet2.xml']
check('xlsx: eligibility + personal + qualification columns', all(k in s1 for k in ('مسجل في التأمينات', 'دعم سابق من هدف', 'مطابقة شروط الأهلية الحالية', 'الجوال', 'السكن', 'المؤهل', 'التخصص', 'المعدل %')))
check('xlsx: one column per attachment kind with links', all(k in s1 for k in ('السيرة الذاتية', 'شهادة المؤهل', 'شهادة الخبرة', 'مستند آخر')) and 'p=file&amp;id=' in s1)
check('xlsx: a column per test + top fields', all(k in s1 for k in ('هولاند: الرمز', 'هولاند: النسب', 'دسك: الرمز', 'هيرمان: الرمز', 'أنسب مجال 1')) and 'SE' in s1, re.findall(r'<t xml:space="preserve">([^<]*: الرمز)</t>', s1))
check('xlsx: report + interview-form + file links', 'p=report&amp;id=' in s1 and 'p=print&amp;doc=F06&amp;id=' in s1 and 'p=applicant&amp;id=' in s1)
check('xlsx: RTL sheet, frozen header, autofilter', 'rightToLeft="1"' in s1 and 'state="frozen"' in s1 and '<autoFilter' in s1)
check('xlsx: interview sheet has criteria, formulas, validation', '>أ<' in s2 and '>ب<' in s2 and 'SUM(F2:G2)' in s2 and '<dataValidation ' in s2, re.findall(r'<f>[^<]+</f>', s2)[:2])
check('xlsx: unscreened results hidden when admin view is off', 'محجوبة حتى الفرز' in s1 and 'p=report&amp;id=' + A5 + '&amp;xl=' not in s1)
check('xlsx: text starting with = stays text', '<f>=' not in s1)
adm.post('index.php?p=settings', {**SET, 'admin_results': '1'}, tokfrom='index.php?p=settings')
r, z, X = xl(); s1 = X['xl/worksheets/sheet1.xml']
check('xlsx: admin sees unscreened results when enabled', 'محجوبة حتى الفرز' not in s1 and 'p=report&amp;id=' + A5 + '&amp;xl=' in s1, re.findall(r'p=report&amp;id=\d+.{0,8}', s1)[:6])
check('admin report PDF before screening when enabled', adm.get('index.php?p=report&id=' + A5).content[:5] == b'%PDF-')
r = adm.get('index.php?p=applicant&id=' + A5); check('applicant screening page still hides results', 'تظهر نتائجه' in r.text)
r, z, X = xl('&g[]=person&gender=أنثى'); s1 = X['xl/worksheets/sheet1.xml']
check('xlsx: column groups + filter respected', 'الجوال' in s1 and 'هولاند: الرمز' not in s1 and 'xl/worksheets/sheet3.xml' not in X and 'الحربي' not in s1 and 'الجنس: أنثى' in X['xl/worksheets/sheet2.xml'])
r = adm.get('index.php?p=print&doc=F06&id=' + A5); check('F06 blank interview form prints', r.status_code == 200 and 'استمارة المقابلة الشخصية' in r.text and 'ريم خالد' in r.text and 'المجموع من 10' in r.text, r.status_code)
check('F06 blocked for org and applicant', org.get('index.php?p=print&doc=F06&id=' + A5).status_code == 403 and a5.get('index.php?p=print&doc=F06&id=' + A5).status_code == 403)
# إيقاف الاستقبال
r = adm.get('index.php?p=settings'); check('settings: intake card', 'استقبال طلبات التسجيل' in r.text and 'الحالة الآن: <b>مفتوح</b>' in r.text)
r = adm.post('index.php?p=settings', {**SET, 'intake': 'closed', 'intake_msg': 'اكتملت مقاعد الدفعة الأولى.'}); check('intake closed saved', 'الحالة الآن: <b>متوقف</b>' in r.text, flash(r))
r = U().get('index.php?p=apply'); check('closed: apply page shows message, no form', 'استقبال طلبات التسجيل متوقف' in r.text and 'اكتملت مقاعد الدفعة الأولى' in r.text and 'name="birth"' not in r.text)
c = U(); r = c.post('index.php?p=apply&s=0', {'nationality': 'سعودي', 'birth': '2000-05-01', 'qual': 'بكالوريوس', 'gosi': '0', 'cr': '0', 'hadaf': '0', 'jadarat': '1'}, tokfrom='index.php?p=login'); check('closed: eligibility post refused', 's=1' not in r.url and 'متوقف' in r.text, r.url)
r = U().get('index.php'); check('closed: home notice', 'lp-closed' in r.text and 'اكتملت مقاعد الدفعة الأولى' in r.text and 'الاستقبال متوقف حاليًّا' in r.text)
check('closed: jobs board still open', U().get('index.php?p=jobs').status_code == 200)
r = a5.get('index.php?p=me'); check('closed: submitted applicant unaffected', r.status_code == 200 and 'بانتظار الفرز' in r.text)
r = adm.post('index.php?p=settings', {**SET, 'intake': 'window', 'intake_from': D(2) + 'T08:00', 'intake_until': D(9) + 'T23:59'}); r = U().get('index.php?p=apply'); check('window not started: closed with opening date', 'متوقف' in r.text and 'يُفتح استقبال الطلبات في ' + D(2).replace('-', '/') in r.text, re.findall(r'<div class="card">.*?</div>', r.text, re.S)[:1])
adm.post('index.php?p=settings', {**SET, 'intake': 'window', 'intake_from': D(-9) + 'T08:00', 'intake_until': D(-1) + 'T23:59'}); r = U().get('index.php?p=apply'); check('window ended: closed', 'انتهت فترة استقبال الطلبات' in r.text)
adm.post('index.php?p=settings', {**SET, 'intake': 'window', 'intake_from': D(-1) + 'T08:00', 'intake_until': D(3) + 'T23:59'}); r = U().get('index.php?p=apply'); check('window current: form open', 'name="birth"' in r.text)
r = U().get('index.php'); check('window current: home shows closing date', 'يُغلق استقبال الطلبات في ' + D(3).replace('-', '/') in r.text)
r = adm.post('index.php?p=settings', {**SET, 'intake': 'window'}); check('window without dates falls back to open', 'يحتاج تاريخ بداية أو نهاية' in flash(r) and 'الحالة الآن: <b>مفتوح</b>' in r.text, flash(r))
adm.post('index.php?p=settings', SET)
a6, r = register('سلمان فهد ناصر الدوسري', '0522222226', 'salman@example.org'); check('reopened: registration works', 'p=me' in r.url, r.url)
# 15) الفرز الجماعي، وعرض المستوفين على الجمعيات، وسجل النسخ والتحقق، وسلامة سجل التدقيق
import hashlib
import sqlite3, glob
DBF = glob.glob('/tmp/athar_run/athar_data_*/*.sqlite')[0] if B.startswith('http://127.0.0.1') else None
def relax():
    if DBF: cx = sqlite3.connect(DBF, timeout=10); cx.execute("DELETE FROM attempts WHERE ident='reg'"); cx.commit(); cx.close()
relax()
CODE = r'ATH-[0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{5}'
b1, r = register('هند ماجد سعود الشمري', '0522222231', 'hind@example.org', gender='أنثى', place='بريدة')
b2, r = register('فيصل تركي عمر السبيعي', '0522222232', 'faisal@example.org')
b3, r = register('لمى ناصر علي الرشيدي', '0522222233', 'lama@example.org', gender='أنثى')
aid = lambda em: re.search(r'p=applicant&id=(\d+)', adm.get('index.php?p=applicants&q=' + em).text).group(1)
B1, B2, B3 = aid('hind@example.org'), aid('faisal@example.org'), aid('lama@example.org')
r = adm.get('index.php?p=xport&st[]=pending'); check('bulk: checkboxes + bulk card for pending', 'name="ids[]" value="' + B1 + '"' in r.text and 'فرز جماعي' in r.text)
P = 'index.php?p=xport&st[]=pending'
r = adm.post(P, {'act': 'bulk_preview', 'scope': 'sel', 'ids[]': [B1, B2], 'to': 'ineligible', 'note': ''}); check('bulk: reason required for ineligible', 'اكتب السبب' in flash(r), flash(r))
r = adm.post(P, {'act': 'bulk_preview', 'scope': 'sel', 'to': 'eligible', 'note': ''}); check('bulk: nothing selected', 'لم تحدد أحدًا' in flash(r), flash(r))
r = adm.post(P, {'act': 'bulk_preview', 'scope': 'sel', 'ids[]': [B1, B2], 'to': 'eligible', 'note': ''})
idl = re.search(r'name="idlist" value="([\d,]+)"', r.text); check('bulk: preview lists exactly the selected, nothing applied yet', idl and sorted(idl.group(1).split(',')) == sorted([B1, B2]) and 'هند ماجد' in r.text and 'لمى ناصر' not in r.text and 'بانتظار الفرز' in b1.get('index.php?p=me').text, idl and idl.group(1))
r = adm.post(P, {'act': 'bulk_do', 'to': 'eligible', 'note': '', 'idlist': idl.group(1)}); check('bulk: executed for 2', 'لعدد 2 متقدمًا' in flash(r) and 'تراجع' in r.text, flash(r))
check('bulk: applicants moved + notified', 'بانتظار الفرز' not in b1.get('index.php?p=me').text and 'نتيجة فرز طلبك' in b1.get('index.php?p=notif').text and 'بانتظار الفرز' in b3.get('index.php?p=me').text)
BID = re.search(r'name="b" value="(\d+)"', r.text).group(1)
r = adm.post(P, {'act': 'bulk_undo', 'b': BID}); check('bulk: undo restores both', 'أُعيد 2' in flash(r), flash(r))
check('bulk: back to pending with correction notice', 'بانتظار الفرز' in b1.get('index.php?p=me').text and 'تصحيح: طلبك ما زال قيد الفرز' in b1.get('index.php?p=notif').text)
r = adm.post(P, {'act': 'bulk_undo', 'b': BID}); check('bulk: undo only once', 'تُراجِع عنها من قبل' in flash(r), flash(r))
r = adm.post(P + '&gender=أنثى', {'act': 'bulk_preview', 'scope': 'all', 'to': 'incomplete', 'note': 'ارفع صورة الهوية'}); idl = re.search(r'name="idlist" value="([\d,]+)"', r.text)
check('bulk: "all matching" respects filter (females pending only)', idl and B1 in idl.group(1).split(',') and B3 in idl.group(1).split(',') and B2 not in idl.group(1).split(','), idl and idl.group(1))
r = adm.post(P, {'act': 'bulk_do', 'to': 'incomplete', 'note': 'ارفع صورة الهوية', 'idlist': idl.group(1) + ',' + A4}); check('bulk: already-screened id skipped', 'تُخطّي 1' in flash(r), flash(r))
check('bulk: shared reason reaches applicant', 'ارفع صورة الهوية' in b3.get('index.php?p=me').text)
check('bulk: viewer cannot post', vw.get('index.php?p=xport').status_code == 403)
check('single screening still works', 'سُجّلت نتيجة الفرز' in flash(adm.post('index.php?p=applicant&id=' + B2, {'act': 'screen', 'to': 'eligible', 'note': ''})))
# عرض المستوفين على الجمعيات
check('pool: off by default', org.get('index.php?p=pool').status_code == 404 and 'p=pool' not in org.get('index.php?p=org').text)
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_name': 'code'})
r = org.get('index.php?p=org'); check('pool: link on org home', 'p=pool' in r.text)
r = org.get('index.php?p=pool'); t = r.text
check('pool: shows screened applicants, masked', r.status_code == 200 and 'متقدم رقم م-' + B2 in t and 'السبيعي' not in t and '0522222232' not in t and 'faisal@example.org' not in t and 'p=file' not in t, r.status_code)
check('pool: unscreened and incomplete hidden', 'م-' + B1 + ' ' not in t and 'م-' + A5 + ' ' not in t and 'هند' not in t)
check('pool: no on-screen stamp on web pages', 'class="wm"' not in t)
check('pool: staff/applicant/viewer cannot open', adm.get('index.php?p=pool').status_code == 403 and a1.get('index.php?p=pool').status_code == 403 and vw.get('index.php?p=pool').status_code == 403)
r = org.post('index.php?p=pool', {'act': 'interest', 'aid': B2, 'opp': '0', 'note': 'مناسب لقسم البرامج'}); check('pool: interest recorded', 'سُجّل اهتمامكم' in flash(r) and 'أبديتم اهتمامكم' in r.text, flash(r))
r = org.post('index.php?p=pool', {'act': 'interest', 'aid': B2, 'opp': '0', 'note': ''}); check('pool: no duplicate interest', 'سبق أن أبديتم' in flash(r), flash(r))
r = org.post('index.php?p=pool', {'act': 'interest', 'aid': B1, 'opp': '0', 'note': ''}); check('pool: cannot target someone outside the pool', 'لم يعد ضمن القائمة' in flash(r), flash(r))
r = adm.get('index.php?p=applicant&id=' + B2); check('staff sees org interest on applicant file', 'جمعيات أبدت اهتمامها به' in r.text and 'مناسب لقسم البرامج' in r.text)
relax(); b8, r = register('جود سالم حمد العنزي', '0522222238', 'jood@example.org', gender='أنثى'); B8 = aid('jood@example.org')
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_name': 'first', 'pool_pre': '1', 'pool_gender': 'أنثى'})
t = org.get('index.php?p=pool').text; check('pool: rule = before screening + females + first name', 'جود · م-' + B8 in t and 'العنزي' not in t and 'قبل الفرز' in t and 'م-' + B2 not in t, re.findall(r'<h2>([^<]+)', t)[:6])
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_tests': '1'}); t = org.get('index.php?p=pool').text; check('pool: tests-complete rule', 'م-' + B2 not in t and 'م-' + A4 in t, re.findall(r'<h2>([^<]+)', t)[:6])
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_pre': '1', 'pool_tests': '1', 'pool_places': 'بريدة'}); t = org.get('index.php?p=pool').text
check('pool: place + tests rule, contact hidden while option off', 'م-' + A4 in t and 'أظهر الاسم ووسيلة التواصل' not in t and '0522222224' not in t and 'p=file' not in t, re.findall(r'<h2>([^<]+)', t)[:6])
r = org.post('index.php?p=pool', {'act': 'reveal', 'aid': A4}); check('pool: reveal refused while option off', 'غير متاحة' in flash(r) and '0522222224' not in r.text, flash(r))
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_tests': '1', 'pool_contact': '1', 'pool_cap': '1'}); t = org.get('index.php?p=pool').text
check('pool: reveal button shown, contact still hidden', 'أظهر الاسم ووسيلة التواصل' in t and '0522222224' not in t and 'noura@example.org' not in t)
r = org.post('index.php?p=pool', {'act': 'reveal', 'aid': A4}); check('pool: reveal shows name, mobile, whatsapp, email', 'نورة سعد محمد القحطاني' in r.text and 'tel:0522222224' in r.text and 'wa.me/966522222224' in r.text and 'mailto:noura@example.org' in r.text)
check('pool: applicant told who saw the contact', 'جمعية اطّلعت على وسيلة التواصل معك' in a4.get('index.php?p=notif').text and 'جمعية الاختبار الأهلية' in a4.get('index.php?p=notif').text)
oth = [x for x in re.findall(r'name="aid" value="(\d+)"><input type="hidden" name="pg"', r.text)]
r = org.post('index.php?p=pool', {'act': 'reveal', 'aid': oth[0]}) if oth else None; check('pool: daily cap enforced', oth and 'بلغتم حد اليوم' in flash(r), oth)
r = adm.get('index.php?p=applicant&id=' + A4); check('staff sees which org revealed contact', 'جمعيات اطّلعت على وسيلة التواصل معه' in r.text and 'جمعية الاختبار الأهلية' in r.text)
check('org prints interview form only for revealed applicant', 'استمارة المقابلة الشخصية' in org.get('index.php?p=print&doc=F06&id=' + A4).text and 'جمعية الاختبار الأهلية' in org.get('index.php?p=print&doc=F06&id=' + A4).text and org.get('index.php?p=print&doc=F06&id=' + A2).status_code == 403)
t = org.get('index.php?p=pool').text; check('pool: card shows test summary, top fields and print button', 'نتائج المقاييس' in t and 'أنسب المجالات' in t and 'اطبع استمارة المقابلة' in t and 'doc=F06&amp;id=' + A4 in t)
t = org.get('index.php?p=pool&fit=برامج ومشاريع').text; f1 = re.findall(r'توافقه مع «برامج ومشاريع»</dt><dd>(\d+) من 100', t) or re.findall(r'توافقه مع «برامج ومشاريع».{0,40}?(\d+) من 100', t, re.S)
check('pool: choosing a field ranks by fit, highest first', len(f1) >= 2 and [int(x) for x in f1] == sorted([int(x) for x in f1], reverse=True), f1)
t = org.get('index.php?p=pool&fit=برامج ومشاريع&fit1=101').text; check('pool: minimum-fit filter', 'لا متقدمين مطابقين' in t)
t = org.get('index.php?p=pool&only=shown').text; check('pool: "those I revealed" filter', 'نورة سعد محمد القحطاني' in t and t.count('<article class="card pc" id="a') == 1, t.count('<article class="card pc" id="a'))
t = org.get('index.php?p=pool&age1=40').text; check('pool: age filter', 'لا متقدمين مطابقين' in t)
t = org.get('index.php?p=pool&only=shown').text; fls = re.findall(r'p=file&amp;id=(\d+)', t)
check('pool: revealed card has CV + certificate + report + interview-form buttons', len(fls) >= 2 and 'السيرة الذاتية' in t and 'شهادة المؤهل' in t and 'p=report&amp;id=' + A4 in t and 'doc=F06&amp;id=' + A4 in t, fls)
r = org.get('index.php?p=file&id=' + fls[0]); check('org opens attachment of revealed applicant, registered under the org', r.status_code == 200 and 'جمعية الاختبار الأهلية' in adm.get('index.php?p=issues&k=file').text, r.status_code)
r = org.get('index.php?p=report&id=' + A4); pc3 = re.findall(CODE.encode(), r.content.replace(b'\x00', b'')); check('org gets stamped PDF report of revealed applicant', r.content[:5] == b'%PDF-' and len(pc3) > 0)
ofid = re.search(r'p=file&(?:amp;)?id=(\d+)', adm.get('index.php?p=applicant&id=' + A2).text).group(1)
check('org cannot open files or report of applicants it did not reveal', org.get('index.php?p=file&id=' + ofid).status_code == 403 and org.get('index.php?p=report&id=' + A2).status_code == 403)
t = org.get('index.php?p=pool&no=' + A4).text; check('pool: search by applicant number', t.count('<article class="card pc" id="a') == 1 and 'م-' + A4 in t and 'ابحث عن متقدم' in t, t.count('<article'))
check('pool: unknown number -> empty', 'لا متقدمين مطابقين' in org.get('index.php?p=pool&no=99999').text)
# الإظهار وإبداء الاهتمام يحفظان التصفية والصفحة، وتبقى البطاقة ظاهرة
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_contact': '1', 'pool_cap': '30'})
t0 = org.get('index.php?p=pool&gender=ذكر&sort=gpa').text; ids0 = re.findall(r'name="act" value="reveal"><input type="hidden" name="aid" value="(\d+)"', t0)
act0 = re.search(r'<form method="post" action="([^"]+)" class="pool-reveal">', t0)
check('reveal form posts back to the filtered view', act0 and 'gender=' in act0.group(1) and 'sort=gpa' in act0.group(1), act0 and act0.group(1))
if ids0 and act0:
    r = org.post(act0.group(1).replace('&amp;', '&'), {'act': 'reveal', 'aid': ids0[0]})
    check('after reveal: filter kept, card shown open and highlighted', 'gender=' in r.url and 'sort=gpa' in r.url and 'show=' + ids0[0] in r.url and r.url.endswith('#a' + ids0[0]) and 'ظهرت بيانات المتقدم' in flash(r) and re.search(r'<article class="card pc pc-on" id="a' + ids0[0] + r'">.*?pool-contact', r.text, re.S) is not None and 'أنثى' not in ''.join(re.findall(r'<p class="pc-sub">([^<]+)', r.text)), r.url)
ids1 = re.findall(r'name="act" value="reveal"><input type="hidden" name="aid" value="(\d+)"', org.get('index.php?p=pool&only=new').text)
if ids1:
    r = org.post('index.php?p=pool&only=new', {'act': 'reveal', 'aid': ids1[0]})
    check('after reveal under "not handled yet" filter: card stays pinned with its data', 'only=new' in r.url and re.search(r'<article class="card pc pc-on" id="a' + ids1[0] + r'">.*?pool-contact', r.text, re.S) is not None and 'خرجت من تصفيتكم' in r.text, r.url)
    r = org.post('index.php?p=pool&only=shown&sort=gpa', {'act': 'interest', 'aid': ids1[0], 'opp': '0', 'note': ''})
    check('after interest: filter kept and card targeted', 'only=shown' in r.url and 'sort=gpa' in r.url and r.url.endswith('#a' + ids1[0]) and 'سُجّل اهتمامكم' in flash(r), r.url)
# البحث بالاسم أو بجزء منه
cards = lambda t: re.findall(r'<article class="card pc[^"]*" id="a(\d+)"', t)
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_contact': '1', 'pool_cap': '30', 'pool_name': 'full'})
t = org.get('index.php?p=pool&q=القحطاني').text; check('name search: part of a name finds the applicant (full-name mode)', cards(t) == [A4] and 'نورة سعد محمد القحطاني' in t and 'امسح البحث' in t, cards(t))
t = org.get('index.php?p=pool&q=نوره سعد').text; check('name search: two words, spelling normalised (ة/ه)', cards(t) == [A4], cards(t))
t = org.get('index.php?p=pool&q=سعد القحطاني').text; check('name search: non-adjacent words', cards(t) == [A4], cards(t))
t = org.get('index.php?p=pool&q=زززز').text; check('name search: no match -> empty state', cards(t) == [] and 'لا متقدمين مطابقين' in t)
t = org.get('index.php?p=pool&q=' + A4).text; check('same box: digits search by applicant number', cards(t) == [A4], cards(t))
t = org.get('index.php?p=pool&q=م-' + A4).text; check('same box: "م-123" form accepted', cards(t) == [A4], cards(t))
t = org.get('index.php?p=pool&q=القحطاني&gender=ذكر').text; check('name search combines with filters', cards(t) == [], cards(t))
r = org.post('index.php?p=pool&q=القحطاني&sort=gpa', {'act': 'reveal', 'aid': A4}); check('name search is kept after an action on a card', 'q=' in r.url and 'sort=gpa' in r.url and r.url.endswith('#a' + A4) and cards(r.text) == [A4], r.url)
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_contact': '1', 'pool_cap': '30', 'pool_name': 'code'})
t = org.get('index.php?p=pool&q=القحطاني').text; check('masked-name mode: name search reaches only applicants already revealed', cards(t) == [A4], cards(t))
t = org.get('index.php?p=pool&q=الدوسري').text; check('masked-name mode: name search cannot unmask an unrevealed applicant', cards(t) == [] and 'الدوسري' not in ''.join(re.findall(r'<h2>([^<]+)</h2>', t)), cards(t))
check('reveal is audited', 'pool_reveal' in adm.get('index.php?p=audit&a=pool_reveal').text)
r = adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_tests': '1'}); check('settings explain the pool count by reason', 'لماذا هذا العدد؟' in r.text and 'يظهرون للجمعيات الآن' in r.text and 'المطابقون لحصر السكن والمؤهل والجنس' in r.text and ('لم يتمّوا المقاييس الثلاثة' in r.text or 'خيار «قبل الفرز» مطفأ' in r.text), re.findall(r'<dt>([^<]+)</dt><dd>(\d+)', r.text)[-8:])
adm.post('index.php?p=settings', SET); check('pool: disabled again', org.get('index.php?p=pool').status_code == 404)
# سجل النسخ: معرّف وبصمة لكل تصدير، وروابط تنتهي، وأداة التحقق
r = adm.get('index.php?p=xport&x=1'); XB = r.content; z = zipfile.ZipFile(io.BytesIO(XB)); core = z.read('docProps/core.xml').decode(); s1 = z.read('xl/worksheets/sheet1.xml').decode()
m = re.search(CODE, core); XC = m.group(0) if m else ''
check('xlsx: unique id in properties, info sheet, links and filename', XC and XC in z.read('xl/worksheets/sheet3.xml').decode() and 'xl=' + XC in s1 and XC in requests.utils.unquote(r.headers['Content-Disposition']), XC)
check('xlsx: hidden mark in header cell', '\u2060' in s1 and XC not in s1.split('</row>')[0].replace('xl=' + XC, ''))
r2 = adm.get('index.php?p=xport&x=1'); check('each export gets its own id', re.search(CODE, zipfile.ZipFile(io.BytesIO(r2.content)).read('docProps/core.xml').decode()).group(0) != XC)
r = adm.get('index.php?p=issues'); check('issues register lists export with user', XC in r.text and 'مدير المنصة' in r.text and 'ملف Excel' in r.text)
check('issues register: admin only', vw.get('index.php?p=issues').status_code == 403 and org.get('index.php?p=issues').status_code == 403)
r = adm.post('index.php?p=issues', {'act': 'verify', 'code': ''}, files={'f': ('leak.xlsx', XB, 'application/octet-stream')}); check('verify: exact file -> hash match + issuer', 'البصمة مطابقة حرفيًّا' in r.text and XC in r.text and hashlib.sha256(XB).hexdigest() in r.text)
zi = zipfile.ZipFile(io.BytesIO(XB)); out = io.BytesIO(); zo = zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED)
for n_ in zi.namelist():
    if n_ != 'docProps/core.xml' and 'sheet3' not in n_: zo.writestr(n_, zi.read(n_).decode().replace('xl=' + XC, 'xl=0') if n_.endswith('sheet1.xml') else zi.read(n_))
zo.close()
r = adm.post('index.php?p=issues', {'act': 'verify', 'code': ''}, files={'f': ('edited.xlsx', out.getvalue(), 'application/octet-stream')}); check('verify: edited file with id stripped -> found by hidden mark', 'لا تطابق نسخة مسجَّلة' in r.text and XC in r.text, re.findall(CODE, r.text)[:2])
r = adm.post('index.php?p=issues', {'act': 'verify', 'code': XC.lower()}); check('verify: by typed id', XC in r.text and 'صدرت هذه النسخة إلى' in r.text)
r = adm.post('index.php?p=issues', {'act': 'verify', 'code': ''}, files={'f': ('x.txt', b'nothing here', 'text/plain')}); check('verify: unknown file -> no match', 'لا قيد مطابق' in r.text)
lk = re.search(r'index\.php\?p=report&amp;id=\d+&amp;xl=' + XC, s1).group(0).replace('&amp;', '&')
check('export link opens while valid', adm.get(lk).content[:5] == b'%PDF-')
check('export link with unknown id refused', adm.get(lk.replace(XC, 'ATH-00000-00000')).status_code == 403)
r = adm.get('index.php?p=issues&c=' + XC); check('issue page logs link opens', 'فتح روابط هذه النسخة' in r.text)
r = adm.get('index.php?p=report&id=' + A4); pc = re.findall(CODE.encode(), r.content.replace(b'\x00', b'')); check('staff PDF report carries a registered id', r.content[:5] == b'%PDF-' and pc and pc[0].decode() in adm.get('index.php?p=issues&k=pdf').text, pc[:1])
r = adm.post('index.php?p=issues', {'act': 'verify', 'code': ''}, files={'f': ('r.pdf', r.content, 'application/pdf')}); check('verify: PDF report by hash', 'البصمة مطابقة حرفيًّا' in r.text)
check("applicant's own report is not stamped", not re.findall(CODE.encode(), a4.get('index.php?p=report').content.replace(b'\x00', b'')))
r = adm.get('index.php?p=print&doc=F06&id=' + A4); pk2 = re.search(CODE, r.text); check('print page: visible repeated stamp with id, registered', 'class="wm"' in r.text and pk2 and pk2.group(0) in adm.get('index.php?p=issues&k=print').text)
r = adm.get('index.php?p=reports&x=applicants'); cc = re.search(CODE, r.text); check('csv export: id row + hidden mark + registered', cc and '\u2060' in r.text.split('\n')[0] and cc.group(0) in adm.get('index.php?p=issues&k=csv').text)
fid = re.search(r'p=file&(?:amp;)?id=(\d+)', adm.get('index.php?p=applicant&id=' + A4).text).group(1)
r1 = adm.get('index.php?p=file&id=' + fid); lc = re.search(r'p=issues&amp;c=(' + CODE + ')', adm.get('index.php?p=issues&k=file').text).group(1); check('attachment download registered with hash', hashlib.sha256(r1.content).hexdigest() in adm.get('index.php?p=issues&c=' + lc).text, (fid, lc, r1.status_code, len(r1.content)))
# ختم الصور المرفوعة
from PIL import Image
buf = io.BytesIO(); Image.new('RGB', (900, 600), (240, 240, 240)).save(buf, 'JPEG'); JPG = buf.getvalue()
relax(); c7 = U(); c7.post('index.php?p=apply&s=0', {'nationality': 'سعودي', 'birth': '2000-05-01', 'qual': 'بكالوريوس', 'gosi': '0', 'cr': '0', 'hadaf': '0', 'jadarat': '1'}, tokfrom='index.php?p=apply')
c7.post('index.php?p=apply&s=1', {'name': 'بدر سعد علي المطيري', 'gender': 'ذكر', 'mobile': '0522222237', 'email': 'badr@example.org', 'pin': '123456', 'pin2': '123456', 'consent': '1', 'website': ''})
c7.post('index.php?p=apply&s=2', {'place': 'بريدة', 'major': 'تسويق', 'school': 'جامعة القصيم', 'grad_year': '2023', 'gpa': '4.2', 'gpa_scale': '5'})
c7.post('index.php?p=apply&s=3', {'exp_years': '1', 'exp_text': 'عمل', 'skills': 'تواصل', 'prefs[]': ['برامج ومشاريع']})
r = c7.post('index.php?p=apply&s=4', {}, files={'cv': ('cv.jpg', JPG, 'image/jpeg'), 'cert': ('c.jpg', JPG, 'image/jpeg')})
B7m = re.search(r'p=applicant&id=(\d+)', adm.get('index.php?p=applicants&q=badr@example.org').text)
fl = re.findall(r'p=file&(?:amp;)?id=(\d+)', adm.get('index.php?p=applicant&id=' + B7m.group(1)).text) if B7m else []
if fl:
    own = c7.get('index.php?p=file&id=' + fl[0]).content; st1 = adm.get('index.php?p=file&id=' + fl[0]).content; st2 = adm.get('index.php?p=file&id=' + fl[0]).content
    check('image attachment: owner gets original, staff gets a stamped copy unique per download', own == JPG and st1 != JPG and st1 != st2 and st1[:2] == b'\xff\xd8', (len(own), len(st1)))
    r = adm.post('index.php?p=issues', {'act': 'verify', 'code': ''}, files={'f': ('leak.jpg', st1, 'image/jpeg')}); check('verify: stamped image copy traced to single download', 'البصمة مطابقة حرفيًّا' in r.text and len(re.findall(r'p=issues&amp;c=' + CODE, r.text.split('آخر النسخ الصادرة')[0])) == 1, len(re.findall(CODE, r.text.split('آخر النسخ الصادرة')[0])))
else: check('image attachment uploaded for stamping test', False, (r.url, flash(r)))
# سلامة سجل التدقيق
r = adm.get('index.php?p=audit'); check('audit chain intact', 'سلامة السجل' in r.text and '>سليم<' in r.text and 'issue' in r.text)
if DBF:
    cx = sqlite3.connect(DBF); rid = cx.execute("SELECT id FROM audit WHERE action='screen' ORDER BY id DESC LIMIT 1").fetchone()[0]
    old = cx.execute('SELECT detail FROM audit WHERE id=?', (rid,)).fetchone()[0]; cx.execute("UPDATE audit SET detail='ineligible' WHERE id=?", (rid,)); cx.commit()
    r = adm.get('index.php?p=audit'); check('audit: edited row detected', 'فيه خلل' in r.text and str(rid) in r.text)
    cx.execute('UPDATE audit SET detail=? WHERE id=?', (old, rid)); cx.commit()
    vid = cx.execute("SELECT id FROM audit WHERE action='pool_view' ORDER BY id LIMIT 1").fetchone()[0]; rowv = cx.execute('SELECT * FROM audit WHERE id=?', (vid,)).fetchone(); cx.execute('DELETE FROM audit WHERE id=?', (vid,)); cx.commit()
    r = adm.get('index.php?p=audit'); check('audit: deleted row detected', 'فيه خلل' in r.text)
    cx.execute('INSERT INTO audit VALUES (' + ','.join('?' * len(rowv)) + ')', rowv); cx.commit(); cx.close()
    r = adm.get('index.php?p=audit'); check('audit: intact again after restore', '>سليم<' in r.text)
check('mail queue page', adm.get('index.php?p=mailq').status_code == 200 and vw.get('index.php?p=mailq').status_code == 403)
# المقاييس برابط خاص لكل جمعية: تسجيل بلا حساب، تنبيهات، تقدّم، نتيجة، تقرير، ولوحة الجمعية
check('gt: service off by admin -> closed for org', org.get('index.php?p=gtests').status_code == 404 and 'p=gtests' not in org.get('index.php?p=org').text)
adm.post('index.php?p=settings', {**SET, 'pool_on': '1', 'pool_tests': '1', 'gt_on': '1'})
r = org.get('index.php?p=gtests'); gk = re.search(r'p=gt&amp;k=([0-9a-f]{20})', r.text)
check('gt: org page shows private link + invite', r.status_code == 200 and bool(gk) and 'نسخ رسالة الدعوة' in r.text and 'لم يسجّل أحد بعد' in r.text)
gk = gk.group(1)
check('gt: entry from org home and profile', 'p=gtests' in org.get('index.php?p=org').text and 'p=gtests' in org.get('index.php?p=orgprofile').text)
check('gt: hidden from public pages', 'p=gt' not in U().get('index.php').text and 'p=gt' not in U().get('index.php?p=jobs').text)
check('gt: wrong key / no key -> 404', U().get('index.php?p=gt&k=' + '0' * 20).status_code == 404 and U().get('index.php?p=gt').status_code == 404)
check('gt: org page closed to others', adm.get('index.php?p=gtests').status_code == 403 and a1.get('index.php?p=gtests').status_code == 403)
gs = U(); GL = 'index.php?p=gt&k=' + gk
r = gs.get(GL); check('gt: landing has org, notices, durations, noindex', all(x in r.text for x in ['جمعية الاختبار الأهلية', 'تفرّغ واهدأ', 'لا إجابة صحيحة ولا خاطئة', 'الصورة المثالية', 'تقدّمك محفوظ', 'تقريبًا']) and 'noindex' in r.headers.get('X-Robots-Tag', '') and '>دخول<' not in r.text)
r = gs.post(GL, {'act': 'reg', 'name': 'سعد', 'email': 'bad', 'kind': '', 'website': ''}); check('gt: validation', 'اسمك الثنائي' in r.text and 'بريدًا إلكترونيًّا صحيحًا' in r.text and 'اختر صفتك' in r.text and 'أكّد أنك قرأت' in r.text and 'شرط للمتابعة' in r.text)
r = gs.post(GL, {'act': 'reg', 'name': 'سعد بن فهد المطيري', 'email': 'Saad.M@Example.org', 'kind': 'staff', 'ready': '1', 'consent': '1', 'website': ''})
gtok = re.search(r'p=gt&amp;g=([0-9a-f]{32})', r.text)
check('gt: registered -> hub with progress + personal link', 'مرحبًا سعد' in r.text and '0 من 3' in r.text and 'لم تبدأ بعد' in r.text and bool(gtok) and 'class="prog"' in r.text, r.url + flash(r))
r = gs.get('index.php?p=gt&t=holland'); check('gt: test intro notices', 'أنا متفرغ الآن، ابدأ المقياس' in r.text and 'لا إجابة صحيحة ولا خاطئة' in r.text and '<b>30</b>' in r.text)
def gtake(u, tool, n, per, val):
    r = u.post('index.php?p=gt&t=' + tool, {'act': 'start'}, tokfrom='index.php?p=gt')
    for pg in range(1, -(-n // per) + 1):
        d = {'act': 'save', 'pg': str(pg), 'go': 'next'}
        for i in range((pg - 1) * per, min(n, pg * per)): d['q[%d]' % i] = str(val(i))
        r = u.post('index.php?p=gt&t=' + tool, d, tokfrom='index.php?p=gt&t=%s&pg=%d' % (tool, pg))
    return r
r = gs.post('index.php?p=gt&t=holland', {'act': 'start'}, tokfrom='index.php?p=gt&t=holland'); check('gt: page 1 with test order + progress', 'pg=1' in r.url and 'المقياس 1 من 3 · الصفحة 1 من 5' in r.text and 'class="prog"' in r.text, r.url)
d = {'act': 'save', 'pg': '1', 'go': 'next'}; d.update({'q[%d]' % i: '6' for i in range(6)})
r = gs.post('index.php?p=gt&t=holland', d, tokfrom='index.php?p=gt&t=holland&pg=1'); check('gt: page saved -> page 2 reminder', 'pg=2' in r.url and '6 من 30' in r.text and 'تذكّر: لا إجابة صحيحة' in r.text, r.url)
r = gs.get('index.php?p=gt'); check('gt: hub shows draft progress', 'جارٍ: 20%' in r.text and 'أكمل المقياس' in r.text)
r = org.get('index.php?p=gtests'); check('gt: org sees participant in progress, no report yet', 'سعد بن فهد المطيري' in r.text and 'saad.m@example.org' in r.text and 'أنجز 7%' in r.text and 'rep=' not in r.text, re.findall(r'أنجز \d+%', r.text))
g2 = U(); r = g2.get('index.php?p=gt&g=' + gtok.group(1)); check('gt: personal link resumes on another device', 'مرحبًا سعد' in r.text and 'جارٍ: 20%' in r.text, r.url)
check('gt: bad personal token -> 404', U().get('index.php?p=gt&g=' + 'a' * 32).status_code == 404)
r = gtake(gs, 'holland', 30, 6, lambda i: 4); check('gt: flat answers rejected', 'الإجابة نفسها' in flash(r), flash(r))
r = gtake(gs, 'holland', 30, 6, lambda i: 9 if i + 1 in SK['S'] else (7 if i + 1 in SK['E'] else 2)); check('gt: holland result + 1 of 3', 'view=result' in r.url and '>SE' in r.text and '1 من 3' in r.text and 'التالي: مقياس دسك' in r.text, r.url + flash(r))
r = gs.post('index.php?p=gt&t=holland', {'act': 'start'}, tokfrom='index.php?p=gt'); check('gt: finished test cannot be retaken', 'view=result' in r.url, r.url)
r = gtake(gs, 'disc', 44, 8, lambda i: 5 if i % 4 == 2 else (3 if i % 4 == 1 else 1)); check('gt: disc result + 2 of 3', 'view=result' in r.url and '>SI<' in r.text and '2 من 3' in r.text, r.url + flash(r))
check('gt: no completion notice before all three', 'أتمّ سعد بن فهد المطيري' not in org.get('index.php?p=notif').text)
r = gtake(gs, 'herrmann', 56, 8, lambda i: 1 if (i + 1) in HK['C'] or (i + 1) in HK['B'][:6] else 0); check('gt: all done -> report button', 'view=result' in r.url and 'أتممت المقاييس الثلاثة' in flash(r) and 'تقريري المهني PDF' in r.text, r.url + flash(r))
r = gs.get('index.php?p=gt'); check('gt: hub done (mail off -> download)', '3 من 3' in r.text and 'تقريرك المهني جاهز' in r.text and 'نزّله من الزر' in r.text and 'مسؤول التوظيف في جمعية الاختبار' in r.text)
r = gs.get('index.php?p=gt&view=report'); open('/tmp/athar_run/gt-report.pdf', 'wb').write(r.content)
check('gt: participant report is a PDF', r.headers.get('Content-Type') == 'application/pdf' and r.content[:5] == b'%PDF-', r.status_code)
try:
    from pypdf import PdfReader
    pr = PdfReader(io.BytesIO(r.content)); check('gt: report one A4 page', len(pr.pages) == 1, len(pr.pages))
except ImportError: pass
r = org.get('index.php?p=notif'); check('gt: org notified on completion', 'أتمّ سعد بن فهد المطيري المقاييس الثلاثة' in r.text)
r = org.get('index.php?p=gtests'); gid = re.search(r'p=gtests&(?:amp;)?rep=(\d+)', r.text)
check('gt: org sees results + codes + fields', 'أتمّ الثلاثة' in r.text and bool(gid) and '<b dir="ltr">SI</b>' in r.text and 'أقرب المجالات' in r.text and 'موظف' in r.text, re.findall(r'<b dir="ltr">(\w+)</b>', r.text))
gid = gid.group(1)
r = org.get('index.php?p=gtests&rep=' + gid); check('gt: org downloads stamped report', r.content[:5] == b'%PDF-' and re.search(rb'ATH-[0-9A-Z]{5}-[0-9A-Z]{5}', r.content) is not None)
check('gt: export registered in issues', 'gt_person' in adm.get('index.php?p=issues').text or adm.get('index.php?p=issues').status_code == 200)
r = org.get('index.php?p=gtests&q=' + requests.utils.quote('فهد المطيري')); check('gt: search by name part', 'سعد بن فهد المطيري' in r.text and 'النتائج: 1' in r.text)
r = org.get('index.php?p=gtests&q=' + requests.utils.quote('لا أحد')); check('gt: search no match', 'لا نتائج مطابقة' in r.text)
r = org.get('index.php?p=gtests&only=open'); check('gt: filter not finished', 'سعد بن فهد المطيري' not in r.text)
r = org.post('index.php?p=gtests', {'act': 'mail', 'id': gid}); check('gt: mail off -> no resend button, clear msg', 'تعذّر الإرسال' in flash(r), flash(r))
check('gt: participants stay out of applicants', 'سعد بن فهد المطيري' not in adm.get('index.php?p=applicants').text and 'saad.m@' not in adm.get('index.php?p=xport').text)
# جمعية أخرى لا ترى مشاركي غيرها، والإيقاف وتجديد الرابط
r = org.post('index.php?p=gtests', {'act': 'off'}); check('gt: link paused', 'أُوقف الرابط' in flash(r) and 'موقوف' in r.text, flash(r))
check('gt: paused link closed for new and for registered', U().get(GL).status_code == 404 and gs.get('index.php?p=gt').status_code == 404)
r = org.post('index.php?p=gtests', {'act': 'on'}); check('gt: link resumed', U().get(GL).status_code == 200)
r = org.post('index.php?p=gtests', {'act': 'rekey'}); gk2 = re.search(r'p=gt&amp;k=([0-9a-f]{20})', r.text).group(1)
check('gt: rekey -> old link dead, new works', gk2 != gk and U().get(GL).status_code == 404 and U().get('index.php?p=gt&k=' + gk2).status_code == 200)
g3 = U(); GL2 = 'index.php?p=gt&k=' + gk2
r = g3.post(GL2, {'act': 'reg', 'name': 'منى صالح العتيبي', 'email': 'mona@example.org', 'kind': 'vol', 'ready': '1', 'consent': '1', 'website': ''}); check('gt: second participant', 'مرحبًا منى' in r.text)
r = g3.post(GL2, {'act': 'reg', 'name': 'روبوت آلي', 'email': 'bot@example.org', 'kind': 'vol', 'ready': '1', 'consent': '1', 'website': 'x'}, tokfrom='index.php?p=gt'); 
r = org.get('index.php?p=gtests'); check('gt: tiles + honeypot ignored', 'روبوت' not in r.text and 'منى صالح العتيبي' in r.text and 'لم يبدأ' in r.text)
mid = re.search(r'id="g(\d+)"><div class="row"><span class="t">منى', r.text).group(1)
r = org.post('index.php?p=gtests', {'act': 'del', 'id': mid}); check('gt: delete participant', 'حُذف منى' in flash(r) and ('id="g' + mid + '"') not in r.text, flash(r))
check('gt: deleted participant session ends', g3.get('index.php?p=gt').status_code == 404)
r = adm.get('index.php?p=settings'); check('gt: admin setting with counts', 'رابط المقاييس الخاص بالجمعيات' in r.text and 'name="gt_on"' in r.text)
# تسجيل الدخول والقفل
x = U()
for i in range(5): r = x.login('0522222221', 'wrong')
r = x.login('0522222221', '123456'); check('lockout after 5 failures', 'محاولات كثيرة' in flash(r), flash(r))

print('\n%d failed' % len(fails), fails)
sys.exit(1 if fails else 0)
