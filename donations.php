<?php
declare(strict_types=1);
// Staged ledger. Nothing is enabled until an operator supplies private configuration.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; style-src 'self' 'unsafe-inline'");
function fail(int $code,string $msg): never { http_response_code($code); header('Content-Type: text/plain; charset=UTF-8'); exit($msg); }
$private = dirname(__DIR__).'/shade-private';
$config = $private.'/config.php';
if (!is_file($config)) fail(503,'SHADE central ledger is not configured. No live payment is accepted.');
$c = require $config;
if (!is_array($c) || ($c['enabled']??false)!==true || empty($c['admin_password_hash']) || !is_dir($private)) fail(503,'SHADE ledger disabled.');
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') fail(403,'HTTPS required.');
// Fixed public assets only; files reside outside the web root and cannot execute.
$mediaNames=['chairman.webp','reception.webp','conference.webp','lounge.webp','dialysis-room.webp','office.webp','ambulance.webp','patient-transport.webp','echo.webp','ct.webp','mri.webp','urine.webp','organisation-brochure.pdf','diagnostic-brochure.pdf','annual-report.pdf','financial-report.pdf'];
$mediaDir=$private.'/public-media';
if(isset($_GET['media'])){
 $name=$_GET['media'];
 if(!is_string($name)||!in_array($name,$mediaNames,true)||!is_file($mediaDir.'/'.$name)||is_link($mediaDir.'/'.$name))fail(404,'Media not available.');
 $pdf=str_ends_with($name,'.pdf');
 header('Content-Type: '.($pdf?'application/pdf':'image/webp'));
 if($pdf)header('Content-Disposition: attachment; filename="'.$name.'"');
 header('Content-Length: '.filesize($mediaDir.'/'.$name));readfile($mediaDir.'/'.$name);exit;
}
ini_set('session.use_strict_mode','1');
session_name('SHADE_LEDGER');
session_set_cookie_params(['lifetime'=>0,'path'=>'/donations.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
$targets=['US'=>2800000,'XR'=>2940000,'EC'=>134400,'TM'=>472500,'CH'=>472000,'HA'=>395300,'EL'=>84000,'HO'=>767000,'SE'=>129800,'NE'=>136500,'SU'=>157500];
$names=['US'=>'Colour Doppler ultrasound','XR'=>'Digital X-ray','EC'=>'12-channel ECG','TM'=>'Cardiac treadmill','CH'=>'Chemistry analyzer','HA'=>'Hematology analyzer','EL'=>'Electrolyte analyzer','HO'=>'Hormone analyzer','SE'=>'Semi-automatic chemistry','NE'=>'Nephelometry analyzer','SU'=>'Lab supplies & accessories','BUILD'=>'Permanent revenue building fund'];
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
 CREATE TABLE IF NOT EXISTS impact_public(id INTEGER PRIMARY KEY CHECK(id=1), start_date TEXT NOT NULL, end_date TEXT NOT NULL, metrics TEXT NOT NULL, published INTEGER NOT NULL CHECK(published IN (0,1)), updated INTEGER NOT NULL);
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
$impactLabels=['sessions'=>'Dialysis sessions','patients'=>'Patients supported','ambulance'=>'Ambulance trips','transport'=>'Patient transport trips','aids'=>'Medical aids provided','blood'=>'Blood donation assistance'];
$impactRow=query($db,'SELECT * FROM impact_public WHERE id=1')->fetch();
$impactValues=$impactRow?json_decode($impactRow['metrics'],true):[];
if(!is_array($impactValues))$impactValues=[];
$mediaPresent=array_values(array_filter($mediaNames,fn($n)=>is_file($mediaDir.'/'.$n)&&!is_link($mediaDir.'/'.$n)));
$views=['dashboard'=>'Dashboard','donations'=>'Donations','reservations'=>'Reservations','verification'=>'Bank verification','equipment'=>'Equipment management','quotations'=>'Supplier quotations','building'=>'Building fund','reports'=>'Reports & audit','impact'=>'Community impact','media'=>'Homepage media','settings'=>'Settings'];
$view=is_string($_GET['view']??null)&&isset($views[$_GET['view']])?$_GET['view']:'dashboard';
$msg=is_string($_SESSION['flash']??null)?$_SESSION['flash']:'';unset($_SESSION['flash']);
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
    if($i!=='BUILD'){$a=amounts($db,$i);if($n>$targets[$i]-$a['verified']-$a['pending'])throw new DomainException('Amount is no longer available.');}
    $ref='SHADE-'.strtoupper(bin2hex(random_bytes(8)));
    query($db,"INSERT INTO donations(ref,item,amount,status,created,expires,owner) VALUES(?,?,?,'pending',?,?,?)",[$ref,$i,$n,time(),$i==='BUILD'?null:time()+1800,$owner]);
    audit($db,$ref,'submitted');return $ref;
   });
   $msg='Submission reference: '.$ref.'. No payment is collected here. Equipment holds expire after 30 minutes; building submissions do not reserve funds.';
  }elseif($act==='save_impact'){
   if(!$isAdmin)fail(403,'Administrator required.');
   $start=$_POST['start_date']??'';$end=$_POST['end_date']??'';
   $validDate=fn($d)=>is_string($d)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d)&&checkdate((int)substr($d,5,2),(int)substr($d,8,2),(int)substr($d,0,4));
   if(!$validDate($start)||!$validDate($end)||$start>$end||$end>date('Y-m-d',time()+19800))throw new DomainException('Enter a valid completed reporting period.');
   $values=[];foreach($impactLabels as $key=>$label){$v=$_POST[$key]??'';if($v==='')continue;if(!is_string($v)||filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100000000]])===false)throw new DomainException('Enter a non-negative whole number or leave blank.');$values[$key]=(int)$v;}
   $publish=($_POST['publish']??'')==='1'?1:0;if($publish&&!$values)throw new DomainException('Provide at least one verified metric before publication.');
   locked($db,function()use($db,$start,$end,$values,$publish){query($db,'INSERT INTO impact_public(id,start_date,end_date,metrics,published,updated) VALUES(1,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET start_date=excluded.start_date,end_date=excluded.end_date,metrics=excluded.metrics,published=excluded.published,updated=excluded.updated',[$start,$end,json_encode($values,JSON_THROW_ON_ERROR),$publish,time()]);audit($db,'IMPACT',$publish?'Verified aggregate impact published':'Impact draft saved / unpublished');});
   $msg='Impact report saved.';
  }elseif($act==='upload_media'){
   if(!$isAdmin)fail(403,'Administrator required.');
   $uploads=$_FILES['media_files']??null;if(!is_array($uploads)||!is_array($uploads['name']??null)||count($uploads['name'])>16)throw new DomainException('Select up to 16 approved files.');
   $staged=[];$totalBytes=0;
   $validate=function($name,$bytes)use($mediaNames,&$staged,&$totalBytes){
    if(!is_string($name)||!in_array($name,$mediaNames,true)||isset($staged[$name])||!is_string($bytes)||strlen($bytes)>5000000||strlen($bytes)<20)throw new DomainException('Unexpected, duplicate or oversized file.');
    if(str_ends_with($name,'.pdf')){if(($_POST['documents_approved']??'')!=='1'||!str_starts_with($bytes,'%PDF-'))throw new DomainException('PDF publication requires reviewed and approved documents.');}
    else{$info=@getimagesizefromstring($bytes);if(!$info||($info['mime']??'')!=='image/webp'||$info[0]>3000||$info[1]>3000)throw new DomainException('Invalid WebP image.');}
    $totalBytes+=strlen($bytes);if($totalBytes>12000000)throw new DomainException('Upload exceeds 12 MB total.');$staged[$name]=$bytes;
   };
   foreach($uploads['name'] as $k=>$name){
    $tmp=$uploads['tmp_name'][$k]??'';if(($uploads['error'][$k]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||filesize($tmp)>12000000)throw new DomainException('Upload failed or exceeds server limit.');
    if(strtolower(pathinfo($name,PATHINFO_EXTENSION))==='zip'){
     if(!class_exists('ZipArchive'))throw new DomainException('ZIP is unavailable on this server. Unzip the package and select all WebP files instead.');
     $zip=new ZipArchive();if($zip->open($tmp)!==true)throw new DomainException('Cannot open ZIP.');
     try{if($zip->numFiles>16)throw new DomainException('ZIP has too many entries.');for($j=0;$j<$zip->numFiles;$j++){$st=$zip->statIndex($j);$n=$st['name']??'';if(!in_array($n,$mediaNames,true)||($st['size']??0)>5000000)throw new DomainException('ZIP contains unexpected or oversized file.');$validate($n,$zip->getFromIndex($j,5000001));}}finally{$zip->close();}
    }else $validate($name,file_get_contents($tmp));
   }
   if(!$staged)throw new DomainException('No approved files selected.');
   if(!is_dir($mediaDir)&&!mkdir($mediaDir,0700))throw new DomainException('Cannot create media directory.');
   if(is_link($mediaDir))throw new DomainException('Invalid media directory.');
   foreach($staged as $name=>$bytes){$tmp=tempnam($mediaDir,'upload-');if(!$tmp)throw new DomainException('Cannot stage media.');try{if(file_put_contents($tmp,$bytes)!==strlen($bytes)||!chmod($tmp,0600)||!rename($tmp,$mediaDir.'/'.$name))throw new DomainException('Unable to save media.');}finally{if(is_file($tmp))unlink($tmp);}}
   audit($db,'MEDIA','Published approved media: '.implode(', ',array_keys($staged)));
   $msg=count($staged).' media files published.';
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
     if($i!=='BUILD'){$a=amounts($db,$i);if($n>$targets[$i]-$a['verified']-$a['pending'])throw new DomainException('Amount exceeds unreserved balance; reconcile separately.');}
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
  if($isAdmin&&in_array($act,['set_building_target','verify','reject','record','save_rfq','save_impact','upload_media'],true)){
   $_SESSION['flash']=$msg;header('Location: donations.php?admin=1&view='.rawurlencode($view),true,303);exit;
  }
 }catch(DomainException $e){$msg=$e->getMessage();}catch(Throwable $e){error_log('SHADE ledger write failed');$msg='Unable to save. Check duplicate bank reference or contact administrator.';}
}
$summary=[];foreach($names as $id=>$name){$a=amounts($db,$id);$target=$id==='BUILD'?$building:$targets[$id];$summary[]=['id'=>$id,'name'=>$name,'proposed_target'=>$target,'verified'=>$a['verified'],'pending'=>$a['pending'],'available'=>$id==='BUILD'||$target===null?null:max(0,$target-$a['verified']-$a['pending'])];}
if(isset($_GET['summary'])){header('Content-Type: application/json; charset=UTF-8');echo json_encode(['mode'=>'central-ledger','reservations_enabled'=>$public,'payments_enabled'=>false,'equipment_prices'=>'historical estimates awaiting confirmation','funds'=>$summary,'media'=>$mediaPresent,'impact'=>$impactRow&&$impactRow['published']?['start'=>$impactRow['start_date'],'end'=>$impactRow['end_date'],'metrics'=>$impactValues]:null],JSON_THROW_ON_ERROR);exit;}

header('Content-Type: text/html; charset=UTF-8');
date_default_timezone_set('Asia/Kolkata');
$adminPage=isset($_GET['admin'])||$isAdmin;
$equipment=array_values(array_filter($summary,fn($s)=>$s['id']!=='BUILD'));
$build=end($summary);
$total=array_sum(array_column($equipment,'proposed_target'));
$verified=array_sum(array_column($equipment,'verified'));
$pending=array_sum(array_column($equipment,'pending'));
$available=array_sum(array_column($equipment,'available'));
$funded=count(array_filter($equipment,fn($s)=>$s['verified']>=$s['proposed_target']));
$livePending=[];$rows=[];$auditRows=[];$counts=[];$receiptCount=0;$historyCount=0;
$filterFund='all';$filterStatus='all';$page=1;$pages=1;$rfqRows=[];
if($isAdmin){
 if($view==='quotations')foreach(query($db,'SELECT * FROM equipment_rfq') as $rr)$rfqRows[$rr['item']]=$rr;
 // Treat elapsed holds as expired in read views without modifying the underlying ledger.
 $effective="CASE WHEN status='pending' AND expires IS NOT NULL AND expires<=".time()." THEN 'expired' ELSE status END";
 $receiptCount=(int)query($db,"SELECT COUNT(*) FROM donations WHERE status='verified'")->fetchColumn();
 foreach(query($db,"SELECT $effective AS state,COUNT(*) AS n FROM donations GROUP BY state") as $r)$counts[$r['state']]=(int)$r['n'];
 if(in_array($view,['dashboard','reservations','verification'],true))$livePending=query($db,"SELECT ref,item,amount,created,expires FROM donations WHERE status='pending' AND (expires IS NULL OR expires>?) ORDER BY created,ref LIMIT 100",[time()])->fetchAll();
 if($view==='donations'||$view==='building'){
  $filterFund=$view==='building'?'BUILD':(is_string($_GET['fund']??null)&&isset($names[$_GET['fund']])?$_GET['fund']:'all');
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
 if($view==='reports')$auditRows=query($db,"SELECT ref,action,at FROM audit ORDER BY id DESC LIMIT 100")->fetchAll();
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
:root{color-scheme:light;--olive:#53643a;--dark:#253223;--lime:#b3cf69;--line:#dce4d5;--muted:#626d5c;--bg:#f4f6f1}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:#243022;font:14px/1.55 system-ui,-apple-system,BlinkMacSystemFont,sans-serif}a{color:var(--olive)}h1,h2,h3,p{margin:0}h1{font-size:clamp(24px,3vw,32px);line-height:1.2}h2{font-size:18px;line-height:1.4}h3{font-size:16px}p{color:var(--muted)}small{display:block;color:var(--muted);font-size:12px}button,input,select{font:inherit}button,.button{background:var(--olive);border:1px solid var(--olive);color:#fff;border-radius:9px;padding:11px 16px;font-weight:650;min-height:44px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}button:hover,.button:hover{background:#435430}.secondary{background:white;color:var(--olive);border-color:var(--line)}.secondary:hover{background:#edf2e6}.danger{background:white;color:#9f392d;border-color:#dec2bc}.danger:hover{background:#faece8}a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid #8fa64e;outline-offset:2px}input,select{border:1px solid #cbd5c2;border-radius:9px;background:#fff;padding:11px 12px;width:100%;min-width:0;color:#243022}label{display:grid;gap:5px;font-weight:600;min-width:0}form{margin:0}progress{width:100%;height:9px;accent-color:#71834b}header.top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:20px 0;margin-bottom:8px}.layout{display:grid;grid-template-columns:232px minmax(0,1fr);min-height:100vh}.side{background:var(--dark);color:#fff;padding:24px 16px;position:sticky;top:0;height:100vh;overflow:auto;display:flex;flex-direction:column;gap:20px}.brand{display:flex;align-items:center;gap:12px}.brand img{width:54px;height:54px;object-fit:contain;background:white;border-radius:10px;padding:4px}.brand strong{display:block;font-size:17px}.side small{color:#bdc9b6}.side nav{display:grid;gap:4px}.side nav a{display:flex;gap:12px;align-items:center;text-decoration:none;color:#e5ebdf;padding:11px 12px;border-radius:8px;min-height:44px}.side nav a[aria-current="page"]{background:#465b37;color:#fff;font-weight:700}.side nav a:hover{background:#394d30}.side .footer{margin-top:auto;display:grid;gap:12px}.side .footer a{color:#e5ebdf}.side button{width:100%;border-color:#798a67;background:transparent}.main{max-width:1500px;width:100%;padding:20px clamp(16px,3vw,40px) 48px;margin:auto;align-self:start}.panel{background:white;border:1px solid var(--line);border-radius:14px;padding:clamp(16px,2vw,24px);margin-top:18px}.panel-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px}.metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:16px 0}.metric{min-width:0;background:white;border:1px solid var(--line);border-radius:12px;padding:16px}.metric span{color:var(--muted);font-weight:600;font-size:12px}.metric strong{display:block;font-size:clamp(18px,2.1vw,26px);line-height:1.25;font-variant-numeric:tabular-nums;margin:7px 0;color:var(--olive);overflow-wrap:anywhere}.two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.two>.panel{min-width:0}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.form-grid .full{grid-column:1/-1}.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;font-variant-numeric:tabular-nums}th,td{padding:12px 10px;border-bottom:1px solid #e9eee5;text-align:left;vertical-align:middle}th{background:#f6f8f4;color:#55644e;font-size:11px;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap}td small{margin-top:4px}td{font-size:13px}.progress-cell{min-width:90px}.status{display:inline-block;font-size:12px;padding:4px 9px;border:1px solid var(--line);border-radius:30px;background:#f3f5f1;color:#51604b;font-weight:600}.status.verified{color:#285c35;background:#e9f2e8;border-color:#c3ddc4}.status.pending{color:#89571b;background:#faf4e6;border-color:#ecddba}.status.rejected,.status.expired{color:#73534d;background:#f6efed;border-color:#e5d5d1}.notice{padding:12px 16px;border:1px solid #e6d8b9;border-radius:10px;background:#fcf8ee;color:#73551b;margin:10px 0 18px}.message{padding:14px;border:1px solid var(--line);border-radius:10px;background:white;margin-bottom:14px}.empty{padding:28px 12px;text-align:center;border:1px dashed var(--line);border-radius:10px;background:#fafbf9}.empty p{margin-top:6px}.entry{border:1px solid var(--line);padding:14px;border-radius:10px;margin-top:10px}.entry .actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.entry form{display:grid;gap:8px}.filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-bottom:16px}.filters label{flex:1 1 160px}.pagination{display:flex;gap:12px;align-items:center;justify-content:flex-end;margin-top:14px}.login-wrap{max-width:440px;margin:clamp(24px,10vh,100px) auto;padding:16px}.login-wrap .panel{padding:28px}.login-wrap img{display:block;width:88px;height:88px;object-fit:contain;margin:0 auto 20px}.login-wrap h1{text-align:center}.login-wrap p{text-align:center;margin:10px 0 20px}.login-wrap form{display:grid;gap:16px}.login-wrap button{width:100%}.public-wrap{max-width:1120px;margin:auto;padding:24px}.checklist{display:grid;gap:10px}.checklist div{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line)}.setting-label{font-weight:600}.top .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:var(--olive);text-transform:uppercase;margin-bottom:6px}.top p{margin-top:6px}.panel p+form{margin-top:16px}
@media(max-width:1050px){.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.two{grid-template-columns:1fr}}
@media(max-width:760px){.layout{grid-template-columns:1fr}.side{height:auto;position:static;padding:16px;gap:12px}.side nav{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.side nav a{font-size:12px;padding:8px}.side .footer{display:flex;align-items:center;justify-content:space-between}.side .footer button{width:auto}.main{padding:12px 16px 32px}.form-grid{grid-template-columns:1fr}.metric{padding:12px}.metric strong{font-size:20px}.panel{padding:14px}.top{padding:12px 0!important}}
</style></head><body>
<?php if($adminPage&&!$isAdmin):?>
<main class="login-wrap"><section class="panel"><img src="assets/shade-logo.webp" alt="SHADE"><h1>Admin login</h1><p>SHADE Charity Cell · Secure collection management</p><?php if($msg!==''):?><div class="message" role="status"><?=h($msg)?></div><?php endif;?><form method="post" action="?admin=1"><?=token()?><input type="hidden" name="action" value="login"><label>Administrator password<input type="password" name="password" autocomplete="current-password" required></label><button>Sign in securely</button></form><p><a href="./">Return to public website</a></p></section></main>
<?php elseif($isAdmin):?>
<div class="layout"><aside class="side"><div class="brand"><img src="assets/shade-logo.webp" alt="SHADE"><div><strong>SHADE</strong><small>Charity administration</small></div></div><nav aria-label="Administration"><?php foreach($views as $key=>$label):?><a href="?admin=1&amp;view=<?=h($key)?>" <?=$key===$view?'aria-current="page"':''?>><?=h($label)?></a><?php endforeach;?></nav><div class="footer"><a href="./">View public website ↗</a><form method="post" action="?admin=1"><?=token()?><button name="action" value="logout">Sign out</button></form></div></aside>
<main class="main"><header class="top"><div><div class="eyebrow">SHADE · Collection management</div><h1><?=h($views[$view])?></h1><p>Verified bank receipts only · <?=h(date('d M Y'))?> · IST</p></div><a class="button secondary" href="?admin=1&amp;view=<?=h($view)?>">Refresh</a></header>
<?php if($msg!==''):?><div class="message" role="status"><?=h($msg)?></div><?php endif;?>
<?php if($view==='dashboard'):?>
<div class="metrics"><?php metric('Equipment target',money($total),'11 proposed equipment requirements');metric('Equipment verified',money($verified),$funded.' of 11 fully funded');metric('Reserved / pending',money($pending),'Equipment holds only');metric('Available to sponsor',money($available),'Excluding active holds');?></div>
<div class="metrics"><?php metric('Building fund received',money($build['verified']),'Separate from equipment');metric('Building target',$building===null?'Not set':money($building),'Requires trust approval');metric('Verified receipts',(string)$receiptCount,'Both funds');metric('Pending submissions',(string)($counts['pending']??0),'Both funds');?></div>
<div class="two"><section class="panel"><div class="panel-head"><h2>Equipment collection</h2><a href="?admin=1&amp;view=equipment">View equipment</a></div><progress aria-label="Equipment verified progress" max="<?=$total?>" value="<?=min($total,$verified)?>"></progress><p><?=h(money($verified))?> of <?=h(money($total))?> received · <?=h(number_format(100*$verified/$total,1))?>%</p></section><section class="panel"><div class="panel-head"><h2>Permanent revenue fund</h2><a href="?admin=1&amp;view=building">Manage fund</a></div><?php progressCell($build)?><p><?=h(money($build['verified']))?> verified · <?=h(money($build['pending']))?> pending</p></section></div>
<section class="panel"><div class="panel-head"><h2>Collection overview</h2><a href="?admin=1&amp;view=reports">Reports</a></div><?php collectionTable($summary)?></section>
<section class="panel"><div class="panel-head"><h2>Bank verification queue</h2><a class="button" href="?admin=1&amp;view=verification">Open verification</a></div><?php if(!$livePending):?><div class="empty">No pending submissions.</div><?php else:?><p><?=h((string)($counts['pending']??0))?> active pending submissions require review.</p><?php endif;?></section>
<?php elseif($view==='donations'||$view==='building'):?>
<?php if($view==='building'):?><div class="metrics"><?php metric('Approved target',$building===null?'Not set':money($building));metric('Verified collection',money($build['verified']));metric('Awaiting verification',money($build['pending']));metric('Remaining',$building===null?'Not set':money(max(0,$building-$build['verified'])));?></div><section class="panel"><div class="panel-head"><h2>Approved construction target</h2></div><p>Enter the target approved by SHADE. Building contributions have no equipment reservation or expiry.</p><form class="form-grid" method="post" action="?admin=1&amp;view=building"><?=token()?><input type="hidden" name="action" value="set_building_target"><label>Approved target (₹)<input name="amount" type="number" min="1" max="100000000" step="1" value="<?=h($building??'')?>" required></label><div class="full"><button>Save approved target</button></div></form></section><?php endif;?>
<section class="panel"><div class="panel-head"><h2><?=$view==='building'?'Building contributions':'Donation register'?></h2><a class="button" href="?admin=1&amp;view=verification">Record verified receipt</a></div><form class="filters" method="get"><input type="hidden" name="admin" value="1"><input type="hidden" name="view" value="<?=h($view)?>"><?php if($view==='donations'):?><label>Fund<select name="fund"><option value="all">All funds</option><?php fundoptions($names,$filterFund)?></select></label><?php endif;?><label>Status<select name="status"><option value="all">All statuses</option><?php foreach(['verified','pending','expired','rejected'] as $s):?><option value="<?=h($s)?>" <?=$s===$filterStatus?'selected':''?>><?=h(ucfirst($s))?></option><?php endforeach;?></select></label><button>Apply filters</button></form><?php historyTable($rows,$names)?><div class="pagination"><?php $q=['admin'=>1,'view'=>$view,'fund'=>$filterFund,'status'=>$filterStatus];if($page>1):?><a href="?<?=h(http_build_query($q+['page'=>$page-1]))?>">Previous</a><?php endif;?><small><?=h((string)$historyCount)?> records · Page <?=$page?> / <?=$pages?></small><?php if($page<$pages):?><a href="?<?=h(http_build_query($q+['page'=>$page+1]))?>">Next</a><?php endif;?></div></section>
<?php elseif($view==='reservations'||$view==='verification'):?>
<?php if($view==='verification'):?><section class="panel"><div class="panel-head"><h2>Record bank-confirmed contribution</h2></div><p>Match the exact amount and unique transaction reference against SHADE’s bank statement. Do not record unconfirmed or test payments.</p><form class="form-grid" method="post" action="?admin=1&amp;view=verification"><?=token()?><input type="hidden" name="action" value="record"><label>Fund<select name="item"><?php fundoptions($names)?></select></label><label>Confirmed amount (₹)<input type="number" name="amount" min="1" max="100000000" step="1" required></label><label class="full">Unique bank transaction reference<input name="bank_ref" maxlength="64" required autocomplete="off"></label><div class="full"><button>Record verified receipt</button></div></form></section><?php endif;?>
<div class="metrics"><?php metric('Active pending',(string)($counts['pending']??0));metric('Expired',(string)($counts['expired']??0));metric('Rejected',(string)($counts['rejected']??0));metric('Public reservations',$public?'Enabled':'Disabled');?></div>
<section class="panel"><div class="panel-head"><h2><?=$view==='verification'?'Pending bank verification':'Active reservations & building submissions'?></h2></div><p>Equipment holds expire after 30 minutes; building submissions do not expire. Pending amounts never count as verified receipts. Showing up to 100 oldest active submissions.</p><?php if(!$livePending):?><div class="empty">No active pending submissions.</div><?php endif;foreach($livePending as $r):?><article class="entry"><h3><?=h($names[$r['item']]??$r['item'])?> · <?=h(money($r['amount']))?></h3><small><?=h($r['ref'])?> · Created <?=h(dt($r['created']))?> · <?=$r['expires']?'Expires '.h(dt($r['expires'])):'No reservation expiry'?></small><?php if($view==='verification'):?><form method="post" action="?admin=1&amp;view=verification"><?=token()?><input type="hidden" name="ref" value="<?=h($r['ref'])?>"><label>Bank transaction reference for exact amount<input name="bank_ref" maxlength="64" autocomplete="off"></label><div class="actions"><button name="action" value="verify">Verify confirmed payment</button><button class="danger" name="action" value="reject">Reject / release</button></div></form><?php endif;?></article><?php endforeach;?><?php if($view==='reservations'):?><p><a href="?admin=1&amp;view=verification">Go to bank verification</a> · <a href="?admin=1&amp;view=donations&amp;status=expired">View expired holds</a></p><?php endif;?></section>
<?php elseif($view==='equipment'):?>
<div class="metrics"><?php metric('Equipment requirements','11');metric('Proposed target',money($total));metric('Fully funded',(string)$funded);metric('Available',money($available));?></div><section class="panel"><div class="panel-head"><h2>Equipment funding register</h2><a class="button" href="?admin=1&amp;view=quotations">Request updated quotations</a></div><p>Existing historical quotation values are retained. Procurement, invoice and installation evidence must be confirmed separately before publication.</p><?php collectionTable($equipment)?></section>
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
<div class="metrics"><?php metric('Total verified',money($verified+$build['verified']),'Equipment + building');metric('Equipment verified',money($verified));metric('Building verified',money($build['verified']));metric('Verified receipts',(string)$receiptCount);?></div><section class="panel"><div class="panel-head"><h2>Fund-wise report</h2></div><?php collectionTable($summary)?></section><section class="panel"><div class="panel-head"><h2>Audit trail</h2><small>Latest 100 recorded actions</small></div><?php if(!$auditRows):?><div class="empty">No ledger actions recorded yet.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>Time (IST)</th><th>Reference</th><th>Action</th></tr></thead><tbody><?php foreach($auditRows as $r):?><tr><td><?=h(dt($r['at']))?></td><td><?=h($r['ref'])?></td><td><?=h($r['action'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php elseif($view==='impact'):?>
<section class="panel"><div class="panel-head"><h2>Verified community impact</h2><span class="status"><?=$impactRow&&$impactRow['published']?'Published':'Not published'?></span></div><p>Use actual service records for a consistent reporting period. Leave unknown figures blank; do not enter estimates or patient names. Saving without publication removes the report from the homepage.</p><form class="form-grid" method="post" action="?admin=1&amp;view=impact"><?=token()?><input type="hidden" name="action" value="save_impact"><label>Period start<input name="start_date" type="date" value="<?=h($impactRow['start_date']??'')?>" required></label><label>Period end<input name="end_date" type="date" value="<?=h($impactRow['end_date']??'')?>" required></label><?php foreach($impactLabels as $key=>$label):?><label><?=h($label)?><input name="<?=h($key)?>" type="number" min="0" max="100000000" step="1" value="<?=h($impactValues[$key]??'')?>"></label><?php endforeach;?><label class="full" style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="publish" value="1" style="width:auto" <?=$impactRow&&$impactRow['published']?'checked':''?>> I confirm these aggregate figures are verified and approved for public release.</label><div class="full"><button>Save impact report</button></div></form></section>
<?php elseif($view==='media'):?>
<section class="panel"><div class="panel-head"><h2>Publish original SHADE photographs</h2><span class="status"><?=count($mediaPresent)?> files available</span></div><p>Upload the prepared SHADE media ZIP, or unzip it and select all WebP files together. Only the fixed filenames listed below are accepted. Uploads become public immediately. Original brochure previews contain errors: upload only reviewed, corrected and approved PDFs using the required filenames. Reports must be approved and suitable for public disclosure.</p><form method="post" enctype="multipart/form-data" action="?admin=1&amp;view=media" class="form-grid"><?=token()?><input type="hidden" name="action" value="upload_media"><label class="full">Approved media files / ZIP<input type="file" name="media_files[]" accept=".zip,.webp,.pdf" multiple required></label><label class="full" style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="documents_approved" value="1" style="width:auto"> Any PDFs selected are corrected, reviewed and approved for publication.</label><div class="full"><button>Publish selected files</button></div></form></section><section class="panel"><h2>Homepage asset register</h2><div class="checklist"><?php foreach($mediaNames as $n):?><div><span><?=h($n)?></span><?php if(in_array($n,$mediaPresent,true)):?><a href="?media=<?=h($n)?>" target="_blank" rel="noopener noreferrer">Published · view</a><?php else:?><span class="status pending">Awaiting upload</span><?php endif;?></div><?php endforeach;?></div></section>
<?php elseif($view==='settings'):?>
<section class="panel"><div class="panel-head"><h2>Production configuration</h2></div><div class="checklist"><div><span class="setting-label">Central ledger</span><span class="status verified">Connected</span></div><div><span class="setting-label">Public reservations</span><span class="status <?=$public?'verified':'pending'?>"><?=$public?'Enabled':'Disabled'?></span></div><div><span class="setting-label">Online payment processing</span><span class="status pending">Disabled</span></div><div><span class="setting-label">Equipment reservation expiry</span><span>30 minutes</span></div><div><span class="setting-label">Bank reconciliation</span><span>Manual confirmation</span></div><div><span class="setting-label">Admin session duration</span><span>30 minutes</span></div><div><span class="setting-label">Building target</span><a href="?admin=1&amp;view=building">Manage approved target</a></div></div><p class="notice">Payment settings require approved private server configuration and separate testing. Passwords and bank credentials are not displayed. Backup scheduling and restore verification must be completed on the server.</p></section>
<?php endif;?>
</main></div>
<?php else:?>
<main class="public-wrap"><header class="top"><div class="brand"><img src="assets/shade-logo.webp" alt="SHADE"><div><h1>Collection progress</h1><p>Only bank-confirmed contributions count as received.</p></div></div><a href="./">Return to website</a></header><?php if($msg!==''):?><div class="message" role="status"><?=h($msg)?></div><?php endif;?><section class="panel"><?php collectionTable($summary)?></section>
<?php if($public):?><section class="panel"><h2>Submit contribution interest</h2><p>Equipment holds last 30 minutes. Building contributions have no reservation. No payment instructions are issued.</p><form class="form-grid" method="post"><?=token()?><input type="hidden" name="action" value="reserve"><label>Fund<select name="item"><?php fundoptions($names,is_string($_GET['item']??null)?$_GET['item']:'')?></select></label><label>Whole rupees<input name="amount" type="number" min="1" max="100000000" step="1" required></label><div class="full"><button>Submit</button></div></form></section><?php endif;?></main>
<?php endif;?></body></html>
