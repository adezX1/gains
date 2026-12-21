<?php
require 'lib.php';
if(!hash_equals($C['callback_secret'],$_GET['s']??'')) { http_response_code(403); exit; }
$d=json_decode(file_get_contents('php://input'),true);
confirm($d['Body']['stkCallback']['CheckoutRequestID']??'');
echo '{"ResultCode":0,"ResultDesc":"OK"}';
