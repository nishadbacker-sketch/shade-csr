<?php
declare(strict_types=1);
// Included only by the existing authenticated donations.php administration route.
if(!defined('SHADE_CSR_ADMIN')||SHADE_CSR_ADMIN!==true){http_response_code(404);exit;}
function csrOpen(string $private):PDO{
 $path=$private.'/csr.sqlite';if(is_link($path))throw new RuntimeException('Invalid CSR storage');
 $mask=umask(0077);
 try{$s=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);if(!chmod($path,0600))throw new RuntimeException('Private storage permissions unavailable');
 $s->exec("PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;");
 $s->exec("CREATE TABLE IF NOT EXISTS companies(id INTEGER PRIMARY KEY,name TEXT NOT NULL COLLATE NOCASE UNIQUE,industry TEXT NOT NULL,contact TEXT NOT NULL,designation TEXT NOT NULL,email TEXT NOT NULL,phone TEXT NOT NULL,website TEXT NOT NULL,notes TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS enquiries(id INTEGER PRIMARY KEY,company_id INTEGER NOT NULL REFERENCES companies(id),scope TEXT NOT NULL,budget INTEGER CHECK(budget IS NULL OR budget>0),source TEXT NOT NULL,stage TEXT NOT NULL CHECK(stage IN ('new','discussion','proposal','due_diligence','approved','closed')),notes TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS proposals(id INTEGER PRIMARY KEY,enquiry_id INTEGER NOT NULL REFERENCES enquiries(id),reference TEXT NOT NULL COLLATE NOCASE UNIQUE,scope TEXT NOT NULL,amount INTEGER NOT NULL CHECK(amount>0),status TEXT NOT NULL CHECK(status IN ('draft','submitted','due_diligence','approved','declined')),submitted TEXT NOT NULL,notes TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS followups(id INTEGER PRIMARY KEY,enquiry_id INTEGER NOT NULL REFERENCES enquiries(id),due TEXT NOT NULL,method TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('open','done','cancelled')),notes TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS commitments(id INTEGER PRIMARY KEY,proposal_id INTEGER NOT NULL REFERENCES proposals(id),fund TEXT NOT NULL,amount INTEGER NOT NULL CHECK(amount>0),agreement TEXT NOT NULL,impact TEXT NOT NULL CHECK(impact IN ('not_started','procurement','delivered','installed','reported')),evidence TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS receipt_links(ref TEXT PRIMARY KEY,commitment_id INTEGER NOT NULL REFERENCES commitments(id),linked INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS activity(id INTEGER PRIMARY KEY,entity TEXT NOT NULL,record_id INTEGER NOT NULL,action TEXT NOT NULL,at INTEGER NOT NULL);
 CREATE INDEX IF NOT EXISTS csr_followup_due ON followups(status,due);
 CREATE INDEX IF NOT EXISTS csr_enquiry_company ON enquiries(company_id);
 CREATE INDEX IF NOT EXISTS csr_proposal_enquiry ON proposals(enquiry_id);
 CREATE INDEX IF NOT EXISTS csr_commitment_proposal ON commitments(proposal_id);
 CREATE INDEX IF NOT EXISTS csr_link_commitment ON receipt_links(commitment_id);");
 return $s;}finally{umask($mask);}
}
function csrTabs():array{return ['overview'=>'Overview','companies'=>'Companies','enquiries'=>'Enquiries','proposals'=>'Proposals','followups'=>'Follow-ups','commitments'=>'Commitments & receipts','reports'=>'Reports & activity'];}
function csrTab($v):string{return is_string($v)&&isset(csrTabs()[$v])?$v:'overview';}
function csrScopes(array $names):array{return ['ALL'=>'Complete diagnostic wing','IMAGING'=>'Imaging equipment','CARDIAC'=>'Cardiac diagnostics','LAB'=>'Laboratory equipment & supplies']+$names+['OTHER'=>'Other / discussion'];}
function csrMatches(string $scope,string $fund):bool{return $scope===$fund||($scope==='ALL'&&$fund!=='BUILD')||($scope==='IMAGING'&&in_array($fund,['US','XR'],true))||($scope==='CARDIAC'&&in_array($fund,['EC','TM'],true))||($scope==='LAB'&&in_array($fund,['CH','HA','EL','HO','SE','NE','SU'],true));}
function csrGet(string $key,int $max,bool $required=false):string{$v=$_POST[$key]??'';if(!is_string($v)||strlen($v)>$max||preg_match('//u',$v)!==1)throw new DomainException('Invalid '.$key.'.');$v=trim($v);if($required&&$v==='')throw new DomainException('Required field: '.$key.'.');return $v;}
function csrNumber(string $key,bool $optional=false):?int{$v=csrGet($key,12,!$optional);if($v===''&&$optional)return null;$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000000]]);if($n===false)throw new DomainException('Enter a positive whole-rupee amount.');return $n;}
function csrId(string $key,bool $optional=false):int{$v=csrGet($key,12,!$optional);if($optional&&$v==='')return 0;$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);if($n===false)throw new DomainException('Invalid record reference.');return $n;}
function csrChoice(string $key,array $choices):string{$v=csrGet($key,40,true);if(!array_key_exists($v,$choices))throw new DomainException('Invalid '.$key.'.');return $v;}
function csrDate(string $key,bool $optional=false):string{$v=csrGet($key,10,!$optional);if($v===''&&$optional)return '';if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))throw new DomainException('Enter a valid date.');return $v;}
function csrStages():array{return ['new'=>'New enquiry','discussion'=>'Initial discussion','proposal'=>'Proposal submitted','due_diligence'=>'Due diligence','approved'=>'Funding approved','closed'=>'Closed'];}
function csrProposalStates():array{return ['draft'=>'Draft','submitted'=>'Submitted','due_diligence'=>'Due diligence','approved'=>'Approved','declined'=>'Declined'];}
function csrFollowStates():array{return ['open'=>'Open','done'=>'Completed','cancelled'=>'Cancelled'];}
function csrMethods():array{return ['phone'=>'Phone','email'=>'Email','whatsapp'=>'WhatsApp','meeting'=>'Meeting','other'=>'Other'];}
function csrImpactStates():array{return ['not_started'=>'Not started','procurement'=>'Procurement','delivered'=>'Delivered','installed'=>'Installed','reported'=>'Impact reported'];}
function csrSources():array{return ['whatsapp'=>'WhatsApp','email'=>'Email','phone'=>'Phone','meeting'=>'Meeting','outreach'=>'Corporate outreach','other'=>'Other'];}
function csrRequire(PDO $s,string $table,int $id):array{
 if(!in_array($table,['companies','enquiries','proposals','followups','commitments'],true))throw new LogicException('Invalid record type');
 $r=query($s,'SELECT * FROM '.$table.' WHERE id=?',[$id])->fetch();if(!$r)throw new DomainException('Record not found.');return $r;
}
function csrSave(PDO $s,string $table,int $id,array $data):int{
 $data['updated']=time();$keys=array_keys($data);
 if($id){csrRequire($s,$table,$id);query($s,'UPDATE '.$table.' SET '.implode(',',array_map(fn($k)=>$k.'=?',$keys)).' WHERE id=?',[...array_values($data),$id]);return $id;}
 query($s,'INSERT INTO '.$table.'('.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys),'?')).')',array_values($data));return (int)$s->lastInsertId();
}
function csrLog(PDO $s,string $entity,int $id,string $action):void{query($s,'INSERT INTO activity(entity,record_id,action,at) VALUES(?,?,?,?)',[$entity,$id,$action,time()]);}
function csrReceipt(PDO $ledger,string $ref):array|false{return query($ledger,"SELECT ref,item,amount FROM donations WHERE ref=? AND status='verified'",[$ref])->fetch();}
function csrLinked(PDO $s,PDO $ledger,int $id):array{
 $out=[];foreach(query($s,'SELECT ref,linked FROM receipt_links WHERE commitment_id=? ORDER BY linked,ref',[$id]) as $link){$r=csrReceipt($ledger,$link['ref']);$out[]=$link+['amount'=>$r?(int)$r['amount']:0,'item'=>$r?$r['item']:'','valid'=>(bool)$r];}return $out;
}
function csrReceived(PDO $s,PDO $ledger,int $id):int{return array_sum(array_column(csrLinked($s,$ledger,$id),'amount'));}
function csrWrite(PDO $s,PDO $ledger,array $names):string{
 $action=csrGet('action',40,true);
 return locked($s,function()use($s,$ledger,$names,$action){
  $scopes=csrScopes($names);
  if($action==='csr_link'||$action==='csr_unlink'){
   $id=csrId('commitment_id');$c=csrRequire($s,'commitments',$id);$ref=csrGet('receipt_ref',80,true);
   if($action==='csr_link'){
    $receipt=csrReceipt($ledger,$ref);if(!$receipt)throw new DomainException('Select an existing bank-verified ledger receipt.');
    if($receipt['item']!==$c['fund'])throw new DomainException('Receipt fund must match the commitment fund.');
    if(query($s,'SELECT 1 FROM receipt_links WHERE ref=?',[$ref])->fetchColumn())throw new DomainException('Receipt is already linked.');
    if(csrReceived($s,$ledger,$id)+(int)$receipt['amount']>(int)$c['amount'])throw new DomainException('Receipt would exceed the commitment amount. Reconcile the commitment first.');
    query($s,'INSERT INTO receipt_links(ref,commitment_id,linked) VALUES(?,?,?)',[$ref,$id,time()]);
   }else{if(query($s,'DELETE FROM receipt_links WHERE ref=? AND commitment_id=?',[$ref,$id])->rowCount()!==1)throw new DomainException('Link not found.');}
   csrLog($s,'commitments',$id,($action==='csr_link'?'Linked verified receipt ':'Unlinked receipt ').$ref);return 'Receipt link updated. Financial ledger unchanged.';
  }
  $table=match($action){'csr_company'=>'companies','csr_enquiry'=>'enquiries','csr_proposal'=>'proposals','csr_followup'=>'followups','csr_commitment'=>'commitments',default=>throw new DomainException('Unknown CSR action.')};
  $id=csrId('id',true);$old=$id?csrRequire($s,$table,$id):null;
  if($table==='companies'){
   $name=csrGet('name',180,true);$email=csrGet('email',254);if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Invalid email address.');
   $phone=csrGet('phone',40);if($phone!==''&&!preg_match('/^[0-9+() .-]{5,40}$/D',$phone))throw new DomainException('Invalid phone number.');
   $website=csrGet('website',500);if($website!==''&&(!filter_var($website,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($website,PHP_URL_SCHEME)),['http','https'],true)))throw new DomainException('Enter a valid HTTP or HTTPS website.');
   $data=['name'=>$name,'industry'=>csrGet('industry',120),'contact'=>csrGet('contact',150),'designation'=>csrGet('designation',120),'email'=>$email,'phone'=>$phone,'website'=>$website,'notes'=>csrGet('notes',2500)];
  }elseif($table==='enquiries'){
   $company=csrId('company_id');csrRequire($s,'companies',$company);
   if($old&&(int)$old['company_id']!==$company&&query($s,'SELECT 1 FROM proposals WHERE enquiry_id=?',[$id])->fetchColumn())throw new DomainException('Company cannot change after a proposal exists.');
   $data=['company_id'=>$company,'scope'=>csrChoice('scope',$scopes),'budget'=>csrNumber('budget',true),'source'=>csrChoice('source',csrSources()),'stage'=>csrChoice('stage',csrStages()),'notes'=>csrGet('notes',2500)];
  }elseif($table==='proposals'){
   $enquiry=csrId('enquiry_id');csrRequire($s,'enquiries',$enquiry);$scope=csrChoice('scope',$scopes);$amount=csrNumber('amount');$state=csrChoice('status',csrProposalStates());$date=csrDate('submitted',true);
   if($state!=='draft'&&$date==='')throw new DomainException('Enter the submission date.');
   if($old){$commitments=query($s,'SELECT fund,amount FROM commitments WHERE proposal_id=?',[$id])->fetchAll();if($commitments&&((int)$old['enquiry_id']!==$enquiry||$state!=='approved'||array_sum(array_column($commitments,'amount'))>$amount))throw new DomainException('Existing commitments require this approved proposal and sufficient amount.');foreach($commitments as $c)if(!csrMatches($scope,$c['fund']))throw new DomainException('Existing commitment fund is outside this scope.');}
   $data=['enquiry_id'=>$enquiry,'reference'=>csrGet('reference',100,true),'scope'=>$scope,'amount'=>$amount,'status'=>$state,'submitted'=>$date,'notes'=>csrGet('notes',2500)];
  }elseif($table==='followups'){
   $enquiry=csrId('enquiry_id');csrRequire($s,'enquiries',$enquiry);
   $data=['enquiry_id'=>$enquiry,'due'=>csrDate('due'),'method'=>csrChoice('method',csrMethods()),'status'=>csrChoice('status',csrFollowStates()),'notes'=>csrGet('notes',2500)];
  }else{
   $proposal=csrId('proposal_id');$pr=csrRequire($s,'proposals',$proposal);$fund=csrChoice('fund',$names);$amount=csrNumber('amount');$impact=csrChoice('impact',csrImpactStates());$evidence=csrGet('evidence',2500);
   if($pr['status']!=='approved'||!csrMatches($pr['scope'],$fund))throw new DomainException('Choose an approved proposal with matching fund scope.');
   $other=(int)query($s,'SELECT COALESCE(SUM(amount),0) FROM commitments WHERE proposal_id=? AND id<>?',[$proposal,$id])->fetchColumn();if($other+$amount>(int)$pr['amount'])throw new DomainException('Commitments exceed approved proposal amount.');
   if($old){$links=csrLinked($s,$ledger,$id);if($links&&((int)$old['proposal_id']!==$proposal||$old['fund']!==$fund))throw new DomainException('Unlink receipts before changing proposal or fund.');if(csrReceived($s,$ledger,$id)>$amount)throw new DomainException('Amount cannot be below linked verified receipts.');}
   if($impact!=='not_started'&&$evidence==='')throw new DomainException('Enter the supporting procurement or impact evidence reference.');
   $data=['proposal_id'=>$proposal,'fund'=>$fund,'amount'=>$amount,'agreement'=>csrGet('agreement',250,true),'impact'=>$impact,'evidence'=>$evidence];
  }
  $record=csrSave($s,$table,$id,$data);csrLog($s,$table,$record,$id?'Updated':'Created');return 'CSR record saved. Donation totals and payment settings unchanged.';
 });
}
function csrUrl(string $tab='overview',array $extra=[]):string{return '?'.http_build_query(['admin'=>1,'view'=>'csr','tab'=>$tab]+$extra);}
function csrInput(string $key,string $label,$value='',string $type='text',bool $required=false,int $max=250):void{
 ?><label><?=h($label)?><input name="<?=h($key)?>" type="<?=h($type)?>" value="<?=h($value??'')?>" <?=$required?'required':''?> <?=$type==='number'?'min="1" max="100000000" step="1"':'maxlength="'.h($max).'"'?>></label><?php
}
function csrSelect(string $key,string $label,array $options,$value=''):void{
 ?><label><?=h($label)?><select name="<?=h($key)?>" required><option value="">Select…</option><?php foreach($options as $k=>$v):?><option value="<?=h($k)?>" <?=(string)$k===(string)$value?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><?php
}
function csrNotes(string $key,string $label,$value=''):void{?><label class="full"><?=h($label)?><textarea name="<?=h($key)?>" rows="3" maxlength="2500"><?=h($value??'')?></textarea></label><?php }
function csrOptions(PDO $s,string $sql):array{$a=[];foreach(query($s,$sql) as $r)$a[$r['id']]=$r['label'];return $a;}
function csrForm(string $tab,string $action,array $r):void{?><form method="post" action="<?=h(csrUrl($tab))?>" class="form-grid"><?=token()?><input type="hidden" name="action" value="<?=h($action)?>"><input type="hidden" name="id" value="<?=h($r['id']??'')?>"><?php }
function csrEndForm(string $tab):void{?><div class="full"><button type="submit">Save record</button> <a class="button secondary" href="<?=h(csrUrl($tab))?>">Clear</a></div></form><?php }
function csrTable(array $heads,array $rows):void{if(!$rows){?><div class="empty">No records yet.</div><?php return;}?><div class="table-wrap"><table><thead><tr><?php foreach($heads as $head):?><th><?=h($head)?></th><?php endforeach;?></tr></thead><tbody><?php foreach($rows as $row):?><tr><?php foreach($row as $cell):?><td><?php if(is_array($cell)&&isset($cell['url'],$cell['label'])):?><a href="<?=h($cell['url'])?>"><?=h($cell['label'])?></a><?php else:?><?=h($cell)?><?php endif;?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php }
function csrEditLink(string $tab,int $id):array{return ['url'=>csrUrl($tab,['edit'=>$id]),'label'=>'Edit #'.$id];}
function csrCommitRows(PDO $s):array{return query($s,'SELECT c.*,p.reference,e.id AS enquiry_id,co.name AS company FROM commitments c JOIN proposals p ON p.id=c.proposal_id JOIN enquiries e ON e.id=p.enquiry_id JOIN companies co ON co.id=e.company_id ORDER BY c.id DESC')->fetchAll();}
function csrCsvCell($v):string{$v=(string)$v;return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u',$v)?"'".$v:$v;}
function csrExport(PDO $s,PDO $ledger,array $names):never{
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="SHADE_CSR_commitments.csv"');$out=fopen('php://output','w');fputcsv($out,['Company','Proposal','Fund','Commitment INR','Linked verified INR','Outstanding INR','Implementation status','Evidence reference'],',','"','');
 foreach(csrCommitRows($s) as $r){$received=csrReceived($s,$ledger,(int)$r['id']);$cells=[$r['company'],$r['reference'],$names[$r['fund']]??$r['fund'],$r['amount'],$received,max(0,(int)$r['amount']-$received),csrImpactStates()[$r['impact']],$r['evidence']];fputcsv($out,array_map('csrCsvCell',$cells),',','"','');}fclose($out);exit;
}
function csrDashboardStats(PDO $s,PDO $ledger):array{
 $commits=csrCommitRows($s);$received=0;foreach($commits as $c)$received+=csrReceived($s,$ledger,(int)$c['id']);
 return ['companies'=>(int)query($s,'SELECT COUNT(*) FROM companies')->fetchColumn(),'active'=>(int)query($s,"SELECT COUNT(*) FROM enquiries WHERE stage<>'closed'")->fetchColumn(),'committed'=>array_sum(array_column($commits,'amount')),'received'=>$received,'due'=>(int)query($s,"SELECT COUNT(*) FROM followups WHERE status='open' AND due<=?",[date('Y-m-d')])->fetchColumn(),'approved'=>(int)query($s,"SELECT COUNT(*) FROM proposals WHERE status='approved'")->fetchColumn(),'submitted'=>(int)query($s,"SELECT COUNT(*) FROM proposals WHERE status IN ('submitted','due_diligence','approved')")->fetchColumn()];
}
function csrAgenda(PDO $s,array $rfqItems,array $vendors,array $rfqStates,array $rfqRows,string $source='all'):array{
 $today=date('Y-m-d');$out=[];
 if($source!=='supplier')foreach(query($s,"SELECT f.*,c.name FROM followups f JOIN enquiries e ON e.id=f.enquiry_id JOIN companies c ON c.id=e.company_id") as $r)$out[]=['due'=>$r['due'],'open'=>$r['status']==='open','type'=>'Corporate','name'=>$r['name'],'method'=>csrMethods()[$r['method']],'status'=>$r['status']==='open'&&$r['due']<=$today?'Due / overdue':csrFollowStates()[$r['status']],'notes'=>$r['notes'],'link'=>csrEditLink('followups',(int)$r['id'])];
 if($source!=='corporate')foreach($rfqRows as $id=>$r){if($r['follow_up']===''||!isset($rfqItems[$id]))continue;$offer=$rfqItems[$id];$open=!in_array($r['state'],['received','reviewed'],true);$out[]=['due'=>$r['follow_up'],'open'=>$open,'type'=>'Supplier','name'=>$vendors[$offer[0]]['name'],'method'=>'Quotation','status'=>$open&&$r['follow_up']<=$today?'Due / overdue':$rfqStates[$r['state']],'notes'=>$offer[1].($r['notes']!==''?' · '.$r['notes']:''),'link'=>['url'=>'?admin=1&view=quotations#rfq-'.rawurlencode($id),'label'=>'Open quotation']];}
 usort($out,fn($a,$b)=>($b['open']<=>$a['open'])?:strcmp($a['due'],$b['due'])?:strcmp($a['type'],$b['type']));return $out;
}
function csrAgendaTable(array $rows):void{csrTable(['Date (IST)','Type','Company / supplier','Method','Status','Notes','Action'],array_map(fn($r)=>[$r['due'],$r['type'],$r['name'],$r['method'],$r['status'],$r['notes'],$r['link']],$rows));}
function csrActivity(PDO $s):void{?><section class="panel"><h2>CSR activity log</h2><p>Latest 200 administrative actions. Existing shared administrator login; individual operator identity is not captured.</p><?php $rows=query($s,'SELECT * FROM activity ORDER BY id DESC LIMIT 200')->fetchAll();csrTable(['Date (IST)','Register','Record','Action'],array_map(fn($r)=>[dt($r['at']),$r['entity'],$r['record_id'],$r['action']],$rows));?></section><?php }
function csrEffectiveStages(PDO $s):array{
 $stages=[];foreach(query($s,'SELECT id,stage FROM enquiries') as $e)$stages[(int)$e['id']]=$e['stage'];
 $rank=['draft'=>0,'declined'=>0,'submitted'=>1,'due_diligence'=>2,'approved'=>3];$best=[];foreach(query($s,'SELECT enquiry_id,status FROM proposals') as $p){$id=(int)$p['enquiry_id'];$best[$id]=max($best[$id]??0,$rank[$p['status']]);}
 foreach($best as $id=>$n){if($stages[$id]==='closed')continue;if($n>0)$stages[$id]=[1=>'proposal',2=>'due_diligence',3=>'approved'][$n];elseif(in_array($stages[$id],['proposal','due_diligence','approved'],true))$stages[$id]='discussion';}return $stages;
}
function csrRender(PDO $s,PDO $ledger,array $names,array $summary,string $tab,array $rfqItems=[],array $vendors=[],array $rfqStates=[],array $rfqRows=[]):void{
 $scopes=csrScopes($names);$tabs=csrTabs();$today=date('Y-m-d');$commits=csrCommitRows($s);$committed=array_sum(array_column($commits,'amount'));$received=0;$receivedByFund=[];$commitByFund=[];foreach($commits as $c){$n=csrReceived($s,$ledger,(int)$c['id']);$received+=$n;$receivedByFund[$c['fund']]=($receivedByFund[$c['fund']]??0)+$n;$commitByFund[$c['fund']]=($commitByFund[$c['fund']]??0)+(int)$c['amount'];}
 $companies=csrOptions($s,'SELECT id,name AS label FROM companies ORDER BY name');
 $enquiries=csrOptions($s,"SELECT e.id,c.name||' · enquiry #'||e.id AS label FROM enquiries e JOIN companies c ON c.id=e.company_id ORDER BY e.id DESC");
 $proposals=csrOptions($s,"SELECT p.id,c.name||' · '||p.reference AS label FROM proposals p JOIN enquiries e ON e.id=p.enquiry_id JOIN companies c ON c.id=e.company_id WHERE p.status='approved' ORDER BY p.id DESC");
 $edit=filter_var($_GET['edit']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]])?:0;$record=[];if($edit&&in_array($tab,['companies','enquiries','proposals','followups','commitments'],true)){try{$record=csrRequire($s,$tab,$edit);}catch(DomainException $e){echo '<p class="notice">Record not found.</p>';}}
 ?>
 <style>.csr-tabs{display:flex;flex-wrap:wrap;gap:7px;margin:12px 0}.csr-tabs a{padding:8px 12px;border:1px solid var(--line);border-radius:8px;text-decoration:none;background:#fff;min-height:40px}.csr-tabs a[aria-current=page]{background:var(--olive);color:white}.csr-admin textarea{font:inherit;border:1px solid #cbd5c2;border-radius:9px;padding:10px;width:100%;resize:vertical}.csr-admin textarea:focus-visible{outline:3px solid #8fa64e;outline-offset:2px}.csr-admin td{overflow-wrap:anywhere}.csr-admin .table-wrap{max-width:100%}.csr-admin .panel-head p{font-size:12px}.csr-receipt{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid var(--line)}.csr-receipt form{margin-left:auto}.csr-admin .metrics{margin:10px 0}.csr-admin .panel{min-width:0}.csr-admin .notice{margin:12px 0}</style>
 <div class="csr-admin"><?php if($tab!=='overview'):?>
 <p class="notice">Private CSR register. Commitments are not donations. Only existing bank-verified receipts can be linked; public progress and payment rules are unchanged. Enquiries are entered manually. No messages are sent.</p><?php endif;?>
 <?php if($tab==='overview'):$stats=csrDashboardStats($s,$ledger);$stages=csrEffectiveStages($s);?>
 <div class="compact-overview"><span>Registered companies <b><?=h((string)$stats['companies'])?></b></span><span>Proposals submitted or later <b><?=h((string)$stats['submitted'])?></b></span><span>CSR-linked verified <b><?=h(money($stats['received']))?></b></span><span>Outstanding CSR commitments <b><?=h(money(max(0,$stats['committed']-$stats['received'])))?></b></span></div>
 <div class="two"><section class="panel"><div class="panel-head"><h2>CSR funding pipeline</h2><a href="<?=h(csrUrl('enquiries'))?>">Corporate management</a></div><p>Proposal stages are reflected in the pipeline; explicitly closed enquiries remain closed.</p><?php $counts=array_count_values($stages);csrTable(['Stage','Enquiries'],array_map(fn($k,$v)=>[$v,(string)($counts[$k]??0)],array_keys(csrStages()),array_values(csrStages())));?></section><section class="panel"><div class="panel-head"><h2>Upcoming & overdue follow-ups</h2><a href="<?=h(csrUrl('followups'))?>">Follow-up centre</a></div><?php $agenda=array_values(array_filter(csrAgenda($s,$rfqItems,$vendors,$rfqStates,$rfqRows),fn($r)=>$r['open']));csrTable(['Date','Type','Company / supplier','Action'],array_map(fn($r)=>[$r['due'],$r['type'],$r['name'],$r['link']],array_slice($agenda,0,5)));?></section></div>
 <?php elseif($tab==='companies'):?>
 <section class="panel"><h2><?= $record?'Edit company':'Register company'?></h2><?php csrForm($tab,'csr_company',$record);csrInput('name','Company / organisation name',$record['name']??'','text',true,180);csrInput('industry','Industry',$record['industry']??'');csrInput('contact','CSR contact person',$record['contact']??'');csrInput('designation','Designation',$record['designation']??'');csrInput('email','Email',$record['email']??'','email',false,254);csrInput('phone','Phone',$record['phone']??'','tel');csrInput('website','Website',$record['website']??'','url',false,500);csrNotes('notes','Notes',$record['notes']??'');csrEndForm($tab);?></section>
 <section class="panel"><h2>Corporate database</h2><?php $rows=query($s,'SELECT * FROM companies ORDER BY name')->fetchAll();csrTable(['Company','Industry','Contact','Email','Phone','Action'],array_map(fn($r)=>[$r['name'],$r['industry'],$r['contact'],$r['email'],$r['phone'],csrEditLink($tab,(int)$r['id'])],$rows));?></section>
 <?php elseif($tab==='enquiries'):?>
 <section class="panel"><h2><?=$record?'Edit enquiry':'Register enquiry'?></h2><?php if(!$companies):?><p>Add a company first.</p><?php else:csrForm($tab,'csr_enquiry',$record);csrSelect('company_id','Company',$companies,$record['company_id']??'');csrSelect('scope','Preferred project',$scopes,$record['scope']??'');csrInput('budget','Indicative budget (₹)',$record['budget']??'','number');csrSelect('source','Enquiry source',csrSources(),$record['source']??'whatsapp');csrSelect('stage','Current stage',csrStages(),$record['stage']??'new');csrNotes('notes','Discussion / next action',$record['notes']??'');csrEndForm($tab);endif;?></section>
 <section class="panel"><h2>Enquiry register</h2><p>Displayed stage follows related proposal progress where available; original enquiry records are preserved.</p><?php $stages=csrEffectiveStages($s);$rows=query($s,'SELECT e.*,c.name FROM enquiries e JOIN companies c ON c.id=e.company_id ORDER BY e.id DESC')->fetchAll();csrTable(['Company','Project','Indicative budget','Effective stage','Source','Action'],array_map(fn($r)=>[$r['name'],$scopes[$r['scope']]??$r['scope'],$r['budget']?money($r['budget']):'—',csrStages()[$stages[(int)$r['id']]],csrSources()[$r['source']],csrEditLink($tab,(int)$r['id'])],$rows));?></section>
 <?php elseif($tab==='proposals'):?>
 <section class="panel"><div class="panel-head"><h2><?=$record?'Edit proposal':'Register proposal'?></h2><a href="assets/SHADE_Corporate_CSR_Presentation.pdf" download>Download existing review-draft PDF</a></div><p>Record the reference, proposed scope and approval status. This does not send a proposal or imply statutory eligibility.</p><?php if(!$enquiries):?><p>Add an enquiry first.</p><?php else:csrForm($tab,'csr_proposal',$record);csrSelect('enquiry_id','Enquiry',$enquiries,$record['enquiry_id']??'');csrInput('reference','Proposal reference',$record['reference']??'','text',true,100);csrSelect('scope','Project scope',$scopes,$record['scope']??'');csrInput('amount','Proposed / approved amount (₹)',$record['amount']??'','number',true);csrSelect('status','Status',csrProposalStates(),$record['status']??'draft');csrInput('submitted','Submission date',$record['submitted']??'','date');csrNotes('notes','Proposal details / approval evidence',$record['notes']??'');csrEndForm($tab);endif;?></section>
 <section class="panel"><h2>Proposal register</h2><?php $rows=query($s,'SELECT p.*,c.name FROM proposals p JOIN enquiries e ON e.id=p.enquiry_id JOIN companies c ON c.id=e.company_id ORDER BY p.id DESC')->fetchAll();csrTable(['Reference','Company','Scope','Amount','Status','Submitted','Action'],array_map(fn($r)=>[$r['reference'],$r['name'],$scopes[$r['scope']]??$r['scope'],money($r['amount']),csrProposalStates()[$r['status']],$r['submitted']?:'—',csrEditLink($tab,(int)$r['id'])],$rows));?></section>
 <?php elseif($tab==='followups'):$source=is_string($_GET['source']??null)&&in_array($_GET['source'],['all','corporate','supplier'],true)?$_GET['source']:'all';?>
 <nav class="admin-subnav" aria-label="Follow-up type"><?php foreach(['all'=>'All follow-ups','corporate'=>'Corporate','supplier'=>'Supplier'] as $key=>$label):?><a href="<?=h(csrUrl('followups',['source'=>$key]))?>" <?=$key===$source?'aria-current="page"':''?>><?=h($label)?></a><?php endforeach;?></nav>
 <?php if($source!=='supplier'):?>
 <section class="panel"><h2><?=$record?'Edit follow-up':'Schedule follow-up'?></h2><?php if(!$enquiries):?><p>Add an enquiry first.</p><?php else:csrForm($tab,'csr_followup',$record);csrSelect('enquiry_id','Enquiry',$enquiries,$record['enquiry_id']??'');csrInput('due','Follow-up date (IST)',$record['due']??$today,'date',true);csrSelect('method','Contact method',csrMethods(),$record['method']??'phone');csrSelect('status','Status',csrFollowStates(),$record['status']??'open');csrNotes('notes','Communication history / next action',$record['notes']??'');csrEndForm($tab);endif;?></section>
 <?php endif;?><section class="panel"><h2>Follow-up calendar · date-ordered agenda</h2><p>Corporate and supplier dates are combined from their original registers. Open follow-ups appear first. Supplier edits remain in the original quotation record; no automatic reminders or messages are sent.</p><?php csrAgendaTable(csrAgenda($s,$rfqItems,$vendors,$rfqStates,$rfqRows,$source));?></section>
 <?php elseif($tab==='commitments'):?>
 <section class="panel"><h2><?=$record?'Edit commitment':'Record approved funding commitment'?></h2><p>Each commitment is linked to one existing fund and an approved proposal. Split category or complete-project commitments into individual fund allocations. Building stays separate.</p><?php if(!$proposals):?><p>Approve a proposal first.</p><?php else:csrForm($tab,'csr_commitment',$record);csrSelect('proposal_id','Approved proposal',$proposals,$record['proposal_id']??'');csrSelect('fund','Fund / equipment',$names,$record['fund']??'');csrInput('amount','Committed amount (₹)',$record['amount']??'','number',true);csrInput('agreement','Approval / agreement reference',$record['agreement']??'','text',true,250);csrSelect('impact','Implementation status',csrImpactStates(),$record['impact']??'not_started');csrNotes('evidence','Evidence reference / impact notes (required for progress)',$record['evidence']??'');csrEndForm($tab);endif;?></section>
 <section class="panel"><h2>Commitments and verified receipt reconciliation</h2><p>Record real receipts in <a href="?admin=1&amp;view=verification">Bank verification</a> first. A ledger reference can only be linked once, in full, to its matching fund.</p><?php foreach($commits as $c):$id=(int)$c['id'];$got=csrReceived($s,$ledger,$id);?><article class="entry"><div class="panel-head"><div><h3><?=h($c['company'])?> · <?=h($names[$c['fund']]??$c['fund'])?></h3><small><?=h($c['reference'])?> · <?=h($c['agreement'])?></small></div><a href="<?=h(csrUrl($tab,['edit'=>$id]))?>">Edit #<?=h($id)?></a></div><p>Committed <?=h(money($c['amount']))?> · Linked verified <?=h(money($got))?> · Outstanding <?=h(money(max(0,(int)$c['amount']-$got)))?></p><small>Implementation: <?=h(csrImpactStates()[$c['impact']])?> · <?=h($c['evidence'])?></small>
 <?php foreach(csrLinked($s,$ledger,$id) as $link):?><div class="csr-receipt"><span><?=h($link['ref'])?> · <?=$link['valid']?h(money($link['amount'])):'No longer verified — investigate'?></span><form method="post" action="<?=h(csrUrl($tab))?>"><?=token()?><input type="hidden" name="action" value="csr_unlink"><input type="hidden" name="commitment_id" value="<?=h($id)?>"><input type="hidden" name="receipt_ref" value="<?=h($link['ref'])?>"><button class="secondary">Unlink</button></form></div><?php endforeach;?>
 <form method="post" action="<?=h(csrUrl($tab))?>"><?=token()?><input type="hidden" name="action" value="csr_link"><input type="hidden" name="commitment_id" value="<?=h($id)?>"><label>Existing verified ledger reference<input name="receipt_ref" required maxlength="80" placeholder="SHADE-…"></label><button>Link verified receipt</button></form></article><?php endforeach;if(!$commits):?><div class="empty">No commitments recorded.</div><?php endif;?></section>
 <?php else:if(($_GET['report']??null)==='impact'):?>
 <section class="panel"><div class="panel-head"><h2>Implementation & impact evidence register</h2><a href="<?=h(csrUrl('commitments'))?>">Update implementation records</a></div><p>Administrator-entered evidence references; not independently validated or published.</p><?php csrTable(['Company','Fund','Status','Evidence reference'],array_map(fn($r)=>[$r['company'],$names[$r['fund']]??$r['fund'],csrImpactStates()[$r['impact']],$r['evidence']],$commits));?></section>
 <?php else:?>
 <div class="metrics"><?php metric('Committed funding',money($committed),'Not collections');metric('Linked verified receipts',money($received));metric('Outstanding',money(max(0,$committed-$received)));metric('Commitment records',(string)count($commits));?></div>
 <section class="panel"><div class="panel-head"><h2>Fund-wise CSR report</h2><a class="button secondary" href="<?=h(csrUrl('reports',['export'=>'commitments']))?>">Export commitments CSV</a></div><p>Only corporate commitments and linked receipts are shown here. <a href="?admin=1&amp;view=equipment">Open master funding register</a> for all verified donations and targets.</p><?php $rows=[];foreach($summary as $f){$id=$f['id'];$co=$commitByFund[$id]??0;$re=$receivedByFund[$id]??0;$rows[]=[$f['name'],money($co),money($re),money(max(0,$co-$re))];}csrTable(['Fund','CSR committed','CSR verified linked','Outstanding CSR'],$rows);?></section>
 <section class="panel"><h2>Related reporting</h2><div class="filters" style="margin-top:12px"><a href="<?=h(csrUrl('reports',['report'=>'impact']))?>">Implementation & impact evidence</a><a href="?admin=1&amp;view=reports&amp;tab=audit">Activity logs</a></div></section>
 <?php endif;endif;?></div><?php
}
