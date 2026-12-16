<?php
declare(strict_types=1);
// Staged ledger. Nothing is enabled until an operator supplies private configuration.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'");
function fail(int $code,string $msg): never { http_response_code($code); header('Content-Type: text/plain; charset=UTF-8'); exit($msg); }
$private = dirname(__DIR__).'/shade-private';
$config = $private.'/config.php';
if (!is_file($config)) fail(503,'SHADE central ledger is not configured. No live payment is accepted.');
$c = require $config;
if (!is_array($c) || ($c['enabled']??false)!==true || empty($c['admin_password_hash']) || !is_dir($private)) fail(503,'SHADE ledger disabled.');
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') fail(403,'HTTPS required.');
ini_set('session.use_strict_mode','1');
session_name('SHADE_LEDGER');
session_set_cookie_params(['lifetime'=>0,'path'=>'/donations.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
$targets=['US'=>2800000,'XR'=>2940000,'EC'=>134400,'TM'=>472500,'CH'=>472000,'HA'=>395300,'EL'=>84000,'HO'=>767000,'SE'=>129800,'NE'=>136500,'SU'=>157500];
$names=['US'=>'Colour Doppler ultrasound','XR'=>'Digital X-ray','EC'=>'12-channel ECG','TM'=>'Cardiac treadmill','CH'=>'Chemistry analyzer','HA'=>'Hematology analyzer','EL'=>'Electrolyte analyzer','HO'=>'Hormone analyzer','SE'=>'Semi-automatic chemistry','NE'=>'Nephelometry analyzer','SU'=>'Lab supplies & accessories','BUILD'=>'Permanent revenue building fund','KIT'=>'Dialysis Kit Fund','SESSION'=>'Dialysis Session Fund'];
// Historical supplier information from SHADE's original quotations; confirm before sending.
$vendors=[
 'calicut'=>['name'=>'Calicut Biomedicals','person'=>'Managing Partner','phone'=>'919847134222','email'=>'cbiomedicals@gmail.com','source'=>'P25 ELITE SHADE KADAPPADI · 01 Sep 2025'],
 'blue'=>['name'=>'Blue Dart Diagnostics','person'=>'Ashik, Managing Partner','phone'=>'919895716100','email'=>'bluedartdiagnostics@gmail.com','source'=>'BDD/Q-578/2025 and BDD/Q-579/2025 · 06 Sep 2025'],
 'abaxis'=>['name'=>'Abaxis Healthcare India Pvt. Ltd','person'=>'Sales Coordinator','phone'=>'919961855000','email'=>'sales@abaxishealthcare.com','cc'=>'abaxishealthcare@gmail.com','source'=>'AHC-24-25/QT-121 · 20 Aug 2024']
];
$rfqItems=[
 'US'=>['calicut','SonoScape P25 Elite with three probes','P25 ELITE SHADE KADAPPADI (no reference number printed), 01 Sep 2025, item 1'],
 'XR'=>['blue','Agfa DR X-ray unit with Bucky; exact model to confirm','BDD/Q-578/2025, 06 Sep 2025, item 4'],
 'EC'=>['blue','BPL 12-channel ECG; exact model to confirm','BDD/Q-578/2025, 06 Sep 2025, item 3'],
 'TM'=>['blue','Schiller Colt with CS-10, PC and printer','BDD/Q-578/2025, 06 Sep 2025, item 1'],
 'CH'=>['abaxis','Florentine 200 Pro','AHC-24-25/QT-121, 20 Aug 2024, item 01'],
 'HA'=>['abaxis','Mindray BC5150','AHC-24-25/QT-121, 20 Aug 2024, item 04'],
 'EL'=>['abaxis','Abalyte 6','AHC-24-25/QT-121, 20 Aug 2024, item 05'],
 'HO'=>['abaxis','CL 900I','AHC-24-25/QT-121, 20 Aug 2024, item 06'],
 'SE'=>['abaxis','Abachem 300','AHC-24-25/QT-121, 20 Aug 2024, item 03'],
 'NE'=>['blue','Agappe Mispa i3','BDD/Q-579/2025, 06 Sep 2025, item 4'],
 'SU'=>['blue','Lab equipment, accessories, disposables and reagents; itemized list requested','BDD/Q-579/2025, 06 Sep 2025, item 7']
];
// Keep existing offer IDs stable so saved tracking records remain intact.
$rfqItems += [
 'US_blue'=>['blue','GE ultrasound scan with echo cardiology probe; exact model to confirm','BDD/Q-578/2025, 06 Sep 2025, item 2',2730000],
 'CH_blue'=>['blue','Biosystems BA-200','BDD/Q-579/2025, 06 Sep 2025, item 1',1102500],
 'CH_abaxis2'=>['abaxis','Mindray BS-240Pro','AHC-24-25/QT-121, 20 Aug 2024, item 02',737500],
 'HA_blue'=>['blue','Horiba Yumizen H-500','BDD/Q-579/2025, 06 Sep 2025, item 3',498750],
 'HA_abaxis2'=>['abaxis','Mindray BC 760 with auto loader and barcode scanner','AHC-24-25/QT-121, 20 Aug 2024, BC 760 section',null],
 'EL_blue'=>['blue','Sensacore ST-200 Aqua','BDD/Q-579/2025, 06 Sep 2025, item 6',78750],
 'HO_blue'=>['blue','Beckman Coulter immunoassay analyser (model written Accee 2 in original; confirm exact model)','BDD/Q-579/2025, 06 Sep 2025, item 5',2940000],
 'SE_blue'=>['blue','Agappe Mispa Viva','BDD/Q-579/2025, 06 Sep 2025, item 2',73500]
];
$orderedOffers=[];foreach($targets as $fundId=>$unused){foreach($rfqItems as $offerId=>$offer){if(explode('_',$offerId,2)[0]===$fundId)$orderedOffers[$offerId]=$offer;}}$rfqItems=$orderedOffers;
$rfqStates=['not_requested'=>'Not requested','requested'=>'Requested','follow_up'=>'Follow-up due','received'=>'Quotation received','reviewed'=>'Reviewed'];
$building=$c['building_target_rupees']??null;
if (!is_int($building)||$building<1) $building=null;
try {
 $db=new PDO('sqlite:'.$private.'/ledger.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $db->exec('PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
 $db->exec("CREATE TABLE IF NOT EXISTS donations(ref TEXT PRIMARY KEY, item TEXT NOT NULL, amount INTEGER NOT NULL CHECK(amount>0), status TEXT NOT NULL CHECK(status IN ('pending','verified','rejected','expired')), created INTEGER NOT NULL, expires INTEGER, bank_ref TEXT UNIQUE, verified_at INTEGER, owner TEXT NOT NULL);
 CREATE INDEX IF NOT EXISTS donation_item_status ON donations(item,status,expires);
 CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY, ref TEXT NOT NULL, action TEXT NOT NULL, at INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS login_limits(ip TEXT PRIMARY KEY, attempts INTEGER NOT NULL, until_at INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS fund_settings(name TEXT PRIMARY KEY, value INTEGER NOT NULL CHECK(value>0));
 CREATE TABLE IF NOT EXISTS equipment_rfq(item TEXT PRIMARY KEY, state TEXT NOT NULL CHECK(state IN ('not_requested','requested','follow_up','received','reviewed')), contact_name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT NOT NULL, amount INTEGER CHECK(amount IS NULL OR amount>0), quote_ref TEXT NOT NULL, follow_up TEXT NOT NULL, notes TEXT NOT NULL, updated INTEGER NOT NULL);");
} catch(Throwable $e){error_log('SHADE ledger initialization failed');fail(503,'Ledger unavailable.');}
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function query(PDO $d,string $s,array $p=[]):PDOStatement{$q=$d->prepare($s);$q->execute($p);return $q;}
function locked(PDO $d,callable $fn):mixed{$d->exec('BEGIN IMMEDIATE');try{$v=$fn();$d->exec('COMMIT');return $v;}catch(Throwable $e){$d->exec('ROLLBACK');throw $e;}}
function expire(PDO $d):void{query($d,"UPDATE donations SET status='expired' WHERE status='pending' AND expires IS NOT NULL AND expires<=?",[time()]);}
function amounts(PDO $d,string $item):array{$q=query($d,"SELECT status,COALESCE(SUM(amount),0) AS total FROM donations WHERE item=? AND (status='verified' OR (status='pending' AND (expires IS NULL OR expires>?))) GROUP BY status",[$item,time()]);$a=['verified'=>0,'pending'=>0];foreach($q as $x)$a[$x['status']]=(int)$x['total'];return $a;}
function money($n):string{$n=(string)(int)$n;$last=substr($n,-3);$prefix=substr($n,0,-3);return '₹'.($prefix!==''?preg_replace('/\B(?=(\d{2})+(?!\d))/',',',$prefix).',':'').$last;}
function token():string{return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function amount():int{$v=filter_input(INPUT_POST,'amount',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000000]]);if(!$v)throw new DomainException('Enter a valid whole-rupee amount.');return $v;}
function item(array $names):string{$i=$_POST['item']??'';if(!is_string($i)||!isset($names[$i]))throw new DomainException('Unknown fund.');return $i;}
function bankref():string{$r=strtoupper(trim((string)($_POST['bank_ref']??'')));if(!preg_match('/^[A-Z0-9][A-Z0-9\/_-]{5,63}$/D',$r))throw new DomainException('Enter the unique bank transaction reference.');return $r;}
function audit(PDO $d,string $r,string $a):void{query($d,'INSERT INTO audit(ref,action,at) VALUES(?,?,?)',[$r,$a,time()]);}
function admin(array $c):bool{return !empty($_SESSION['admin'])&&($_SESSION['admin_until']??0)>time()&&is_string($_SESSION['admin_config']??null)&&hash_equals(hash('sha256',$c['admin_password_hash']),$_SESSION['admin_config']);}
$public=($c['public_reservations_enabled']??false)===true;
$stored=query($db,"SELECT value FROM fund_settings WHERE name='building_target'")->fetchColumn();
if($stored!==false)$building=(int)$stored;
$isAdmin=admin($c);
$views=['dashboard'=>'Executive Dashboard','donations'=>'Donation register','reservations'=>'Reservations','verification'=>'Reservations & bank verification','equipment'=>'Project funding register','quotations'=>'Supplier quotations','building'=>'Permanent revenue fund','reports'=>'Reports & audit','csr'=>'Corporate management','settings'=>'Settings'];
$view=is_string($_GET['view']??null)&&isset($views[$_GET['view']])?$_GET['view']:'dashboard';
$msg=is_string($_SESSION['flash']??null)?$_SESSION['flash']:'';unset($_SESSION['flash']);
// CSR records are separate and only opened through this authenticated admin view.
if($view==='csr'&&$_SERVER['REQUEST_METHOD']==='POST'&&!$isAdmin)fail(403,'Administrator required.');
if($view==='csr'&&$isAdmin&&!isset($_GET['summary'])){
 if($_SERVER['REQUEST_METHOD']==='POST'&&(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])))fail(403,'Invalid form token.');
 define('SHADE_CSR_ADMIN',true);
 require __DIR__.'/csr-admin.php';
 date_default_timezone_set('Asia/Kolkata');
 try{$csr=csrOpen($private);}catch(Throwable $e){error_log('SHADE CSR storage unavailable');fail(503,'CSR management unavailable. Existing ledger is unchanged.');}
 $csrTab=csrTab($_GET['tab']??'overview');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  try{$msg=csrWrite($csr,$db,$names); }catch(DomainException $e){$msg=$e->getMessage();}catch(Throwable $e){error_log('SHADE CSR write failed');$msg='Unable to save CSR record. Check duplicate references or contact the administrator.';}
  $_SESSION['flash']=$msg;header('Location: donations.php?admin=1&view=csr&tab='.rawurlencode($csrTab),true,303);exit;
 }
 if(($_GET['export']??null)==='commitments')csrExport($csr,$db,$names);
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))fail(403,'Invalid form token.');
 $act=$_POST['action']??'';
 try{
  if($act==='login'){
   $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
   $ok=locked($db,function()use($db,$ip,$c){
    $l=query($db,'SELECT * FROM login_limits WHERE ip=?',[$ip])->fetch();
    if($l&&$l['until_at']>time()&&$l['attempts']>=5)return false;
    $p=$_POST['password']??'';
    if(is_string($p)&&strlen($p)<=1024&&password_verify($p,$c['admin_password_hash'])){query($db,'DELETE FROM login_limits WHERE ip=?',[$ip]);return true;}
    $n=$l&&$l['until_at']>time()?(int)$l['attempts']+1:1;
    query($db,'INSERT INTO login_limits(ip,attempts,until_at) VALUES(?,?,?) ON CONFLICT(ip) DO UPDATE SET attempts=excluded.attempts,until_at=excluded.until_at',[$ip,$n,time()+900]);return false;
   });
   if(!$ok)throw new DomainException('Login failed or temporarily limited.');
   session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['admin_config']=hash('sha256',$c['admin_password_hash']);$_SESSION['admin_until']=time()+1800;$_SESSION['csrf']=bin2hex(random_bytes(32));
   header('Location: donations.php?admin=1',true,303);exit;
  }elseif($act==='logout'){$_SESSION=[];session_destroy();header('Location: donations.php?admin=1',true,303);exit;
  }elseif($act==='reserve'){
   if(!$public)fail(403,'Reservations not enabled.');
   $i=item($names);$n=amount();$owner=hash('sha256',session_id());
   $ref=locked($db,function()use($db,$i,$n,$targets,$owner){
    expire($db);
    $count=query($db,"SELECT COUNT(*) FROM donations WHERE owner=? AND status='pending'",[$owner])->fetchColumn();
    if($count>=3)throw new DomainException('Maximum three pending submissions per session.');
    if(isset($targets[$i])){$a=amounts($db,$i);if($n>$targets[$i]-$a['verified']-$a['pending'])throw new DomainException('Amount is no longer available.');}
    $ref='SHADE-'.strtoupper(bin2hex(random_bytes(8)));
    query($db,"INSERT INTO donations(ref,item,amount,status,created,expires,owner) VALUES(?,?,?,'pending',?,?,?)",[$ref,$i,$n,time(),isset($targets[$i])?time()+1800:null,$owner]);
    audit($db,$ref,'submitted');return $ref;
   });
   $msg='Submission reference: '.$ref.'. No payment is collected here. Equipment holds expire after 30 minutes; building and dialysis submissions do not reserve funds.';
  }elseif($act==='save_rfq'){
   if(!$isAdmin)fail(403,'Administrator required.');
   $i=$_POST['item']??null;if(!is_string($i)||!isset($rfqItems[$i]))throw new DomainException('Unknown equipment.');
   $state=$_POST['state']??null;if(!is_string($state)||!isset($rfqStates[$state]))throw new DomainException('Invalid quotation status.');
   $get=function(string $key,int $max):string{$v=$_POST[$key]??'';if(!is_string($v)||strlen($v)>$max)throw new DomainException('Invalid or excessive quotation field length.');return trim($v);};
   $contact=$get('contact_name',150);$phone=preg_replace('/[\s()+-]/','',$get('phone',40));$email=$get('email',254);
   if($phone!==''&&!preg_match('/^[1-9][0-9]{9,14}$/D',$phone))throw new DomainException('Use phone number including country code, e.g. 91 followed by 10 digits.');
   if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid email address.');
   $raw=$get('quote_amount',12);$price=$raw===''?null:filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000000]]);
   if($price===false)throw new DomainException('Enter a valid revised total in whole rupees.');
   $ref=$get('quote_ref',150);$due=$get('follow_up',10);$notes=$get('notes',2000);
   if($due!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$due)||!checkdate((int)substr($due,5,2),(int)substr($due,8,2),(int)substr($due,0,4))))throw new DomainException('Invalid follow-up date.');
   if(in_array($state,['received','reviewed'],true)&&($price===null||$ref===''))throw new DomainException('Enter the received quotation reference and GST-inclusive total.');
   locked($db,function()use($db,$i,$state,$contact,$phone,$email,$price,$ref,$due,$notes){
    query($db,'INSERT INTO equipment_rfq(item,state,contact_name,phone,email,amount,quote_ref,follow_up,notes,updated) VALUES(?,?,?,?,?,?,?,?,?,?) ON CONFLICT(item) DO UPDATE SET state=excluded.state,contact_name=excluded.contact_name,phone=excluded.phone,email=excluded.email,amount=excluded.amount,quote_ref=excluded.quote_ref,follow_up=excluded.follow_up,notes=excluded.notes,updated=excluded.updated',[$i,$state,$contact,$phone,$email,$price,$ref,$due,$notes,time()]);
    audit($db,'RFQ-'.$i,'Quotation record saved: '.$state);
   });
   $msg='Quotation record saved. Donation targets remain unchanged.';
  }elseif($act==='set_building_target'){
   if(!$isAdmin)fail(403,'Administrator required.');
   $new=amount();
   locked($db,function()use($db,$new){
    $a=amounts($db,'BUILD');if($new<$a['verified'])throw new DomainException('Target cannot be below verified building receipts.');
    query($db,"INSERT INTO fund_settings(name,value) VALUES('building_target',?) ON CONFLICT(name) DO UPDATE SET value=excluded.value",[$new]);
    audit($db,'BUILD','approved target set to '.$new);
   });
   $building=$new;$msg='Building target updated.';
  }elseif(in_array($act,['verify','reject','record'],true)){
   if(!$isAdmin)fail(403,'Administrator required.');
   locked($db,function()use($db,$act,$names,$targets){
    expire($db);
    if($act==='record'){
     $i=item($names);$n=amount();$b=bankref();
     if(isset($targets[$i])){$a=amounts($db,$i);if($n>$targets[$i]-$a['verified']-$a['pending'])throw new DomainException('Amount exceeds unreserved balance; reconcile separately.');}
     $ref='SHADE-'.strtoupper(bin2hex(random_bytes(8)));
     query($db,"INSERT INTO donations(ref,item,amount,status,created,bank_ref,verified_at,owner) VALUES(?,?,?,'verified',?,?,?,'admin')",[$ref,$i,$n,time(),$b,time()]);audit($db,$ref,'bank-confirmed manual entry');
    }else{
     $ref=(string)($_POST['ref']??'');
     $row=query($db,"SELECT * FROM donations WHERE ref=? AND status='pending'",[$ref])->fetch();
     if(!$row)throw new DomainException('Submission not pending; expired payments require separate reconciliation.');
     if($act==='verify'){ $b=bankref();query($db,"UPDATE donations SET status='verified',bank_ref=?,verified_at=? WHERE ref=?",[$b,time(),$ref]);audit($db,$ref,'bank-confirmed');}
     else{query($db,"UPDATE donations SET status='rejected' WHERE ref=?",[$ref]);audit($db,$ref,'rejected');}
    }
   });
   $msg='Saved. Collection totals updated.';
  }else fail(400,'Unknown action.');
  if($isAdmin&&in_array($act,['set_building_target','verify','reject','record','save_rfq'],true)){
   $_SESSION['flash']=$msg;header('Location: donations.php?admin=1&view='.rawurlencode($view),true,303);exit;
  }
 }catch(DomainException $e){$msg=$e->getMessage();}catch(Throwable $e){error_log('SHADE ledger write failed');$msg='Unable to save. Check duplicate bank reference or contact administrator.';}
}
$summary=[];foreach($names as $id=>$name){$a=amounts($db,$id);$target=$id==='BUILD'?$building:($targets[$id]??null);$summary[]=['id'=>$id,'name'=>$name,'proposed_target'=>$target,'verified'=>$a['verified'],'pending'=>$a['pending'],'available'=>!isset($targets[$id])||$target===null?null:max(0,$target-$a['verified']-$a['pending'])];}
if(isset($_GET['summary'])){header('Content-Type: application/json; charset=UTF-8');echo json_encode(['mode'=>'central-ledger','reservations_enabled'=>$public,'payments_enabled'=>false,'equipment_prices'=>'historical estimates awaiting confirmation','funds'=>$summary],JSON_THROW_ON_ERROR);exit;}

header('Content-Type: text/html; charset=UTF-8');
date_default_timezone_set('Asia/Kolkata');
$adminPage=isset($_GET['admin'])||$isAdmin||$view==='csr';
if($isAdmin){
 // Legacy URLs still work; the two duplicate overview and reservation screens now share their master view.
 if($view==='reservations')$view='verification';
 if($view==='csr'&&$csrTab==='overview')$view='dashboard';
 if($view==='building'&&(isset($_GET['status'])||isset($_GET['page']))){$view='donations';$_GET['fund']='BUILD';}
 if(in_array($view,['dashboard','reports'],true)&&!isset($csr)){
  if(!defined('SHADE_CSR_ADMIN')){define('SHADE_CSR_ADMIN',true);require __DIR__.'/csr-admin.php';}
  try{$csr=csrOpen($private);}catch(Throwable $e){error_log('SHADE CSR overview unavailable');$csr=null;}
 }
}
$reportTab=($_GET['tab']??null)==='audit'?'audit':'financial';
$csrReport=($_GET['report']??null)==='impact'?'impact':'funding';
$equipment=array_values(array_filter($summary,fn($s)=>isset($targets[$s['id']])));
$fundIndex=array_column($summary,null,'id');$build=$fundIndex['BUILD'];$dialysisVerified=$fundIndex['KIT']['verified']+$fundIndex['SESSION']['verified'];
$total=array_sum(array_column($equipment,'proposed_target'));
$verified=array_sum(array_column($equipment,'verified'));
$pending=array_sum(array_column($equipment,'pending'));
$available=array_sum(array_column($equipment,'available'));
$funded=count(array_filter($equipment,fn($s)=>$s['verified']>=$s['proposed_target']));
$livePending=[];$rows=[];$auditRows=[];$counts=[];$receiptCount=0;$historyCount=0;
$filterFund='all';$filterStatus='all';$page=1;$pages=1;$rfqRows=[];
if($isAdmin){
 if(in_array($view,['quotations','dashboard'],true)||($view==='csr'&&$csrTab==='followups'))foreach(query($db,'SELECT * FROM equipment_rfq') as $rr)$rfqRows[$rr['item']]=$rr;
 // Treat elapsed holds as expired in read views without modifying the underlying ledger.
 $effective="CASE WHEN status='pending' AND expires IS NOT NULL AND expires<=".time()." THEN 'expired' ELSE status END";
 $receiptCount=(int)query($db,"SELECT COUNT(*) FROM donations WHERE status='verified'")->fetchColumn();
 foreach(query($db,"SELECT $effective AS state,COUNT(*) AS n FROM donations GROUP BY state") as $r)$counts[$r['state']]=(int)$r['n'];
 if(in_array($view,['dashboard','reservations','verification'],true))$livePending=query($db,"SELECT ref,item,amount,created,expires FROM donations WHERE status='pending' AND (expires IS NULL OR expires>?) ORDER BY created,ref LIMIT 100",[time()])->fetchAll();
 if($view==='donations'){
  $filterFund=is_string($_GET['fund']??null)&&isset($names[$_GET['fund']])?$_GET['fund']:'all';
  $filterStatus=is_string($_GET['status']??null)&&in_array($_GET['status'],['pending','verified','expired','rejected'],true)?$_GET['status']:'all';
  $conditions=[];$params=[];
  if($filterFund!=='all'){$conditions[]='item=?';$params[]=$filterFund;}
  if($filterStatus!=='all'){$conditions[]="($effective)=?";$params[]=$filterStatus;}
  $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
  $historyCount=(int)query($db,"SELECT COUNT(*) FROM donations".$where,$params)->fetchColumn();
  $pages=max(1,(int)ceil($historyCount/50));$page=min($pages,max(1,(int)($_GET['page']??1)));
  $offset=($page-1)*50;
  $rows=query($db,"SELECT ref,item,amount,bank_ref,created,verified_at,expires,$effective AS state FROM donations".$where." ORDER BY created DESC,ref DESC LIMIT 50 OFFSET ".$offset,$params)->fetchAll();
 }
 if($view==='reports'||$view==='dashboard')$auditRows=query($db,"SELECT ref,action,at FROM audit ORDER BY id DESC LIMIT 100")->fetchAll();
}
function adminSidebarLogo():string{
 // Use the preserved original local artwork, independent of browser image requests.
 $file=__DIR__.'/assets/admin-dialysis-logo.webp';
 $bytes=is_readable($file)?file_get_contents($file):false;
 return is_string($bytes)&&$bytes!==''?'data:image/webp;base64,'.base64_encode($bytes):'/assets/admin-dialysis-logo.webp';
}
function adminMenuIcon(string $key):string{
 // Fixed decorative SVGs, served inline; no external icon font, script or CDN.
 $paths=[
 'dashboard'=>'<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
 'donations'=>'<path d="M20 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-2"/><rect x="15" y="8" width="7" height="8" rx="2"/><path d="M18 12h.01M3 7h15"/>',
 'projects'=>'<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 7v6M9 10h6M8 21v-5h8v5"/>',
 'corporate'=>'<path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M17 9h2a2 2 0 0 1 2 2v10M9 7h4M9 11h4M9 15h4M10 21v-3h2v3"/>',
 'followups'=>'<path d="M8 2v4M16 2v4M3 10h18M21 11V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6"/><circle cx="17.5" cy="17.5" r="4.5"/><path d="M17.5 15v2.5l1.5 1"/>',
 'reports'=>'<path d="M3 3v18h18M7 16v-3M12 16V8M17 16V5"/><path d="m6 8 4-4 4 2 4-3"/>',
 'settings'=>'<path d="m10 2-.5 3.1-2 .9-2.6-1.7-2.1 2.1 1.7 2.6-.9 2-3.1.5v3l3.1.5.9 2-1.7 2.6 2.1 2.1 2.6-1.7 2 .9.5 3.1h3l.5-3.1 2-.9 2.6 1.7 2.1-2.1-1.7-2.6.9-2 3.1-.5v-3l-3.1-.5-.9-2 1.7-2.6-2.1-2.1L15.5 6l-2-.9L13 2z" transform="translate(1 0) scale(.92)"/><circle cx="11.6" cy="12" r="3"/>'];
 return '<svg class="admin-menu-icon" xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$key]??'').'</svg>';
}
function adminNav(string $view,string $csrTab,string $reportTab,string $csrReport):array{
 $group=match($view){'dashboard'=>'dashboard','donations','verification','reservations','building'=>'donations','equipment','quotations'=>'projects','csr'=>match($csrTab){'followups'=>'followups','reports'=>$csrReport==='impact'?'projects':'reports',default=>'corporate'},'reports'=>'reports',default=>'settings'};
 $modules=[
 'dashboard'=>['Executive Dashboard','?admin=1&view=dashboard',[]],
 'donations'=>['Donation Management','?admin=1&view=donations',[['Donation register','?admin=1&view=donations',$view==='donations'],['Reservations & bank verification','?admin=1&view=verification',$view==='verification'],['Permanent revenue fund','?admin=1&view=building',$view==='building']]],
 'projects'=>['Project Management','?admin=1&view=equipment',[['Funding register','?admin=1&view=equipment',$view==='equipment'],['Supplier quotations','?admin=1&view=quotations',$view==='quotations'],['Procurement & implementation','?admin=1&view=csr&tab=reports&report=impact',$view==='csr'&&$csrReport==='impact']]],
 'corporate'=>['Corporate Management','?admin=1&view=csr&tab=companies',[['Companies','?admin=1&view=csr&tab=companies',$csrTab==='companies'],['Enquiries','?admin=1&view=csr&tab=enquiries',$csrTab==='enquiries'],['Proposals & approvals','?admin=1&view=csr&tab=proposals',$csrTab==='proposals'],['Commitments & receipt linking','?admin=1&view=csr&tab=commitments',$csrTab==='commitments']]],
 'followups'=>['Follow-up Centre','?admin=1&view=csr&tab=followups',[]],
 'reports'=>['Reports & Audit','?admin=1&view=reports',[['Financial reports','?admin=1&view=reports',$view==='reports'&&$reportTab==='financial'],['CSR reports','?admin=1&view=csr&tab=reports',$view==='csr'&&$csrReport==='funding'],['Activity logs','?admin=1&view=reports&tab=audit',$view==='reports'&&$reportTab==='audit']]],
 'settings'=>['Settings','?admin=1&view=settings',[]]];
 return [$group,$modules];
}
function dt($ts):string{return $ts?date('d M Y, h:i A',(int)$ts):'—';}
function fundoptions(array $names,string $chosen=''):void{foreach($names as $id=>$name){?><option value="<?=h($id)?>" <?=$chosen===$id?'selected':''?>><?=h($name)?></option><?php }}
function metric(string $label,string $value,string $note=''):void{?><article class="metric"><span><?=h($label)?></span><strong><?=h($value)?></strong><?php if($note!==''):?><small><?=h($note)?></small><?php endif;?></article><?php }
function progressCell(array $s):void{if($s['proposed_target']===null){echo 'Awaiting approval';return;}$pct=100*$s['verified']/$s['proposed_target'];?><div class="progress-cell"><progress max="100" value="<?=min(100,$pct)?>" aria-label="<?=h($s['name'])?> verified progress"></progress><small><?=h(number_format($pct,1))?>%</small></div><?php }
function collectionTable(array $funds):void{?><div class="table-wrap"><table><thead><tr><th>Fund / equipment</th><th>Proposed target</th><th>Verified</th><th>Pending</th><th>Available</th><th>Progress</th></tr></thead><tbody><?php foreach($funds as $s):?><tr><td><b><?=h($s['name'])?></b><small><?=h($s['id'])?></small></td><td><?=$s['proposed_target']===null?'Awaiting approval':h(money($s['proposed_target']))?></td><td><?=h(money($s['verified']))?></td><td><?=h(money($s['pending']))?></td><td><?=$s['available']===null?'—':h(money($s['available']))?></td><td><?php progressCell($s)?></td></tr><?php endforeach;?></tbody></table></div><?php }
function historyTable(array $rows,array $names):void{if(!$rows){?><div class="empty"><b>No matching donation records</b><p>Bank-confirmed receipts and submitted reservations will appear here.</p></div><?php return;}?><div class="table-wrap"><table><thead><tr><th>Reference / fund</th><th>Amount</th><th>Status</th><th>Bank reference</th><th>Created (IST)</th><th>Verified (IST)</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=h($r['ref'])?></b><small><?=h($names[$r['item']]??$r['item'])?></small></td><td><?=h(money($r['amount']))?></td><td><span class="status <?=h($r['state'])?>"><?=h(ucfirst($r['state']))?></span></td><td><?=h($r['bank_ref']??'—')?></td><td><?=h(dt($r['created']))?></td><td><?=h(dt($r['verified_at']))?></td></tr><?php endforeach;?></tbody></table></div><?php }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($adminPage?'SHADE | Administration':'SHADE | Collection progress')?></title>
<style>
:root{color-scheme:light;--olive:#53643a;--dark:#253223;--lime:#b3cf69;--line:#dce4d5;--muted:#626d5c;--bg:#f4f6f1}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:#243022;font:14px/1.55 system-ui,-apple-system,BlinkMacSystemFont,sans-serif}a{color:var(--olive)}h1,h2,h3,p{margin:0}h1{font-size:clamp(24px,3vw,32px);line-height:1.2}h2{font-size:18px;line-height:1.4}h3{font-size:16px}p{color:var(--muted)}small{display:block;color:var(--muted);font-size:12px}button,input,select{font:inherit}button,.button{background:var(--olive);border:1px solid var(--olive);color:#fff;border-radius:9px;padding:11px 16px;font-weight:650;min-height:44px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}button:hover,.button:hover{background:#435430}.secondary{background:white;color:var(--olive);border-color:var(--line)}.secondary:hover{background:#edf2e6}.danger{background:white;color:#9f392d;border-color:#dec2bc}.danger:hover{background:#faece8}a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid #8fa64e;outline-offset:2px}input,select{border:1px solid #cbd5c2;border-radius:9px;background:#fff;padding:11px 12px;width:100%;min-width:0;color:#243022}label{display:grid;gap:5px;font-weight:600;min-width:0}form{margin:0}progress{width:100%;height:9px;accent-color:#71834b}header.top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:20px 0;margin-bottom:8px}.layout{display:grid;grid-template-columns:232px minmax(0,1fr);min-height:100vh}.side{background:var(--dark);color:#fff;padding:24px 16px;position:sticky;top:0;height:100vh;overflow:auto;display:flex;flex-direction:column;gap:20px}.brand{display:flex;align-items:center;gap:12px}.brand img{width:54px;height:54px;object-fit:contain;background:white;border-radius:10px;padding:4px}.brand strong{display:block;font-size:17px}.side small{color:#bdc9b6}.side nav{display:grid;gap:4px}.side nav a{display:flex;gap:12px;align-items:center;text-decoration:none;color:#e5ebdf;padding:11px 12px;border-radius:8px;min-height:44px}.side nav a[aria-current="page"]{background:#465b37;color:#fff;font-weight:700}.side nav a:hover{background:#394d30}.side .footer{margin-top:auto;display:grid;gap:12px}.side .footer a{color:#e5ebdf}.side button{width:100%;border-color:#798a67;background:transparent}.main{max-width:1500px;width:100%;padding:20px clamp(16px,3vw,40px) 48px;margin:auto;align-self:start}.panel{background:white;border:1px solid var(--line);border-radius:14px;padding:clamp(16px,2vw,24px);margin-top:18px}.panel-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px}.metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:16px 0}.metric{min-width:0;background:white;border:1px solid var(--line);border-radius:12px;padding:16px}.metric span{color:var(--muted);font-weight:600;font-size:12px}.metric strong{display:block;font-size:clamp(18px,2.1vw,26px);line-height:1.25;font-variant-numeric:tabular-nums;margin:7px 0;color:var(--olive);overflow-wrap:anywhere}.two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.two>.panel{min-width:0}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.form-grid .full{grid-column:1/-1}.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;font-variant-numeric:tabular-nums}th,td{padding:12px 10px;border-bottom:1px solid #e9eee5;text-align:left;vertical-align:middle}th{background:#f6f8f4;color:#55644e;font-size:11px;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap}td small{margin-top:4px}td{font-size:13px}.progress-cell{min-width:90px}.status{display:inline-block;font-size:12px;padding:4px 9px;border:1px solid var(--line);border-radius:30px;background:#f3f5f1;color:#51604b;font-weight:600}.status.verified{color:#285c35;background:#e9f2e8;border-color:#c3ddc4}.status.pending{color:#89571b;background:#faf4e6;border-color:#ecddba}.status.rejected,.status.expired{color:#73534d;background:#f6efed;border-color:#e5d5d1}.notice{padding:12px 16px;border:1px solid #e6d8b9;border-radius:10px;background:#fcf8ee;color:#73551b;margin:10px 0 18px}.message{padding:14px;border:1px solid var(--line);border-radius:10px;background:white;margin-bottom:14px}.empty{padding:28px 12px;text-align:center;border:1px dashed var(--line);border-radius:10px;background:#fafbf9}.empty p{margin-top:6px}.entry{border:1px solid var(--line);padding:14px;border-radius:10px;margin-top:10px}.entry .actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.entry form{display:grid;gap:8px}.filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-bottom:16px}.filters label{flex:1 1 160px}.pagination{display:flex;gap:12px;align-items:center;justify-content:flex-end;margin-top:14px}.login-wrap{max-width:440px;margin:clamp(24px,10vh,100px) auto;padding:16px}.login-wrap .panel{padding:28px}.login-wrap img{display:block;width:min(100%,300px);height:auto;object-fit:contain;margin:0 auto 20px}.login-wrap h1{text-align:center}.login-wrap p{text-align:center;margin:10px 0 20px}.login-wrap form{display:grid;gap:16px}.login-wrap button{width:100%}.public-wrap{max-width:1120px;margin:auto;padding:24px}.checklist{display:grid;gap:10px}.checklist div{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line)}.setting-label{font-weight:600}.top .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:var(--olive);text-transform:uppercase;margin-bottom:6px}.top p{margin-top:6px}.panel p+form{margin-top:16px}
@media(max-width:1050px){.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.two{grid-template-columns:1fr}}
@media(max-width:760px){.layout{grid-template-columns:1fr}.side{height:auto;position:static;padding:16px;gap:12px}.side nav{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.side nav a{font-size:12px;padding:8px}.side .footer{display:flex;align-items:center;justify-content:space-between}.side .footer button{width:auto}.main{padding:12px 16px 32px}.form-grid{grid-template-columns:1fr}.metric{padding:12px}.metric strong{font-size:20px}.panel{padding:14px}.top{padding:12px 0!important}}
.admin-subnav{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}.admin-subnav a{background:white;border:1px solid var(--line);border-radius:9px;padding:9px 13px;text-decoration:none;min-height:44px;display:inline-flex;align-items:center;font-weight:600}.admin-subnav a[aria-current="page"]{background:var(--olive);border-color:var(--olive);color:#fff}.admin-subnav a:focus-visible{outline:3px solid #8fa64e;outline-offset:2px}.compact-overview{display:flex;flex-wrap:wrap;gap:8px 22px;margin:8px 0;font-size:12px;color:var(--muted)}.compact-overview b{color:var(--dark)}.side nav a[aria-current="page"]{box-shadow:inset 3px 0 0 #b3cf69}.side .admin-sidebar-brand{flex-shrink:0;min-width:0;display:block}.side .admin-sidebar-brand img{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:560/239;object-fit:contain;background:#fff;border:1px solid #dce4d5;border-radius:10px;padding:4px;opacity:1;visibility:visible}@media(max-width:760px){.side .admin-sidebar-brand img{max-width:240px;margin-inline:auto}}#admin-main-nav .admin-menu-icon{display:block;width:22px;height:22px;flex:0 0 22px;color:#c4daaa}#admin-main-nav a[aria-current="page"] .admin-menu-icon{color:#e5f2cd}#admin-main-nav .admin-menu-label{min-width:0;overflow-wrap:anywhere;line-height:1.35}@media(max-width:760px){#admin-main-nav a{gap:7px}#admin-main-nav .admin-menu-icon{width:19px;height:19px;flex-basis:19px}}
</style></head><body>
<?php if($adminPage&&!$isAdmin):?>
<main class="login-wrap"><section class="panel"><img src="<?=h(adminSidebarLogo())?>" alt="Shade Pookoya Thangal Dialysis Center" width="560" height="239"><h1>Admin login</h1><p>SHADE Charity Cell · Secure collection management</p><?php if($msg!==''):?><div class="message" role="status"><?=h($msg)?></div><?php endif;?><form method="post" action="?admin=1"><?=token()?><input type="hidden" name="action" value="login"><label>Administrator password<input type="password" name="password" autocomplete="current-password" required></label><button>Sign in securely</button></form><p><a href="./">Return to public website</a></p></section></main>
<?php elseif($isAdmin):?>
<?php [$activeModule,$adminModules]=adminNav($view,$csrTab??'',$reportTab,$csrReport);$module=$adminModules[$activeModule];?>
<div class="layout"><aside class="side"><div class="brand admin-sidebar-brand"><img id="admin-sidebar-logo" src="<?=h(adminSidebarLogo())?>" alt="Shade Pookoya Thangal Dialysis Center, Shihab Thangal Kariunya Bhavan, Kadappadi" width="560" height="239" loading="eager" decoding="sync"></div><nav aria-label="Administration" id="admin-main-nav"><?php foreach($adminModules as $key=>$entry):?><a href="<?=h($entry[1])?>" <?=$key===$activeModule?'aria-current="page"':''?>><?=adminMenuIcon($key)?><span class="admin-menu-label"><?=h($entry[0])?></span></a><?php endforeach;?></nav><div class="footer"><a href="./">View public website ↗</a><form method="post" action="?admin=1"><?=token()?><button name="action" value="logout">Sign out</button></form></div></aside>
<main class="main"><header class="top"><div><div class="eyebrow">SHADE · Private administration</div><h1><?=h($module[0])?></h1><p>Verified bank receipts only · <?=h(date('d M Y'))?> · IST</p></div><a class="button secondary" href="<?=h('?'.http_build_query(array_intersect_key($_GET,array_flip(['admin','view','tab','report','source','fund','status','page','edit']))+['admin'=>1,'view'=>$view]))?>">Refresh</a></header>
<?php if($module[2]):?><nav class="admin-subnav" aria-label="<?=h($module[0])?>"><?php foreach($module[2] as $entry):?><a href="<?=h($entry[1])?>" <?=$entry[2]?'aria-current="page"':''?>><?=h($entry[0])?></a><?php endforeach;?></nav><?php endif;?>
<?php if($msg!==''):?><div class="message" role="status"><?=h($msg)?></div><?php endif;?>
<?php if($view==='dashboard'):?>
<?php $csrStats=isset($csr)&&$csr?csrDashboardStats($csr,$db):null;$supplierDue=0;foreach($rfqRows as $rr)if($rr['follow_up']!==''&&$rr['follow_up']<=date('Y-m-d')&&!in_array($rr['state'],['received','reviewed'],true))$supplierDue++;?>
<div class="metrics"><?php metric('Equipment target',money($total),'11 proposed equipment requirements');metric('Verified donations',money($verified+$build['verified']+$dialysisVerified),'Equipment + building + dialysis');metric('Building fund received',money($build['verified']),'Separate fund');metric('CSR commitments',$csrStats?money($csrStats['committed']):'Unavailable','Not collections');?></div>
<div class="metrics"><?php metric('Active corporate enquiries',$csrStats?(string)$csrStats['active']:'Unavailable');metric('Pending verification',(string)($counts['pending']??0));metric('Follow-ups due',$csrStats?(string)($csrStats['due']+$supplierDue):(string)$supplierDue,$csrStats?'Corporate + supplier':'Supplier only; CSR unavailable');metric('Approved proposals',$csrStats?(string)$csrStats['approved']:'Unavailable');?></div>
<div class="compact-overview"><span>Equipment verified <b><?=h(money($verified))?></b></span><span>Reserved / pending <b><?=h(money($pending))?></b></span><span>Available to sponsor <b><?=h(money($available))?></b></span><span>Equipment fully funded <b><?=h((string)$funded)?> / 11</b></span><span>Verified receipts <b><?=h((string)$receiptCount)?></b></span></div>
<div class="two"><section class="panel"><div class="panel-head"><h2>Equipment collection</h2><a href="?admin=1&amp;view=equipment">Funding register</a></div><progress aria-label="Equipment verified progress" max="<?=$total?>" value="<?=min($total,$verified)?>"></progress><p><?=h(money($verified))?> of <?=h(money($total))?> received · <?=h(number_format(100*$verified/$total,1))?>%</p></section><section class="panel"><div class="panel-head"><h2>Permanent revenue fund</h2><a href="?admin=1&amp;view=building">Manage target</a></div><?php progressCell($build)?><p><?=h(money($build['verified']))?> verified · <?=h(money($build['pending']))?> pending · Target <?=$building===null?'not set':h(money($building))?></p></section></div>
<?php if($csrStats):csrRender($csr,$db,$names,$summary,'overview',$rfqItems,$vendors,$rfqStates,$rfqRows);else:?><p class="notice">CSR overview currently unavailable. Donation management remains operational.</p><?php endif;?>
<div class="two"><section class="panel"><div class="panel-head"><h2>Bank verification queue</h2><a class="button" href="?admin=1&amp;view=verification">Open verification</a></div><?php if(!$livePending):?><div class="empty">No pending submissions.</div><?php else:?><p><?=h((string)($counts['pending']??0))?> active pending submissions require review.</p><?php endif;?></section><section class="panel"><div class="panel-head"><h2>Recent activity</h2><a href="?admin=1&amp;view=reports&amp;tab=audit">All activity logs</a></div><?php $recent=[];foreach(array_slice($auditRows,0,4) as $a)$recent[]=['at'=>$a['at'],'label'=>$a['action'],'source'=>'Ledger'];if($csrStats)foreach(query($csr,'SELECT action,at FROM activity ORDER BY id DESC LIMIT 4') as $a)$recent[]=['at'=>$a['at'],'label'=>$a['action'],'source'=>'CSR'];usort($recent,fn($a,$b)=>$b['at']<=>$a['at']);if(!$recent):?><div class="empty">No activity recorded yet.</div><?php else:foreach(array_slice($recent,0,5) as $a):?><div class="entry"><small><?=h(dt($a['at']))?> · <?=h($a['source'])?></small><?=h($a['label'])?></div><?php endforeach;endif;?></section></div>
<?php elseif($view==='donations'||$view==='building'):?>
<?php if($view==='building'):?><div class="metrics"><?php metric('Approved target',$building===null?'Not set':money($building));metric('Verified collection',money($build['verified']));metric('Awaiting verification',money($build['pending']));metric('Remaining',$building===null?'Not set':money(max(0,$building-$build['verified'])));?></div><section class="panel"><div class="panel-head"><h2>Approved construction target</h2></div><p>Enter the target approved by SHADE. Building contributions have no equipment reservation or expiry.</p><form class="form-grid" method="post" action="?admin=1&amp;view=building"><?=token()?><input type="hidden" name="action" value="set_building_target"><label>Approved target (₹)<input name="amount" type="number" min="1" max="100000000" step="1" value="<?=h($building??'')?>" required></label><div class="full"><button>Save approved target</button></div></form></section><?php endif;?>
<?php if($view==='building'):?><section class="panel"><div class="panel-head"><h2>Building contribution register</h2><a class="button" href="?admin=1&amp;view=donations&amp;fund=BUILD">Open filtered donation register</a></div><p>All receipts remain in the common donation register. Building funds are accounted for separately.</p></section><?php else:?>
<section class="panel"><div class="panel-head"><h2>Donation register</h2><a class="button" href="?admin=1&amp;view=verification">Record verified receipt</a></div><form class="filters" method="get"><input type="hidden" name="admin" value="1"><input type="hidden" name="view" value="<?=h($view)?>"><?php if($view==='donations'):?><label>Fund<select name="fund"><option value="all">All funds</option><?php fundoptions($names,$filterFund)?></select></label><?php endif;?><label>Status<select name="status"><option value="all">All statuses</option><?php foreach(['verified','pending','expired','rejected'] as $s):?><option value="<?=h($s)?>" <?=$s===$filterStatus?'selected':''?>><?=h(ucfirst($s))?></option><?php endforeach;?></select></label><button>Apply filters</button></form><?php historyTable($rows,$names)?><div class="pagination"><?php $q=['admin'=>1,'view'=>$view,'fund'=>$filterFund,'status'=>$filterStatus];if($page>1):?><a href="?<?=h(http_build_query($q+['page'=>$page-1]))?>">Previous</a><?php endif;?><small><?=h((string)$historyCount)?> records · Page <?=$page?> / <?=$pages?></small><?php if($page<$pages):?><a href="?<?=h(http_build_query($q+['page'=>$page+1]))?>">Next</a><?php endif;?></div></section><?php endif;?>
<?php elseif($view==='reservations'||$view==='verification'):?>
<?php if($view==='verification'):?><section class="panel"><div class="panel-head"><h2>Record bank-confirmed contribution</h2></div><p>Match the exact amount and unique transaction reference against SHADE’s bank statement. Do not record unconfirmed or test payments.</p><form class="form-grid" method="post" action="?admin=1&amp;view=verification"><?=token()?><input type="hidden" name="action" value="record"><label>Fund<select name="item"><?php fundoptions($names)?></select></label><label>Confirmed amount (₹)<input type="number" name="amount" min="1" max="100000000" step="1" required></label><label class="full">Unique bank transaction reference<input name="bank_ref" maxlength="64" required autocomplete="off"></label><div class="full"><button>Record verified receipt</button></div></form></section><?php endif;?>
<div class="metrics"><?php metric('Active pending',(string)($counts['pending']??0));metric('Expired',(string)($counts['expired']??0));metric('Rejected',(string)($counts['rejected']??0));metric('Public reservations',$public?'Enabled':'Disabled');?></div>
<section class="panel"><div class="panel-head"><h2>Pending bank verification & active reservations</h2></div><div class="filters"><a href="?admin=1&amp;view=donations&amp;status=pending">Pending register</a><a href="?admin=1&amp;view=donations&amp;status=expired">Expired holds</a><a href="?admin=1&amp;view=donations&amp;status=rejected">Rejected submissions</a><a href="?admin=1&amp;view=donations&amp;fund=BUILD&amp;status=pending">Building submissions</a></div><p>Equipment holds expire after 30 minutes; building and dialysis submissions do not expire. Pending amounts never count as verified receipts. Showing up to 100 oldest active submissions.</p><?php if(!$livePending):?><div class="empty">No active pending submissions.</div><?php endif;foreach($livePending as $r):?><article class="entry"><h3><?=h($names[$r['item']]??$r['item'])?> · <?=h(money($r['amount']))?></h3><small><?=h($r['ref'])?> · Created <?=h(dt($r['created']))?> · <?=$r['expires']?'Expires '.h(dt($r['expires'])):'No reservation expiry'?></small><?php if($view==='verification'):?><form method="post" action="?admin=1&amp;view=verification"><?=token()?><input type="hidden" name="ref" value="<?=h($r['ref'])?>"><label>Bank transaction reference for exact amount<input name="bank_ref" maxlength="64" autocomplete="off"></label><div class="actions"><button name="action" value="verify">Verify confirmed payment</button><button class="danger" name="action" value="reject">Reject / release</button></div></form><?php endif;?></article><?php endforeach;?><?php if($view==='reservations'):?><p><a href="?admin=1&amp;view=verification">Go to bank verification</a> · <a href="?admin=1&amp;view=donations&amp;status=expired">View expired holds</a></p><?php endif;?></section>
<?php elseif($view==='equipment'):?>
<div class="metrics"><?php metric('Equipment requirements','11');metric('Proposed target',money($total));metric('Fully funded',(string)$funded);metric('Available',money($available));?></div><section class="panel"><div class="panel-head"><h2>Master funding register · equipment, building and dialysis funds</h2><a class="button" href="?admin=1&amp;view=quotations">Request updated quotations</a></div><p>Existing historical quotation values are retained. Procurement, invoice and installation evidence must be confirmed separately before publication.</p><?php collectionTable($summary)?></section>
<?php elseif($view==='quotations'):?>
<?php $received=0;$contacted=0;$overdue=0;foreach($rfqRows as $rr){if(in_array($rr['state'],['received','reviewed'],true))$received++;if($rr['state']!=='not_requested')$contacted++;if($rr['follow_up']!==''&&$rr['follow_up']<=date('Y-m-d')&&!in_array($rr['state'],['received','reviewed'],true))$overdue++;}?>
<div class="metrics"><?php metric('Historical offers',(string)count($rfqItems),'11 equipment categories · 3 suppliers');metric('Contact recorded',(string)$contacted);metric('Quotations received',(string)$received);metric('Follow-ups due',(string)$overdue);?></div>
<section class="panel"><div class="panel-head"><h2>Request updated supplier quotations</h2></div><p>All competing offers from the four original quotation PDFs are grouped by equipment category. Blue Dart item totals include the original 5% GST allocation; reconfirm current taxes and specifications. Each supplier/model has independent tracking. The historical prices are not directly comparable without reviewing specifications. Verify contact details and model availability. WhatsApp and email open a prepared message for you to review and send; opening a link does not send or mark it as requested. For calls, use the phone link. Record contact status after sending. Revised quotes do not modify donation targets.</p></section>
<?php $lastFund='';foreach($rfqItems as $id=>$offer):[$vendor,$model,$oldQuote]=$offer;$fund=explode('_',$id,2)[0];$oldPrice=array_key_exists(3,$offer)?$offer[3]:$targets[$fund];$v=$vendors[$vendor];$rr=$rfqRows[$id]??[];$state=$rr['state']??'not_requested';$phone=$rr['phone']??$v['phone'];$email=($rr['email']??'')!==''?$rr['email']:$v['email'];$person=$rr['contact_name']??$v['person'];$cc=$v['cc']??'';
$oldPriceText=$oldPrice===null?'requires clarification (original BC 760 table states RRC, while the following page lists ₹7,67,000 including GST)':money($oldPrice);
if($lastFund!==$fund):$lastFund=$fund;?><h2 style="margin-top:28px"><?=h($names[$fund])?></h2><small>Current fundraising target: <?=h(money($targets[$fund]))?> · unchanged</small><?php endif;
$subject='SHADE | Revised quotation | '.$names[$fund].' | '.$oldQuote;
$body="Dear ".$v['name']." team,\n\nSHADE Charitable Trust, Kadappadi, Malappuram, is reviewing the equipment requirements for its proposed diagnostic and laboratory facility. Please provide your best current written quotation for ".$names[$fund]." (".$model.").\n\nPlease include exact make/model, specifications and included accessories, quantity, itemized base price and GST, total including GST, delivery and installation, training, warranty, AMC/service and consumable costs, payment terms, quotation validity, and any charitable-institution discount. Please confirm model availability and suggest a comparable option separately if discontinued.\n\nPrevious quotation: ".$oldQuote.". Historical GST-inclusive amount: ".$oldPriceText.". Please refer to this original offer and provide an updated quotation with any changes clearly indicated.\n\nKindly address your revised quotation to SHADE Charitable Trust, Kadappadi. Please reply to this message.\n\nThank you,\nSHADE Charitable Trust";
?>
<section class="panel" id="rfq-<?=h($id)?>"><div class="panel-head"><div><h2><?=h($v['name'])?></h2><small><?=h($model)?> · <?=$id===$fund?'Current target basis':'Alternative historical offer'?></small></div><span class="status"><?=h($rfqStates[$state])?></span></div>
<div class="metrics" style="grid-template-columns:repeat(2,minmax(0,1fr))"><?php metric('Original quote',$oldPrice===null?'Clarification needed':money($oldPrice),'Historical GST-inclusive amount');metric('Revised quotation',isset($rr['amount'])?money($rr['amount']):'Not received','GST-inclusive total');?></div><p><b>Original quotation:</b> <?=h($oldQuote)?> · Original contact: <?=h($v['person'])?> · +<?=h($v['phone'])?> · <?=h($v['email'])?><?=$cc!==''?' / '.h($cc):''?></p>
<div class="filters" style="margin-top:12px"><?php if($phone!==''):?><a class="button" href="https://wa.me/<?=h($phone)?>?text=<?=h(rawurlencode($body))?>" target="_blank" rel="noopener noreferrer">WhatsApp request</a><a class="button secondary" href="tel:+<?=h($phone)?>">Call supplier</a><?php endif;?><?php if($email!==''):?><a class="button secondary" href="mailto:<?=h($email)?>?subject=<?=h(rawurlencode($subject))?>&amp;body=<?=h(rawurlencode($body))?><?=$cc!==''?'&amp;cc='.h(rawurlencode($cc)):''?>">Email request</a><?php endif;?></div>
<details><summary>View prepared quotation request</summary><p style="white-space:pre-wrap;margin:12px 0"><?=h($body)?></p></details>
<form class="form-grid" method="post" action="?admin=1&amp;view=quotations#rfq-<?=h($id)?>" style="margin-top:16px"><?=token()?><input type="hidden" name="action" value="save_rfq"><input type="hidden" name="item" value="<?=h($id)?>">
<label>Contact person<input name="contact_name" maxlength="150" value="<?=h($person)?>"></label><label>Phone with country code<input name="phone" maxlength="40" value="<?=h($phone)?>" inputmode="tel"></label>
<label>Supplier email<input type="email" name="email" maxlength="254" value="<?=h($email)?>"></label><label>Request status<select name="state"><?php foreach($rfqStates as $k=>$label):?><option value="<?=h($k)?>" <?=$state===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label>
<label>Revised total including GST (₹)<input type="number" name="quote_amount" min="1" max="100000000" step="1" value="<?=h($rr['amount']??'')?>"></label><label>New quotation reference / date<input name="quote_ref" maxlength="150" value="<?=h($rr['quote_ref']??'')?>"></label>
<label>Next follow-up date<input type="date" name="follow_up" value="<?=h($rr['follow_up']??'')?>"></label><label>Last updated<input readonly value="<?=h(dt($rr['updated']??null))?>"></label>
<label class="full">Notes (warranty, delivery, terms, document location)<textarea name="notes" maxlength="2000" rows="3" style="font:inherit;border:1px solid #cbd5c2;border-radius:9px;padding:10px;width:100%"><?=h($rr['notes']??'')?></textarea></label><div class="full"><button>Save quotation tracking</button></div></form></section>
<?php endforeach;?>
<?php elseif($view==='reports'):?>
<?php if($reportTab==='financial'):?>
<div class="metrics"><?php metric('Total verified',money($verified+$build['verified']+$dialysisVerified),'Equipment + building + dialysis');metric('Equipment verified',money($verified));metric('Building verified',money($build['verified']));metric('Dialysis verified',money($dialysisVerified));metric('Verified receipts',(string)$receiptCount);?></div><section class="panel"><div class="panel-head"><h2>Financial reporting</h2><a class="button" href="?admin=1&amp;view=equipment">Master funding register</a></div><p>Fund-by-fund targets, verified receipts, pending amounts and available balances are maintained in one funding register.</p><div class="filters" style="margin-top:12px"><a href="?admin=1&amp;view=donations">Donation history</a><a href="?admin=1&amp;view=donations&amp;fund=BUILD">Building fund history</a><a href="?admin=1&amp;view=csr&amp;tab=reports&amp;report=impact">Implementation & impact report</a></div></section>
<?php else:?>
<section class="panel"><div class="panel-head"><h2>Financial ledger audit trail</h2><small>Latest 100 recorded actions</small></div><?php if(!$auditRows):?><div class="empty">No ledger actions recorded yet.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>Time (IST)</th><th>Reference</th><th>Action</th></tr></thead><tbody><?php foreach($auditRows as $r):?><tr><td><?=h(dt($r['at']))?></td><td><?=h($r['ref'])?></td><td><?=h($r['action'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php if(isset($csr)&&$csr):csrActivity($csr);else:?><p class="notice">CSR activity unavailable. Existing ledger audit remains accessible.</p><?php endif;?>
<?php endif;?>
<?php elseif($view==='csr'):?>
<?php csrRender($csr,$db,$names,$summary,$csrTab,$rfqItems,$vendors,$rfqStates,$rfqRows);?>
<?php elseif($view==='settings'):?>
<section class="panel"><div class="panel-head"><h2>Production configuration</h2></div><div class="checklist"><div><span class="setting-label">Central ledger</span><span class="status verified">Connected</span></div><div><span class="setting-label">Public reservations</span><span class="status <?=$public?'verified':'pending'?>"><?=$public?'Enabled':'Disabled'?></span></div><div><span class="setting-label">Online payment processing</span><span class="status pending">Disabled</span></div><div><span class="setting-label">Equipment reservation expiry</span><span>30 minutes</span></div><div><span class="setting-label">Bank reconciliation</span><span>Manual confirmation</span></div><div><span class="setting-label">Admin session duration</span><span>30 minutes</span></div><div><span class="setting-label">Building target</span><a href="?admin=1&amp;view=building">Manage approved target</a></div></div><p class="notice">Payment settings require approved private server configuration and separate testing. Passwords and bank credentials are not displayed. Backup scheduling and restore verification must be completed on the server.</p></section>
<?php endif;?>
</main></div>
<?php else:?>
<main class="public-wrap"><header class="top"><div class="brand"><img src="assets/shade-logo.webp" alt="SHADE"><div><h1>Collection progress</h1><p>Only bank-confirmed contributions count as received.</p></div></div><a href="./">Return to website</a></header><?php if($msg!==''):?><div class="message" role="status"><?=h($msg)?></div><?php endif;?><section class="panel"><?php collectionTable($summary)?></section>
<?php if($public):?><section class="panel"><h2>Submit contribution interest</h2><p>Equipment holds last 30 minutes. Building and dialysis contributions have no reservation. No payment instructions are issued.</p><form class="form-grid" method="post"><?=token()?><input type="hidden" name="action" value="reserve"><label>Fund<select name="item"><?php fundoptions($names,is_string($_GET['item']??null)?$_GET['item']:'')?></select></label><label>Whole rupees<input name="amount" type="number" min="1" max="100000000" step="1" required></label><div class="full"><button>Submit</button></div></form></section><?php endif;?></main>
<?php endif;?></body></html>
