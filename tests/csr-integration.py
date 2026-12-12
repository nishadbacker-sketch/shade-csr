"""Run only with temporary SQLite databases and a random test password."""
import base64, http.client, json, os, pathlib, re, secrets, shutil, socket, sqlite3, subprocess, tempfile, time, urllib.parse
ROOT=pathlib.Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='shade-csr-qa-') as tmp:
 root=pathlib.Path(tmp);site=root/'site';site.mkdir();private=root/'shade-private';private.mkdir(mode=0o700)
 for n in ('donations.php','csr-admin.php'):shutil.copy2(ROOT/n,site/n)
 (site/'assets').mkdir();shutil.copy2(ROOT/'assets/admin-dialysis-logo.webp',site/'assets/admin-dialysis-logo.webp')
 password=secrets.token_hex(24)
 pw=subprocess.check_output(['php','-r','echo password_hash($argv[1], PASSWORD_DEFAULT);',password],text=True)
 (private/'config.php').write_text("<?php return ['enabled'=>true,'admin_password_hash'=>'"+pw+"','public_reservations_enabled'=>false,'building_target_rupees'=>null];")
 (private/'config.php').chmod(0o600)
 (site/'router.php').write_text('<?php $_SERVER["HTTPS"]="on"; if(parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH)==="/csr-admin.php"){require __DIR__."/csr-admin.php";}else{require __DIR__."/donations.php";}')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 with (root/'server.log').open('w+') as log:
  server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(site),str(site/'router.php')],stdout=log,stderr=log)
  try:
   def req(path,data=None,cookie=''):
    c=http.client.HTTPConnection('127.0.0.1',port,timeout=10);hdr={'Cookie':cookie}
    if data is not None:hdr['Content-Type']='application/x-www-form-urlencoded'
    try:
     c.request('POST' if data is not None else 'GET',path,urllib.parse.urlencode(data) if data is not None else None,hdr)
     r=c.getresponse();return r.status,dict(r.getheaders()),r.read().decode()
    finally:c.close()
   for _ in range(50):
    try:
     if req('/donations.php?summary=1')[0]==200:break
    except OSError:time.sleep(.1)
   else:raise AssertionError('Server unavailable')
   def token(body):return re.search(r'name="csrf" value="([0-9a-f]+)"',body).group(1)
   def cookie(h):return h['Set-Cookie'].split(';')[0]
   def summary():return json.loads(req('/donations.php?summary=1')[2])
   initial=summary();assert len(initial['funds'])==12 and not initial['payments_enabled'] and not initial['reservations_enabled']
   url='/donations.php?admin=1&view=csr'
   st,h,b=req(url);assert st==200 and 'Admin login' in b and 'CSR funding pipeline' not in b
   assert all(x in h['Set-Cookie'].lower() for x in ('secure','httponly','samesite=strict'))
   anon=cookie(h);t=token(b)
   assert not (private/'csr.sqlite').exists()
   assert req('/csr-admin.php')[0]==404
   assert 'Company,Proposal,Fund' not in req(url+'&export=commitments',cookie=anon)[2]
   assert req(url,{'csrf':t,'action':'csr_company','name':'Unauthorized'},anon)[0]==403
   assert not (private/'csr.sqlite').exists()
   st,h,_=req('/donations.php?admin=1',{'csrf':t,'action':'login','password':password},anon);assert st==303
   auth=cookie(h);assert auth!=anon
   st,_,b=req(url,cookie=auth);assert st==200 and 'CSR funding pipeline' in b
   csrf=token(b);dbfile=private/'csr.sqlite';assert dbfile.is_file() and dbfile.stat().st_mode&0o777==0o600
   logo=re.search(r'id="admin-sidebar-logo" src="data:image/webp;base64,([^"]+)"',b)
   assert logo and base64.b64decode(logo.group(1))==(ROOT/'assets/admin-dialysis-logo.webp').read_bytes()
   if os.environ.get('SHADE_BROWSER_LOGO_TEST')=='1':
    subprocess.run(['node',str(ROOT/'tests/admin-logo-browser.cjs')],check=True,env={**os.environ,'SHADE_LOCAL_URL':f'http://127.0.0.1:{port}','SHADE_LOCAL_COOKIE':auth})
   assert req(url,{'csrf':'wrong','action':'csr_company','name':'Forbidden'},auth)[0]==403
   def post(tab,action,expected,**fields):
    path=url+'&tab='+tab
    st,h,b=req(path,{'csrf':csrf,'action':action,**fields},auth);assert st==303,(st,b[:500])
    st,_,b=req(path,cookie=auth);assert st==200 and expected in b,(expected,b[:300]);return b
   def rows(sql):
    with sqlite3.connect(dbfile) as db:return db.execute(sql).fetchall()
   company=dict(name='QA <Test> Ltd',industry='Healthcare',contact='QA contact',designation='Manager',email='qa@example.invalid',phone='+91 0000000000',website='https://example.invalid',notes='& test')
   post('companies','csr_company','CSR record saved',**company)
   assert rows('SELECT name FROM companies')==[('QA <Test> Ltd',)]
   assert 'QA &lt;Test&gt; Ltd' in req(url+'&tab=companies',cookie=auth)[2]
   post('companies','csr_company','Unable to save CSR record',**company)
   post('companies','csr_company','Invalid email address.',**(company|{'email':'invalid'}))
   post('companies','csr_company','CSR record saved',**(company|{'id':1,'industry':'Updated industry'}))
   assert rows('SELECT industry FROM companies')==[('Updated industry',)]
   post('enquiries','csr_enquiry','CSR record saved',company_id=1,scope='IMAGING',budget=100000,source='whatsapp',stage='new',notes='QA')
   post('enquiries','csr_enquiry','Record not found.',company_id=99,scope='US',source='phone',stage='new')
   proposal=dict(enquiry_id=1,reference='=QA-REF',scope='IMAGING',amount=100000,status='draft',submitted='',notes='QA draft')
   post('proposals','csr_proposal','CSR record saved',**proposal)
   commit=dict(proposal_id=1,fund='US',amount=50000,agreement='QA agreement',impact='not_started',evidence='')
   post('commitments','csr_commitment','Choose an approved proposal',**commit)
   post('proposals','csr_proposal','CSR record saved',**(proposal|{'id':1,'status':'approved','submitted':'2026-12-12'}))
   post('followups','csr_followup','CSR record saved',enquiry_id=1,due='2026-12-12',method='phone',status='open',notes='QA only')
   post('followups','csr_followup','Enter a valid date.',enquiry_id=1,due='2026-02-30',method='phone',status='open')
   post('commitments','csr_commitment','Choose an approved proposal',**(commit|{'fund':'BUILD'}))
   post('commitments','csr_commitment','Enter the supporting',**(commit|{'impact':'installed'}))
   post('commitments','csr_commitment','CSR record saved',**commit)
   post('commitments','csr_commitment','Commitments exceed approved proposal amount.',**(commit|{'fund':'XR','amount':60000}))
   assert summary()==initial
   ledger=private/'ledger.sqlite'
   # Synthetic fixtures in temporary test ledger only.
   with sqlite3.connect(ledger) as db:
    now=int(time.time())
    for ref,fund,amount,state in [('QA-VERIFIED','US',10000,'verified'),('QA-WRONG','XR',2000,'verified'),('QA-PENDING','US',1000,'pending'),('QA-OVER','US',55000,'verified')]:
     db.execute('INSERT INTO donations(ref,item,amount,status,created,owner) VALUES(?,?,?,?,?,?)',(ref,fund,amount,state,now,'isolated-test'))
    before=list(db.execute('SELECT * FROM donations ORDER BY ref'));rfq=list(db.execute('SELECT * FROM equipment_rfq'))
   before_summary=summary()
   post('commitments','csr_link','Select an existing bank-verified',commitment_id=1,receipt_ref='QA-PENDING')
   post('commitments','csr_link','Receipt fund must match',commitment_id=1,receipt_ref='QA-WRONG')
   post('commitments','csr_link','Receipt would exceed',commitment_id=1,receipt_ref='QA-OVER')
   post('commitments','csr_link','Financial ledger unchanged.',commitment_id=1,receipt_ref='QA-VERIFIED')
   post('commitments','csr_link','Receipt is already linked.',commitment_id=1,receipt_ref='QA-VERIFIED')
   post('commitments','csr_commitment','Amount cannot be below',**(commit|{'id':1,'amount':5000}))
   post('proposals','csr_proposal','Existing commitments require',**(proposal|{'id':1,'status':'declined','submitted':'2026-12-12'}))
   assert rows('SELECT ref,commitment_id FROM receipt_links')==[('QA-VERIFIED',1)]
   b=req(url+'&tab=reports',cookie=auth)[2];assert '₹10,000' in b and '₹40,000' in b
   b=req('/donations.php?admin=1&view=reports&tab=audit',cookie=auth)[2];assert 'Linked verified receipt QA-VERIFIED' in b and 'Financial ledger audit trail' in b
   st,h,b=req(url+'&tab=reports&export=commitments',cookie=auth);assert st==200 and 'text/csv' in h['Content-Type'] and "'=QA-REF" in b and '10000,40000' in b
   post('commitments','csr_unlink','Financial ledger unchanged.',commitment_id=1,receipt_ref='QA-VERIFIED')
   assert not rows('SELECT * FROM receipt_links')
   assert len(rows('SELECT * FROM activity'))>=9
   assert summary()==before_summary
   with sqlite3.connect(ledger) as db:
    assert list(db.execute('SELECT * FROM donations ORDER BY ref'))==before
    assert list(db.execute('SELECT * FROM equipment_rfq'))==rfq
   for tab in ('overview','companies','enquiries','proposals','followups','commitments','reports'):assert req(url+'&tab='+tab,cookie=auth)[0]==200
   # Consolidated navigation, shared registers and legacy routes.
   paths=['dashboard','donations','verification','reservations','building','equipment','quotations','reports','settings']
   for view in paths:
    st,_,b=req('/donations.php?admin=1&view='+view,cookie=auth);assert st==200,view
    nav=re.search(r'<nav aria-label="Administration" id="admin-main-nav">(.*?)</nav>',b,re.S).group(1)
    assert nav.count('<a ')==7 and nav.count('aria-current="page"')==1,view
    assert nav.count('<svg class="admin-menu-icon"')==7 and nav.count('class="admin-menu-label"')==7,view
   st,_,b=req('/donations.php?admin=1&view=dashboard',cookie=auth)
   assert 'Executive Dashboard' in b and 'CSR funding pipeline' in b and 'Existing verified equipment &amp; building ledger' not in b and 'Collection overview' not in b
   b=req(url+'&tab=overview',cookie=auth)[2];assert 'Executive Dashboard' in b and 'CSR funding pipeline' in b
   b=req('/donations.php?admin=1&view=building',cookie=auth)[2];assert 'Open filtered donation register' in b and 'Save approved target' in b and 'Apply filters' not in b
   b=req('/donations.php?admin=1&view=building&status=verified',cookie=auth)[2];assert 'Donation register' in b and 'Apply filters' in b
   b=req('/donations.php?admin=1&view=reservations',cookie=auth)[2];assert 'Record bank-confirmed contribution' in b and 'Pending bank verification & active reservations' in b
   b=req('/donations.php?admin=1&view=equipment',cookie=auth)[2];assert 'Master funding register' in b and 'Permanent revenue building fund' in b
   b=req(url+'&tab=enquiries',cookie=auth)[2];assert 'Effective stage' in b and 'Funding approved' in b
   b=req(url+'&tab=reports&report=impact',cookie=auth)[2];assert 'Implementation & impact evidence register' in b
   # Supplier follow-up fixture in isolated DB; both sources are visible in common agenda.
   with sqlite3.connect(ledger) as db:
    db.execute("INSERT INTO equipment_rfq(item,state,contact_name,phone,email,amount,quote_ref,follow_up,notes,updated) VALUES('US','follow_up','','','',NULL,'','2026-12-12','QA RFQ',?)",(int(time.time()),))
   b=req(url+'&tab=followups',cookie=auth)[2];assert 'QA RFQ' in b and 'QA only' in b
   b=req(url+'&tab=followups&source=supplier',cookie=auth)[2];assert 'QA RFQ' in b and 'QA only' not in b and 'Open quotation' in b
   b=req(url+'&tab=followups&source=corporate',cookie=auth)[2];assert 'QA only' in b and 'QA RFQ' not in b
   assert summary()==before_summary
   print('PASS: seven-module navigation, legacy routes, master register, unified dashboard, proposal-aware stage, shared corporate/supplier follow-up and report centre.')
   assert req('/donations.php?admin=1',{'csrf':csrf,'action':'logout'},auth)[0]==303
   assert 'Admin login' in req(url,cookie=auth)[2]
   assert req(url,{'csrf':csrf,'action':'csr_company','name':'After logout'},auth)[0]==403
   print('PASS: login, session rotation, CSRF, direct access, separate DB, company/enquiry/proposal/follow-up/commitment records, validation, receipt linking, duplicate/fund/amount restrictions, CSV, audit, logout, unchanged ledger and RFQ.')
  except Exception:
   log.seek(0);print(log.read()[-5000:]);raise
  finally:server.terminate();server.wait(timeout=10)
