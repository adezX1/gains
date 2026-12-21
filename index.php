<?php
require 'lib.php';
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
if(isset($_GET['r'])) $_SESSION['ref']=(int)$_GET['r'];
function e($v){ return htmlspecialchars((string)$v); }
$v=$_GET['v']??'orders';
function go($m=''){ global $v; $_SESSION['msg']=$m; header('Location: index.php?v='.urlencode($v)); exit; }
$uid=$_SESSION['uid']??null;

if($uid && !empty(one('users',['_id'=>$uid])['blocked'])){ session_destroy(); exit('Account blocked.'); }

if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')) go('Page expired, try again.');
  $a=$_POST['a']??'';
  if($a==='login'||$a==='register'){
    $ph=preg_replace('/^(\+?254|0)/','254',trim((string)$_POST['phone']));
    if(!preg_match('/^254[17]\d{8}$/',$ph) || strlen($_POST['pass'])<8) go('Enter a Safaricom number and a password of 8+ characters.');
    if($a==='register'){
      try{ cmd(['createIndexes'=>'users','indexes'=>[['key'=>['phone'=>1],'name'=>'phone','unique'=>true]]]);
        $new=ins('users',['phone'=>$ph,'pass'=>password_hash($_POST['pass'],PASSWORD_DEFAULT),'bal'=>0,'ref'=>$_SESSION['ref']??null]);
        if($new===1) upd('users',['_id'=>1],['$set'=>['role'=>'super']]); }
      catch(MongoDB\Driver\Exception\BulkWriteException $x){ go('That number already has an account.'); }
    }
    $u=one('users',['phone'=>$ph]);
    if(!$u || !password_verify($_POST['pass'],$u['pass'])) go('Wrong number or password.');
    session_regenerate_id(true); if(!empty($u['blocked'])) go('This account is blocked.');
    $_SESSION['uid']=$u['_id']; go();
  }
  if(!$uid) go();
  if($a==='logout'){ session_destroy(); header('Location: index.php'); exit; }
  if($a==='topup'){
    $amt=(int)$_POST['amount']; if($amt<10) go('Minimum top-up is KES 10.');
    $ph=one('users',['_id'=>$uid])['phone'];
    $r=mpesa('/mpesa/stkpush/v1/processrequest',['TransactionType'=>$C['type'],'Amount'=>$amt,
      'PartyA'=>$ph,'PartyB'=>$C['till']?:$C['shortcode'],'PhoneNumber'=>$ph,
      'CallBackURL'=>$C['site_url'].'/callback.php?s='.$C['callback_secret'],
      'AccountReference'=>'Wallet'.$uid,'TransactionDesc'=>'Top up']);
    if(empty($r['CheckoutRequestID'])) go('M-Pesa request failed. Try again.');
    ins('pay',['uid'=>$uid,'amount'=>$amt,'ref'=>$r['CheckoutRequestID'],'status'=>'pending']);
    go('Enter your M-Pesa PIN on your phone, then refresh.');
  }
  if(str_starts_with($a,'adm_')){
    if((one('users',['_id'=>$uid])['role']??'')!=='super') go('Not allowed.');
    $id=(int)($_POST['id']??0);
    if($a==='adm_money'){ money($id,round((float)$_POST['amount']*100)); ins('adjust',['by'=>$uid,'user'=>$id,'amount'=>(float)$_POST['amount'],'at'=>time()]); }
    if($a==='adm_block' && $id!==1) upd('users',['_id'=>$id],['$set'=>['blocked'=>empty(one('users',['_id'=>$id])['blocked'])]]);
    if($a==='adm_refund'){ $o=one('orders',['_id'=>$id]); if($o && upd('orders',['_id'=>$id,'status'=>'Check manually'],['$set'=>['status'=>'Refunded']])) money($o['uid'],$o['cost']); }
    go('Done.');
  }
  if($a==='order') go(place($uid,$_POST['service']??'',$_POST['link']??'',$_POST['qty']??0)[1]);
  if($a==='mass'){
    $ok=0; $bad=0;
    foreach(array_slice(array_filter(array_map('trim',explode("\n",$_POST['lines']??''))),0,20) as $line){
      $x=array_map('trim',explode('|',$line));
      if(count($x)===3 && place($uid,$x[0],$x[1],$x[2])[0]) $ok++; else $bad++;
    }
    go("$ok orders created, $bad failed.");
  }
  if($a==='key'){ upd('users',['_id'=>$uid],['$set'=>['apikey'=>bin2hex(random_bytes(20))]]); go('New API key created.'); }
  if($a==='password'){
    $h=one('users',['_id'=>$uid])['pass'];
    if(!password_verify($_POST['old']??'',$h) || strlen($_POST['new']??'')<8) go('Wrong password, or the new one is under 8 characters.');
    upd('users',['_id'=>$uid],['$set'=>['pass'=>password_hash($_POST['new'],PASSWORD_DEFAULT)]]); go('Password changed.');
  }
}
$msg=$_SESSION['msg']??''; unset($_SESSION['msg']);
if($uid) foreach(find('pay',['uid'=>$uid,'status'=>'pending'],['sort'=>['_id'=>-1],'limit'=>3]) as $p) confirm($p['ref']);
$t='<input type="hidden" name="csrf" value="'.$_SESSION['csrf'].'">';
$name=$C['site_name'];
$desc="$name: social media marketing services in Kenya. Top up with M-Pesa and track every order.";
$legal=['legal'=>['Legal',"$name is an independent service. It is not affiliated with or endorsed by any social media platform."],
 'terms'=>['Terms of service','Bought followers, likes and views can break platform rules, may drop, and may lead to account penalties. You order at your own risk. Cancelled or undelivered quantities are refunded to your wallet.'],
 'privacy'=>['Privacy policy','We store your phone number, a hashed password, payments and order links to run your account. M-Pesa processes payments and our service provider receives order links.']];
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($name)?></title><meta name="description" content="<?=e($desc)?>"><meta name="theme-color" content="#161d26">
<link rel="icon" href="logo.svg"><link rel="apple-touch-icon" href="icon-192.png"><link rel="manifest" href="manifest.webmanifest">
<style>
:root{color-scheme:dark}body{font:16px/1.5 system-ui,sans-serif;background:#161d26;color:#e6e9ee;max-width:34rem;margin:auto;padding:1rem 1rem 6rem}
a{color:inherit;text-decoration:none}header,.bar{display:flex;gap:.6rem;align-items:center;justify-content:space-between}
input,select,textarea,button,.btn{font:inherit;width:100%;box-sizing:border-box;padding:.8rem 1rem;margin:.3rem 0;border:1px solid #2c3846;border-radius:14px;background:#222b37;color:inherit;display:block}
button,.btn{background:#35c749;color:#08210d;border:0;font-weight:700;text-align:center}.bar .btn{width:auto;border-radius:99px}
.gold{color:#ffd54a;font-weight:800;font-size:1.3rem}.row{display:flex;justify-content:space-between;gap:1rem;padding:1rem 0;border-bottom:1px solid #2c3846;overflow-wrap:anywhere}.row::after{content:"›"}
.card{padding:.8rem 0;border-bottom:1px solid #2c3846;overflow-wrap:anywhere}.tabs{display:flex;gap:1.2rem;overflow-x:auto;white-space:nowrap;padding:.8rem 0}.on{color:#35c749}
nav{position:fixed;bottom:.6rem;left:.8rem;right:.8rem;max-width:34rem;margin:auto;display:flex;background:#1d2631;border:1px solid #2c3846;border-radius:99px}nav a{flex:1;text-align:center;padding:.5rem;font-size:.85rem}
</style></head><body>
<header><a class="bar" href="index.php"><img src="logo.svg" width="36" height="36" alt=""><b><?=e($name)?></b></a></header>
<p role="status"><?=e($msg)?></p>
<?php if(isset($legal[$v])): ?><h2><?=$legal[$v][0]?></h2><p><?=e($legal[$v][1])?></p>
<?php elseif(!$uid): ?>
<h1>Grow your page. Pay with M-Pesa.</h1><p><?=e($desc)?></p>
<form method="post"><?=$t?><input name="phone" inputmode="tel" aria-label="Safaricom number" placeholder="07XXXXXXXX" required><input type="password" name="pass" aria-label="Password" placeholder="Password (8+ characters)" required>
<button name="a" value="login">Log in</button><button name="a" value="register">Create account</button></form>
<p><a href="?v=terms">Terms of service</a> and <a href="?v=privacy">Privacy policy</a></p>
<?php else: $u=one('users',['_id'=>$uid]); ?>
<div class="bar"><span>Balance<br><span class="gold"><?=number_format($u['bal']/100,2)?> Ksh</span></span><a class="btn" href="?v=funds">+ Add funds</a></div>
<?php if($v==='admin' && ($u['role']??'')==='super'): $b=smm('balance'); ?>
<h2>Super admin</h2><p>Provider balance: <?=e(($b['balance']??'?').' '.($b['currency']??''))?><br>Total deposits: KES <?=array_sum(array_column(find('pay',['status'=>'paid']),'amount'))?></p>
<h3>Users</h3><?php foreach(find('users',[],['sort'=>['_id'=>-1],'limit'=>50]) as $x): ?><form method="post" class="card"><?=$t?><input type="hidden" name="id" value="<?=$x['_id']?>">#<?=$x['_id']?> <?=e($x['phone'])?>, KES <?=number_format($x['bal']/100,2)?><?=empty($x['blocked'])?'':' (blocked)'?><input type="number" step="0.01" name="amount" aria-label="Amount" placeholder="Add or subtract KES"><button name="a" value="adm_money">Adjust balance</button><button name="a" value="adm_block">Block or unblock</button></form><?php endforeach ?>
<h3>Orders to check</h3><?php foreach(find('orders',['status'=>'Check manually']) as $o): ?><form method="post" class="card"><?=$t?><input type="hidden" name="id" value="<?=$o['_id']?>">#<?=$o['_id']?> <?=e($o['link'])?>, <?=$o['qty']?><button name="a" value="adm_refund">Refund (only if the provider never got it)</button></form><?php endforeach ?>
<?php elseif($v==='funds'): ?>
<h2>Add funds</h2><form method="post"><?=$t?><input type="number" name="amount" min="10" aria-label="Amount in KES" placeholder="Amount in KES" required><button name="a" value="topup">Pay with M-Pesa</button></form>
<?php elseif($v==='create'): $all=services(); $cat=$_GET['c']??''; $sid=$_GET['s']??'';
 if(isset($all[$sid])): $s=$all[$sid]; ?>
<h2><?=e($s['name'])?></h2><p>KES <?=number_format(price($s)*(100-discount($uid))/100,2)?> per 1000. Order <?=e($s['min'])?> to <?=e($s['max'])?>. Service ID <?=e($sid)?>.</p>
<form method="post"><?=$t?><input type="hidden" name="service" value="<?=e($sid)?>"><input type="url" name="link" aria-label="Link" placeholder="Link to post or profile" required><input type="number" name="qty" aria-label="Quantity" placeholder="Quantity" required><button name="a" value="order">Place order</button></form>
<?php else: ?><input type="search" data-find aria-label="Search" placeholder="Search">
<?php if($cat===''): foreach(array_unique(array_column($all,'category')) as $c): ?><a class="row item" href="?v=create&c=<?=urlencode($c)?>"><?=e($c)?></a><?php endforeach;
 else: foreach($all as $s) if($s['category']===$cat): ?><a class="row item" href="?v=create&s=<?=e($s['service'])?>"><?=e($s['name'])?></a><?php endif; endif; endif ?>
<?php elseif($v==='menu'): ?>
<?php if(($u['role']??'')==='super'): ?><a class="row" href="?v=admin">Super admin</a><?php endif ?>
<p class="card">Your discount: <b class="on"><?=discount($uid)?>%</b><br><small>3% after KES 10,000 in deposits, 5% after KES 50,000.</small></p>
<?php foreach(['mass'=>'Mass order','api'=>'API','top'=>'Top 10','support'=>'Support','bonus'=>'Bonus 12%','profile'=>'Profile','legal'=>'Legal','terms'=>'Terms of service','privacy'=>'Privacy policy'] as $k=>$label): ?><a class="row" href="?v=<?=$k?>"><?=$label?></a><?php endforeach ?>
<?php elseif($v==='mass'): ?>
<h2>Mass order</h2><p>One order per line, up to 20: service ID | link | quantity</p><form method="post"><?=$t?><textarea name="lines" rows="8" aria-label="Orders" required></textarea><button name="a" value="mass">Create orders</button></form>
<?php elseif($v==='api'): ?>
<h2>API</h2><p>Send a POST to <?=e($C['site_url'])?>/api.php with key and action (services, add, status or balance).</p><p class="card"><?=e($u['apikey']??'No key yet')?></p><form method="post"><?=$t?><button name="a" value="key">Create new key</button></form>
<?php elseif($v==='top'): ?><h2>Top 10 services</h2><ol><?php $top=array_count_values(array_column(find('orders'),'name')); arsort($top); foreach(array_slice(array_keys($top),0,10) as $n): ?><li><?=e($n)?></li><?php endforeach ?></ol>
<?php elseif($v==='support'): ?><h2>Support</h2><?php if($C['whatsapp']): ?><a class="btn" href="https://wa.me/<?=e($C['whatsapp'])?>">Chat on WhatsApp</a><?php else: ?><p>Support contact is coming soon.</p><?php endif ?>
<a class="btn" href="<?=e($C['wa_group'])?>">Join our WhatsApp group</a><a class="btn" href="<?=e($C['wa_channel'])?>">Follow our WhatsApp channel</a>
<?php elseif($v==='bonus'): ?><h2>Bonus 12%</h2><p>Earn 12% of every deposit made by people who join with your link.</p><p class="card"><?=e($C['site_url'].'/?r='.$uid)?></p>
<?php elseif($v==='profile'): ?><h2>Profile</h2><p><?=e($u['phone'])?></p><form method="post"><?=$t?><input type="password" name="old" aria-label="Current password" placeholder="Current password"><input type="password" name="new" aria-label="New password" placeholder="New password"><button name="a" value="password">Change password</button><button name="a" value="logout">Log out</button></form>
<?php else: $f=(string)($_GET['f']??''); ?>
<input type="search" data-find aria-label="Search orders" placeholder="URL or order id">
<div class="tabs"><?php foreach([''=>'All','In progress'=>'In progress','Pending'=>'Pending','Completed'=>'Completed','Partial'=>'Partial','Canceled'=>'Canceled'] as $k=>$label): ?><a class="<?=$f===$k?'on':''?>" href="?v=orders&f=<?=urlencode($k)?>"><?=$label?></a><?php endforeach ?></div>
<?php $rows=find('orders',['uid'=>$uid]+($f===''?[]:['status'=>$f]),['sort'=>['_id'=>-1],'limit'=>100]);
 foreach($rows as $o): ?><div class="card item">#<?=$o['_id']?> <?=e($o['name'])?>, <?=$o['qty']?>: <b class="on"><?=e($o['status'])?></b><br><?=e($o['link'])?></div><?php endforeach;
 if(!$rows): ?><p>No orders here yet.</p><a class="btn" href="?v=create">Make an order</a><?php endif; endif ?>
<nav><?php $icons=['orders'=>'<path d="M2 3h3l1 3h16l-3 10H8L4 5H2z"/><circle cx="9" cy="20" r="2"/><circle cx="17" cy="20" r="2"/>',
'create'=>'<path fill-rule="evenodd" d="M12 2a10 10 0 100 20 10 10 0 000-20zm-1 5h2v4h4v2h-4v4h-2v-4H7v-2h4z"/>',
'menu'=>'<path d="M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 13h8v8h-8z"/>']; foreach(['orders'=>'Orders','create'=>'Create','menu'=>'Menu'] as $k=>$label): ?><a class="<?=$v===$k?'on':''?>" href="?v=<?=$k?>"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><?=$icons[$k]?></svg><br><?=$label?></a><?php endforeach ?></nav>
<?php endif ?>
<script>document.querySelector('[data-find]')?.addEventListener('input',e=>{const s=e.target.value.toLowerCase();document.querySelectorAll('.item').forEach(x=>x.style.display=x.textContent.toLowerCase().includes(s)?'':'none')})</script>
</body></html>
