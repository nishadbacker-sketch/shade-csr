<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=300');
const SOURCE='https://shadekadappadi.org/news';
function readNews(): array {
 if(!function_exists('curl_init') || !class_exists('DOMDocument')) throw new RuntimeException('Required PHP extensions unavailable');
 $ch=curl_init(SOURCE);$html='';
 curl_setopt_array($ch,[CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>9,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_USERAGENT=>'SHADE CSR news sync/1.0',CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$html){if(strlen($html)+strlen($chunk)>2000000)return 0;$html.=$chunk;return strlen($chunk);}]);
 $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if(!$ok||$status!==200)throw new RuntimeException('Source unavailable');
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);$items=[];
 foreach($xp->query('//main//a[starts-with(@href,"/news/")]') as $a){
  $path=$a->getAttribute('href');if(!preg_match('~^/news/[a-z0-9-]+$~D',$path))continue;
  $heading=$xp->query('.//h2',$a)->item(0);if(!$heading)continue;$title=trim($heading->textContent);
  $date=null;foreach($xp->query('.//p',$a) as $p){if(preg_match('/\b(\d{1,2} [A-Za-z]{3} \d{4})\b/',$p->textContent,$m)){$d=DateTimeImmutable::createFromFormat('!j M Y',$m[1],new DateTimeZone('Asia/Kolkata'));if($d&&$d->format('j M Y')===$m[1])$date=$d->format('Y-m-d');break;}}
  if(!$date||$date>(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d')||$title===''||strlen($title)>1000)continue;
  $items[$path]=['title'=>$title,'date'=>$date,'url'=>'https://shadekadappadi.org'.$path];
 }
 usort($items,fn($a,$b)=>strcmp($b['date'],$a['date']));if(count($items)<3)throw new RuntimeException('Incomplete news source');return array_slice($items,0,3);
}
// Private cache; do not use donation database or change public payment settings.
$dir=dirname(__DIR__).'/shade-news-cache';$file=$dir.'/latest.json';
if(!is_dir($dir))@mkdir($dir,0700,true);
$cached=is_file($file)?json_decode((string)@file_get_contents($file),true):null;
$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
if(is_array($cached)&&($cached['checked_day']??'')===$today){echo json_encode($cached,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
$lock=@fopen($dir.'/refresh.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);if(is_array($cached)){echo json_encode($cached);exit;}http_response_code(503);echo '{"articles":[]}';exit;}
try{
 $latest=is_file($file)?json_decode((string)@file_get_contents($file),true):null;
 if(is_array($latest)&&($latest['checked_day']??'')===$today){$cached=$latest;}
 else{
  $cached=['checked_day'=>$today,'articles'=>readNews()];
  $tmp=tempnam($dir,'news-');if($tmp!==false){chmod($tmp,0600);if(file_put_contents($tmp,json_encode($cached,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==false)rename($tmp,$file);else @unlink($tmp);}
 }
}catch(Throwable $e){if(!is_array($cached)){http_response_code(503);$cached=['articles'=>[]];}}
finally{flock($lock,LOCK_UN);fclose($lock);}
echo json_encode($cached,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
