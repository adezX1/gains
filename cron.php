<?php
// run every 5 minutes: php /path/to/cron.php
if(PHP_SAPI!=='cli') exit;
require 'lib.php';
foreach(find('pay',['status'=>'pending']) as $p) confirm($p['ref']);
foreach(find('orders',['pid'=>['$exists'=>true],'status'=>['$nin'=>['Completed','Canceled','Partial']]]) as $o){
  $r=smm('status',['order'=>$o['pid']]); if(empty($r['status'])) continue;
  $back=0;
  if($r['status']==='Canceled') $back=$o['cost'];
  if($r['status']==='Partial') $back=(int)floor($o['cost']*min(1,max(0,($r['remains']??0)/$o['qty'])));
  if(upd('orders',['_id'=>$o['_id'],'status'=>$o['status']],['$set'=>['status'=>$r['status']]]) && $back) money($o['uid'],$back);
}
