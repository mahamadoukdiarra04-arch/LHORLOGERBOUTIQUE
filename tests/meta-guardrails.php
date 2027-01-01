<?php
declare(strict_types=1);
// Run only with PHP-CGI, native curl disabled and a disposable MySQL on loopback.
if (PHP_SAPI !== 'cgi-fcgi' || getenv('LHORLOGER_CAPI_QA') !== '1' || function_exists('curl_exec') || function_exists('curl_init')) exit('Isolation required');
else {
    function curl_init($url){return true;}
    function curl_setopt_array($c,$args){$GLOBALS['packets'][]=json_decode($args[CURLOPT_POSTFIELDS],true)['data'][0];}
    function curl_exec($c){return $GLOBALS['response'];}
    function curl_getinfo($c,$mode){return $GLOBALS['code'];}
    function curl_close($c){}
}
require __DIR__.'/../app/meta_capi.php';
require __DIR__.'/../app/meta_campaigns.php';
function audit($ok,$msg){if(!$ok)throw new Exception($msg);echo "PASS $msg\n";}
$config=['meta_capi'=>['environment'=>'production','access_token'=>'OFFLINE']];
$_SERVER['HTTP_HOST']='lhorloger.shop';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/product.php';
$_COOKIE=$_SESSION=$_GET=[];
$p=new PDO('mysql:host=127.0.0.1;port=3327;charset=utf8mb4','root','',[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
audit(str_contains(str_replace('\\','/',$p->query("SELECT @@datadir")->fetchColumn()),'/tmp/capi-qa-'),'isolated mysql');
$db='capi_qa_'.bin2hex(random_bytes(4));
$p->exec("CREATE DATABASE $db CHARACTER SET utf8mb4; USE $db;
CREATE TABLE orders(id INT PRIMARY KEY,status VARCHAR(50),created_at DATETIME,delivered_at DATETIME,quantity INT,unit_price_fcfa INT,order_ref VARCHAR(32),product_id INT,customer_first_name VARCHAR(50),customer_last_name VARCHAR(50),phone VARCHAR(50));
CREATE TABLE products(id INT,sku VARCHAR(20));INSERT INTO products VALUES(1,'NC');
CREATE TABLE accounting_allocations(order_id INT,effect_sign INT,amount_fcfa INT,operation_id INT,treatment VARCHAR(30),id INT);
CREATE TABLE accounting_operations(id INT,effective_at DATETIME,status VARCHAR(20),nature VARCHAR(20),reversal_of_id INT);
CREATE TABLE closer_events(order_id INT,event_type VARCHAR(20),created_at DATETIME);
CREATE TABLE admin_events(order_id INT,event_type VARCHAR(20),created_at DATETIME,message TEXT);");
ensure_meta_capi_schema($p);
$d0=gmdate('Y-m-d H:i:s',time()-93600);$d1=gmdate('Y-m-d H:i:s',time()-7200);$d2=gmdate('Y-m-d H:i:s',time()-3600);
$add=$p->prepare("INSERT INTO orders (id,status,created_at,quantity,unit_price_fcfa,order_ref,product_id,customer_first_name,customer_last_name,meta_client_user_agent,meta_landing_url,meta_origin) VALUES(?,'À confirmer',?,1,25000,?,1,'AA','BB','CLIENT','https://example.invalid/','production')");
foreach(['A','B','C','D','E','F','G'] as $i=>$ref)$add->execute([$i+1,$d0,$ref]);
$send=fn($ref,$key)=>meta_capi_queue_order_event($p,$ref,$key,null,false);
$fact=fn($ref,$key='purchase')=>meta_capi_event_facts($p,$ref,$key);
$send('A','lead');$send('A','lead');
audit(!$fact('A') && $p->query('SELECT count(*) FROM meta_capi_events')->fetchColumn()===1,'ordinary pending, one logical Lead, no PHP Purchase');
$p->exec("INSERT INTO closer_events VALUES(3,'Confirmée','$d0');INSERT INTO admin_events VALUES(4,'commande','$d0','Commande D mise à jour : Confirmée'),(5,'commande','$d0','Commande E mise à jour : Confirmée · saisie rapide')");
foreach(['C','D','E'] as $ref){$send($ref,'confirmed');$send($ref,'confirmed');}
audit($p->query("SELECT COUNT(*) FROM meta_capi_events WHERE event_key='confirmed'")->fetchColumn()===3,'closer, quick and management each one confirmation');

$p->exec("UPDATE orders SET status='Annulée' WHERE id=3");
audit(!$fact('C'),'refusal no purchase');
$p->exec("UPDATE orders SET status='Livrée',delivered_at='$d1' WHERE id IN (1,2,6,7);
INSERT INTO accounting_operations VALUES(1,'$d1','confirmed','receipt',NULL),(2,'$d2','confirmed','receipt',NULL),(3,'$d1','confirmed','expense',NULL);
INSERT INTO accounting_allocations VALUES(1,1,10000,1,'product_revenue',1),(1,1,2000,3,'expense',2),(2,1,25000,1,'product_revenue',3),(6,1,25000,1,'product_revenue',4),(7,1,25000,1,'product_revenue',5)");
audit(!$fact('A'),'partial rejected');
$p->exec("INSERT INTO accounting_allocations VALUES(1,1,15000,2,'product_revenue',6)");
$send('A','purchase');$send('A','purchase');
$dispatch=fn()=>meta_capi_dispatch_pending($p,50,'purchase');
$packets=[];$code=0;$response=false;
audit($dispatch()===0&&count($packets)===1,'lost reply, one attempt');
$m=$packets[0];audit($m['event_time']===meta_capi_timestamp($d2)&&$m['custom_data']['value']===25000&&$m['custom_data']['currency']==='XOF'&&$m['user_data']['client_user_agent']==='CLIENT','paid at settlement 25000 XOF client origin');
audit($dispatch()===0&&count($packets)===1,'backoff');
$p->exec("UPDATE meta_capi_events SET retry_at=NULL");
$code=200;$response='{"events_received":0}';audit($dispatch()===0,'200 empty ack rejected');
$p->exec("UPDATE meta_capi_events SET retry_at=NULL");
$response='{"events_received":1}';audit($dispatch()===1&&$packets[0]===$packets[1]&&$packets[1]===$packets[2],'third attempt accepted, same ID and time');
$p->exec("INSERT INTO accounting_operations VALUES(4,'$d2','confirmed','transfer',NULL);INSERT INTO accounting_allocations VALUES(1,1,25000,4,'transfer',7)");
$send('A','purchase');audit($dispatch()===0&&$fact('A')['occurred_at']===$d2,'transfer + double validation no second send');
$send('B','purchase');audit($dispatch()===1&&$packets[3]['event_id']!==$m['event_id'],'second purchase different ID');

$send('F','purchase');
$p->exec("UPDATE orders SET meta_origin='test' WHERE id=6");
$config['meta_capi']['test_event_code']='offline';
audit(!$dispatch()&&meta_origin()==='test','test environment disabled');
unset($config['meta_capi']['test_event_code']);
audit(!$dispatch()&&count($packets)===4,'reactivation blocked');
try {$send('F','purchase'); throw new Exception('test queued');}catch(RuntimeException $e){}
meta_capi_repair_unsent_dates($p);
audit(array_column(meta_capi_purchase_audit($p),'status','order_ref')['F']==='review','no test recovery');
$send('G','purchase');$code=400;$response='{}';
audit(!$dispatch()&&!$dispatch()&&count($packets)===5,'permanent blocked');
audit(meta_response_kind(503,[])==='temporary','temporary classified');
$now=strtotime($d0.' UTC');
$a=meta_touch_history([],['utm_content'=>'A_poignet'],$now-200);
$c=meta_touch_history($a,['utm_content'=>'C_demo'],$now-100);
$b=meta_touch_history(meta_touch_history([],[],$now-300),['utm_content'=>'B_prix'],$now-10);
$save=$p->prepare("UPDATE orders SET meta_touches=? WHERE order_ref=?");
$save->execute([json_encode($c),'A']);$save->execute([json_encode($b),'B']);
[$orders,$groups]=meta_campaign_report($p,'2000-01-01','2099-01-01');
audit(count($groups)===2 && array_sum(array_column($groups,'total'))===50000 && $c['first']['utm_content']==='A_poignet' && $c['last']['utm_content']==='C_demo' && $b['first']['kind']==='inconnue' && $b['last']['utm_content']==='B_prix','first and last campaign, unique sale');
audit(!isset(meta_touch_history($c,[],$now+META_TOUCH_TTL)['last']),'campaign expired');
$_COOKIE['_fbc']='fb.1.1700000000000.offline';
$_GET=['watch'=>'nocturne-chrono','ref'=>'private','token'=>'private'];
meta_capi_capture_landing_context();$_COOKIE=[];
$x=meta_capi_order_attribution(['meta_fbc'=>'']);
audit($x['fbc']!==null&&!str_contains($x['landing_url'],'private'),'empty input and sanitized URL');
$_SESSION=[];
audit(meta_capi_order_attribution([])['fbc']===null,'isolated sessions');
audit(meta_capi_order_attribution(['first_name'=>'-test-'])['origin']==='test','explicit QA marker blocked');
$_SERVER['HTTP_SEC_GPC']='1';
audit(meta_capi_order_attribution([])['origin']==='declined','visitor opt out');
meta_decline_receipt($p,'E');
audit(!meta_order_allowed($p,'E'),'opt out pending');
function url(string $s):string{return $s;}
function e(string $s):string{return htmlspecialchars($s);}
function renderHeader():string {
    ob_start();
    require __DIR__.'/../app/templates/store-header.php';
    return ob_get_clean();
}
audit(!str_contains(renderHeader(),'facebook.'),'no browser or fallback when declined');
unset($_SERVER['HTTP_SEC_GPC']);
audit(str_contains(renderHeader(),"fbq('track', 'PageView')")&&str_contains(renderHeader(),'facebook.com/tr?'),'production page and fallback');
$_SERVER['HTTP_HOST']='preview.invalid';
audit(!str_contains(renderHeader(),'facebook.'),'unknown host excluded');
echo "OK offline suite\n";
