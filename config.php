<?php
return [
  'wa_group'=>'https://chat.whatsapp.com/H0Zfu0iqVFK8oQjG9W3KTf',
  'wa_channel'=>'https://whatsapp.com/channel/0029Vb8N0xYLikgHxdGh790m',
  'mongo_uri'=>'mongodb+srv://USER:PASSWORD@CLUSTER.mongodb.net', 'mongo_db'=>'smm',
  'site_name'=>'ADEZGAINS', 'whatsapp'=>'254111783552', // e.g. 254712345678
  'smm_url'=>'https://delixgainske.com/api/v2', 'smm_key'=>'PUT_KEY',
  'usd_to_kes'=>135,  // used only if the provider bills in USD; set to 1 if it bills in KES
  'markup'=>1.3,      // 1.3 = 30% profit
  'mpesa_base'=>'https://sandbox.safaricom.co.ke', // live: https://api.safaricom.co.ke
  'consumer_key'=>'', 'consumer_secret'=>'', 'shortcode'=>'174379', 'passkey'=>'',
  'type'=>'CustomerPayBillOnline', // Till: CustomerBuyGoodsOnline
  'till'=>'',         // Till number, only for Buy Goods
  'site_url'=>'https://yourdomain.com',
  'callback_secret'=>'CHANGE_TO_LONG_RANDOM_TEXT',
];
