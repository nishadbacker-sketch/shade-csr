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
ini_set('session.use_strict_mode','1');
session_name('SHADE_LEDGER');
session_set_cookie_params(['lifetime'=>0,'path'=>'/donations.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
$targets=['US'=>2800000,'XR'=>2940000,'EC'=>134400,'TM'=>472500,'CH'=>472000,'HA'=>395300,'EL'=>84000,'HO'=>767000,'SE'=>129800,'NE'=>136500,'SU'=>157500];
$names=['US'=>'Colour Doppler ultrasound','XR'=>'Digital X-ray','EC'=>'12-channel ECG','TM'=>'Cardiac treadmill','CH'=>'Chemistry analyzer','HA'=>'Hematology analyzer','EL'=>'Electrolyte analyzer','HO'=>'Hormone analyzer','SE'=>'Semi-automatic chemistry','NE'=>'Nephelometry analyzer','SU'=>'Lab supplies & accessories','BUILD'=>'Permanent revenue building fund'];
$building=$c['building_target_rupees']??null;
if (!is_int($building)||$building<1) $building=null;
try {
 $db=new PDO('sqlite:'.$private.'/ledger.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $db->exec('PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
 $db->exec("CREATE TABLE IF NOT EXISTS donations(ref TEXT PRIMARY KEY, item TEXT NOT NULL, amount INTEGER NOT NULL CHECK(amount>0), status TEXT NOT NULL CHECK(status IN ('pending','verified','rejected','expired')), created INTEGER NOT NULL, expires INTEGER, bank_ref TEXT UNIQUE, verified_at INTEGER, owner TEXT NOT NULL);
 CREATE INDEX IF NOT EXISTS donation_item_status ON donations(item,status,expires);
 CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY, ref TEXT NOT NULL, action TEXT NOT NULL, at INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS login_limits(ip TEXT PRIMARY KEY, attempts INTEGER NOT NULL, until_at INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS fund_settings(name TEXT PRIMARY KEY, value INTEGER NOT NULL CHECK(value>0));");
} catch(Throwable $e){error_log('SHADE ledger initialization failed');fail(503,'Ledger unavailable.');}
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function query(PDO $d,string $s,array $p=[]):PDOStatement{$q=$d->prepare($s);$q->execute($p);return $q;}
function locked(PDO $d,callable $fn):mixed{$d->exec('BEGIN IMMEDIATE');try{$v=$fn();$d->exec('COMMIT');return $v;}catch(Throwable $e){$d->exec('ROLLBACK');throw $e;}}
function expire(PDO $d):void{query($d,"UPDATE donations SET status='expired' WHERE status='pending' AND expires IS NOT NULL AND expires<=?",[time()]);}
function amounts(PDO $d,string $item):array{$q=query($d,"SELECT status,COALESCE(SUM(amount),0) AS total FROM donations WHERE item=? AND (status='verified' OR (status='pending' AND (expires IS NULL OR expires>?))) GROUP BY status",[$item,time()]);$a=['verified'=>0,'pending'=>0];foreach($q as $x)$a[$x['status']]=(int)$x['total'];return $a;}
function money($n):string{return '₹'.number_format((int)$n);}
function token():string{return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function amount():int{$v=filter_input(INPUT_POST,'amount',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000000]]);if(!$v)throw new DomainException('Enter a valid whole-rupee amount.');return $v;}
function item(array $names):string{$i=$_POST['item']??'';if(!is_string($i)||!isset($names[$i]))throw new DomainException('Unknown fund.');return $i;}
function bankref():string{$r=strtoupper(trim((string)($_POST['bank_ref']??'')));if(!preg_match('/^[A-Z0-9][A-Z0-9\/_-]{5,63}$/D',$r))throw new DomainException('Enter the unique bank transaction reference.');return $r;}
function audit(PDO $d,string $r,string $a):void{query($d,'INSERT INTO audit(ref,action,at) VALUES(?,?,?)',[$r,$a,time()]);}
function admin():bool{return !empty($_SESSION['admin'])&&($_SESSION['admin_until']??0)>time();}
$public=($c['public_reservations_enabled']??false)===true;
$stored=query($db,"SELECT value FROM fund_settings WHERE name='building_target'")->fetchColumn();
if($stored!==false)$building=(int)$stored;
$isAdmin=admin();
$msg='';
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
   session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['admin_until']=time()+1800;$_SESSION['csrf']=bin2hex(random_bytes(32));
   header('Location: donations.php?admin=1',true,303);exit;
  }elseif($act==='logout'){$_SESSION=[];session_destroy();header('Location: donations.php',true,303);exit;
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
 }catch(DomainException $e){$msg=$e->getMessage();}catch(Throwable $e){error_log('SHADE ledger write failed');$msg='Unable to save. Check duplicate bank reference or contact administrator.';}
}
$summary=[];foreach($names as $id=>$name){$a=amounts($db,$id);$target=$id==='BUILD'?$building:$targets[$id];$summary[]=['id'=>$id,'name'=>$name,'proposed_target'=>$target,'verified'=>$a['verified'],'pending'=>$a['pending'],'available'=>$id==='BUILD'||$target===null?null:max(0,$target-$a['verified']-$a['pending'])];}
if(isset($_GET['summary'])){header('Content-Type: application/json; charset=UTF-8');echo json_encode(['mode'=>'central-ledger','reservations_enabled'=>$public,'payments_enabled'=>false,'equipment_prices'=>'historical estimates awaiting confirmation','funds'=>$summary],JSON_THROW_ON_ERROR);exit;}
header('Content-Type: text/html; charset=UTF-8');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SHADE central collection ledger</title><style>body{font:16px system-ui;max-width:1080px;margin:auto;padding:24px;color:#30332f;background:#f8faf5}h1,h2{color:#53643a}section{background:white;border:1px solid #dfe6d5;padding:20px;margin:16px 0;border-radius:16px}input,select,button{font:inherit;padding:10px;margin:5px 0;max-width:100%;box-sizing:border-box}button{background:#53643a;color:white;border:0;border-radius:8px}label{display:block}progress{width:100%;accent-color:#71834b}table{border-collapse:collapse;width:100%}td,th{text-align:left;padding:10px;border-bottom:1px solid #dfe6d5}small{display:block}a{color:#53643a}.scroll{overflow:auto}</style></head><body>
<img src="assets/shade-logo.webp" alt="SHADE" width="72" height="72"><h1>SHADE central collection ledger</h1><p><a href="./">Back to website</a> · <a href="?admin=1">Administrator</a></p><p>No online payment is collected through this ledger. Equipment prices are historical estimates pending supplier and SHADE approval. Only bank-confirmed contributions count as received.</p>
<?php if($msg!==''):?><section role="status"><?=h($msg)?></section><?php endif;?>
<section><h2>Collection progress</h2><p>Refresh this page to retrieve the current central totals. <a href="?summary=1">Summary JSON</a></p><div class="scroll"><table><thead><tr><th>Fund</th><th>Proposed target</th><th>Verified</th><th>Pending</th><th>Progress</th></tr></thead><tbody><?php foreach($summary as $s):?><tr><td><?=h($s['name'])?></td><td><?=$s['proposed_target']?h(money($s['proposed_target'])):'Awaiting approval'?></td><td><?=h(money($s['verified']))?></td><td><?=h(money($s['pending']))?></td><td><?php if($s['proposed_target']):?><progress aria-label="<?=h($s['name'])?> verified collection" max="<?=$s['proposed_target']?>" value="<?=min($s['verified'],$s['proposed_target'])?>"></progress><?php else:?>Target not set<?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php if($public):?><section><h2>Submit contribution interest</h2><p>Equipment: first-come reservations, 30 minutes. Building: no reservation. No payment instructions are issued.</p><form method="post"><?=token()?><input type="hidden" name="action" value="reserve"><label>Fund <select name="item"><?php foreach($names as $i=>$n):?><option value="<?=h($i)?>"><?=h($n)?></option><?php endforeach;?></select></label><label>Whole rupees <input name="amount" type="number" min="1" max="100000000" required></label><button>Submit</button></form></section><?php endif;?>
<?php if(isset($_GET['admin'])||$isAdmin):?><section><h2>Administrator</h2><?php if(!$isAdmin):?><form method="post" action="?admin=1"><?=token()?><input type="hidden" name="action" value="login"><label>Password <input type="password" name="password" autocomplete="current-password" required></label><button>Sign in</button></form><?php else:?><form method="post"><?=token()?><button name="action" value="logout">Sign out</button></form><h3>Building fund target</h3><p>Enter only the construction target formally approved by SHADE.</p><form method="post"><?=token()?><input type="hidden" name="action" value="set_building_target"><label>Approved target (₹) <input name="amount" type="number" min="1" max="100000000" value="<?=h($building??'')?>" required></label><button>Save approved target</button></form><h3>Manual verified entry</h3><p>Record only funds confirmed in SHADE's bank statement. Only enter actual receipts.</p><form method="post"><?=token()?><input type="hidden" name="action" value="record"><label>Fund <select name="item"><?php foreach($names as $i=>$n):?><option value="<?=h($i)?>"><?=h($n)?></option><?php endforeach;?></select></label><label>Amount confirmed (₹) <input name="amount" type="number" min="1" max="100000000" required></label><label>Unique bank reference <input name="bank_ref" required maxlength="64"></label><button>Record bank-confirmed contribution</button></form><h3>Pending submissions</h3><?php foreach(query($db,"SELECT * FROM donations WHERE status='pending' AND (expires IS NULL OR expires>?) ORDER BY created,ref",[time()]) as $row):?><p><?=h($row['ref'].' · '.$names[$row['item']].' · '.money($row['amount']))?></p><form method="post"><?=token()?><input type="hidden" name="ref" value="<?=h($row['ref'])?>"><label>Bank reference for exact amount <input name="bank_ref" maxlength="64"></label><button name="action" value="verify">Verify after bank confirmation</button> <button name="action" value="reject">Reject / release</button></form><?php endforeach;?><?php endif;?></section><?php endif;?></body></html>
