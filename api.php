<?php
require 'lib.php';
header('Content-Type: application/json');
function out($x){ echo json_encode($x); exit; }
$u=!empty($_POST['key'])?one('users',['apikey'=>(string)$_POST['key'],'blocked'=>['$ne'=>true]]):null;
if(!$u) out(['error'=>'Invalid API key']);
switch($_POST['action']??''){
  case 'balance': out(['balance'=>number_format($u['bal']/100,2,'.',''),'currency'=>'KES']);
  case 'services': $d=discount($u['_id']);
    out(array_values(array_map(function($s) use($d){ $s['rate']=round(price($s)*(100-$d)/100,4); return $s; },services())));
  case 'add': [$id,$m]=place($u['_id'],$_POST['service']??'',$_POST['link']??'',$_POST['quantity']??0);
    out($id?['order'=>(int)$id]:['error'=>$m]);
  case 'status': $o=one('orders',['_id'=>(int)($_POST['order']??0),'uid'=>$u['_id']]);
    out($o?['status'=>$o['status'],'charge'=>$o['cost']/100,'currency'=>'KES']:['error'=>'Incorrect order ID']);
  default: out(['error'=>'Incorrect request']);
}
