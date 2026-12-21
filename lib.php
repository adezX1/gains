<?php
$C = require __DIR__.'/config.php';
$M = new MongoDB\Driver\Manager($C['mongo_uri']);
const MAP=['root'=>'array','document'=>'array','array'=>'array'];
function cmd($c){ global $M,$C; $r=$M->executeCommand($C['mongo_db'],new MongoDB\Driver\Command($c)); $r->setTypeMap(MAP); return $r->toArray(); }
function find($c,$f=[],$o=[]){ global $M,$C; $r=$M->executeQuery($C['mongo_db'].".$c",new MongoDB\Driver\Query($f,$o)); $r->setTypeMap(MAP); return $r->toArray(); }
function one($c,$f){ return find($c,$f,['limit'=>1])[0]??null; }
function write($c,$b){ global $M,$C; return $M->executeBulkWrite($C['mongo_db'].".$c",$b); }
function ins($c,$d){ // numbered ids
  $n=cmd(['findAndModify'=>'counters','query'=>['_id'=>$c],'update'=>['$inc'=>['n'=>1]],'upsert'=>true,'new'=>true])[0]['value']['n'];
  $b=new MongoDB\Driver\BulkWrite; $b->insert(['_id'=>$n]+$d); write($c,$b); return $n;
}
function upd($c,$f,$u){ $b=new MongoDB\Driver\BulkWrite; $b->update($f,$u); return write($c,$b)->getModifiedCount(); }
function money($uid,$x){ upd('users',['_id'=>$uid],['$inc'=>['bal'=>(int)$x]]); }
// money is stored in cents (KES x 100)
function http($url,$body=null,$headers=[]){
  $h=curl_init($url);
  curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>$headers]);
  if($body!==null) curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body]);
  $r=curl_exec($h); return $r===false?null:json_decode($r,true);
}
function smm($action,$p=[]){ global $C; return http($C['smm_url'], http_build_query(['key'=>$C['smm_key'],'action'=>$action]+$p)); }
function services(){
  $f=__DIR__.'/services.json';
  if(is_file($f) && time()-filemtime($f)<3600) return json_decode(file_get_contents($f),true);
  $r=smm('services');
  if(!$r || isset($r['error'])) return is_file($f)?json_decode(file_get_contents($f),true):[];
  $out=[]; foreach($r as $s) if(($s['type']??'Default')==='Default') $out[$s['service']]=$s;
  file_put_contents($f,json_encode($out)); return $out;
}
function price($s){ global $C; return $s['rate']*$C['usd_to_kes']*$C['markup']; } // KES per 1000
function mpesa($path,$data){
  global $C;
  $t=http($C['mpesa_base'].'/oauth/v1/generate?grant_type=client_credentials',null,
    ['Authorization: Basic '.base64_encode($C['consumer_key'].':'.$C['consumer_secret'])]);
  $ts=(new DateTime('now',new DateTimeZone('Africa/Nairobi')))->format('YmdHis');
  $data+=['BusinessShortCode'=>$C['shortcode'],'Timestamp'=>$ts,
    'Password'=>base64_encode($C['shortcode'].$C['passkey'].$ts)];
  return http($C['mpesa_base'].$path,json_encode($data),
    ['Authorization: Bearer '.($t['access_token']??''),'Content-Type: application/json']);
}
// asks Safaricom directly, so a faked callback cannot add money
function confirm($ref){
  $p=one('pay',['ref'=>(string)$ref,'status'=>'pending']); if(!$p) return;
  $r=mpesa('/mpesa/stkpushquery/v1/query',['CheckoutRequestID'=>$p['ref']]);
  if(!isset($r['ResultCode'])) return;
  $new=(string)$r['ResultCode']==='0'?'paid':'failed';
  if(upd('pay',['_id'=>$p['_id'],'status'=>'pending'],['$set'=>['status'=>$new]]) && $new==='paid'){
    money($p['uid'],$p['amount']*100);
    $by=one('users',['_id'=>$p['uid']])['ref']??null;
    if($by) money($by,$p['amount']*12); // 12% referral bonus
  }
}
function discount($uid){ // percent, from total deposits
  $t=array_sum(array_column(find('pay',['uid'=>$uid,'status'=>'paid']),'amount'));
  return $t>=50000?5:($t>=10000?3:0);
}
function place($uid,$sid,$link,$n){
  $s=services()[$sid]??null; $n=(int)$n; $link=trim($link);
  if(!$s || $n<$s['min'] || $n>$s['max'] || !preg_match('#^https?://#',$link)) return [0,'Check the service, link and quantity.'];
  $cost=(int)ceil(price($s)*(100-discount($uid))/100*$n/1000*100);
  if(!upd('users',['_id'=>$uid,'bal'=>['$gte'=>$cost]],['$inc'=>['bal'=>-$cost]])) return [0,'Not enough balance. Add funds first.'];
  $id=ins('orders',['uid'=>$uid,'name'=>$s['name'],'link'=>$link,'qty'=>$n,'cost'=>$cost,'status'=>'Sending']);
  $r=smm('add',['service'=>$s['service'],'link'=>$link,'quantity'=>$n]);
  if(!empty($r['order'])){ upd('orders',['_id'=>$id],['$set'=>['pid'=>$r['order'],'status'=>'Pending']]); return [$id,'Order placed.']; }
  if(isset($r['error'])){
    money($uid,$cost); upd('orders',['_id'=>$id],['$set'=>['status'=>'Refunded']]);
    return [0,'Order rejected. You were refunded.'];
  }
  upd('orders',['_id'=>$id],['$set'=>['status'=>'Check manually']]); return [$id,'No reply from provider. We will check your order.'];
}
