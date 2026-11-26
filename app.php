<?php
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'app.php') { http_response_code(404); exit; }
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off' || ($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https','samesite'=>'Lax']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
const STORE = __DIR__.'/storage/data.php';
const PREFIX = "<?php http_response_code(404); exit; ?>\n";
function initial(): array { 
 $admin=getenv('DEMO_ADMIN_PASSWORD'); $dealer=getenv('DEMO_DEALER_PASSWORD');
 if(!$admin||!$dealer) throw new RuntimeException('Demo passwords missing');
 return ['users'=>[
 ['id'=>1,'name'=>'Ana Bayi','email'=>'admin@bayinet.test','role'=>'admin','password'=>password_hash($admin,PASSWORD_DEFAULT),'active'=>true],
 ['id'=>2,'name'=>'İstanbul Alt Bayi','email'=>'bayi@bayinet.test','role'=>'dealer','password'=>password_hash($dealer,PASSWORD_DEFAULT),'active'=>true]],
 'products'=>[
 ['id'=>1,'sku'=>'BN-1001','name'=>'Standart Paket','category'=>'Paketler','price'=>25000,'stock'=>120,'active'=>true],
 ['id'=>2,'sku'=>'BN-1002','name'=>'Profesyonel Paket','category'=>'Paketler','price'=>75000,'stock'=>40,'active'=>true],
 ['id'=>3,'sku'=>'BN-2001','name'=>'Ek Hizmet','category'=>'Hizmetler','price'=>12500,'stock'=>80,'active'=>true],
 ['id'=>4,'sku'=>'BN-2002','name'=>'Premium Hizmet','category'=>'Hizmetler','price'=>125000,'stock'=>20,'active'=>true]],
 'orders'=>[], 'payments'=>[], 'next'=>['user'=>3,'product'=>5,'order'=>1,'payment'=>1]]; }
function db(callable $fn, bool $write=false): mixed {
 $lock=fopen(__DIR__.'/storage/data.lock.php','c+'); if(!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Veri dosyası kilitlenemedi.');
 try {
  if(!is_file(STORE)) { $d=initial(); save($d); } else { $raw=file_get_contents(STORE); if($raw===false || !str_starts_with($raw,PREFIX)) throw new RuntimeException('Veri dosyası okunamadı.'); $d=json_decode(substr($raw,strlen(PREFIX)),true,512,JSON_THROW_ON_ERROR); }
  $result=$fn($d); if($write) save($d); return $result;
 } finally { flock($lock,LOCK_UN); fclose($lock); }
}
function save(array $d): void { $tmp=__DIR__.'/storage/tmp-'.bin2hex(random_bytes(8)).'.php'; $s=PREFIX.json_encode($d,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); if(file_put_contents($tmp,$s)!==strlen($s) || !rename($tmp,STORE)) { @unlink($tmp); throw new RuntimeException('Veri kaydedilemedi.'); } @chmod(STORE,0600); }
function h(mixed $s): string { return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function money(int $n): string { return number_format($n/100,2,',','.').' ₺'; }
function post(string $k): string { return trim((string)($_POST[$k]??'')); }
function integer(string $k,int $min=1,int $max=1000000): int { $v=filter_var(post($k),FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]); if($v===false) throw new DomainException('Geçersiz sayı.'); return $v; }
function amount(string $k): int { $v=str_replace(',','.',post($k)); if(!preg_match('/^\d{1,7}(\.\d{1,2})?$/D',$v)) throw new DomainException('Geçersiz tutar.'); return (int)round((float)$v*100); }
function field(string $k,int $max=100): string { $s=post($k); if($s==='' || strlen($s)>$max) throw new DomainException('Zorunlu alanları kontrol edin.'); return $s; }
function lookup(array $items,int $id): ?array { foreach($items as $item) if($item['id']===$id) return $item; return null; }
function idx(array $items,int $id): int { foreach($items as $i=>$item) if($item['id']===$id) return $i; throw new DomainException('Kayıt bulunamadı.'); }
function user(array $d): ?array { $u=lookup($d['users'],(int)($_SESSION['uid']??0)); return $u && $u['active'] ? $u:null; }
function redirect(string $p='dashboard'): never { header('Location: index.php?page='.rawurlencode($p)); exit; }
function flash(string $msg,string $type='ok'): void { $_SESSION['flash']=[$msg,$type]; }
function csrf(): string { return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; }
function status(string $s): string { return ['pending'=>'Beklemede','approved'=>'Onaylandı','completed'=>'Tamamlandı','cancelled'=>'İptal edildi'][$s]??$s; }
function balance(array $d,int $id): int { $v=0; foreach($d['orders'] as $o) if($o['dealer']===$id && in_array($o['status'],['approved','completed'],true)) $v+=$o['total']; foreach($d['payments'] as $p) if($p['dealer']===$id) $v-=$p['amount']; return $v; }
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$page=(string)($_GET['page']??'dashboard');
if(!in_array($page,['dashboard','products','orders','dealers','account','profile','login'],true)) $page='dashboard';
try {
 if($_SERVER['REQUEST_METHOD']==='POST') {
  if(!hash_equals($_SESSION['csrf'],post('csrf'))) throw new DomainException('Oturum doğrulaması başarısız. Sayfayı yenileyin.');
  $action=post('action');
  if($action==='login') {
   $email=strtolower(post('email')); $pass=post('password');
   if(($_SESSION['blocked_until']??0)>time()) throw new DomainException('Çok fazla deneme. Bir dakika sonra tekrar deneyin.');
   $u=db(function($d)use($email,$pass){foreach($d['users'] as $u) if($u['active'] && $u['email']===$email && password_verify($pass,$u['password'])) return $u; return null;});
   if(!$u) { $_SESSION['failures']=($_SESSION['failures']??0)+1; if($_SESSION['failures']>=5){$_SESSION['blocked_until']=time()+60; $_SESSION['failures']=0;} throw new DomainException('E-posta veya şifre hatalı.'); }
   session_regenerate_id(true); $_SESSION=['uid'=>$u['id'],'csrf'=>bin2hex(random_bytes(32))]; redirect();
  }
  if($action==='logout') { $_SESSION=[]; session_destroy(); redirect('login'); }
  db(function(&$d)use($action){
   $u=user($d); if(!$u) throw new DomainException('Lütfen giriş yapın.'); $admin=$u['role']==='admin';
   if(in_array($action,['product_save','dealer_add','dealer_toggle','order_status','payment'],true)&&!$admin) throw new DomainException('Bu işlem için yetkiniz yok.');
   switch($action){
    case 'product_save':
     $id=integer('id',0); $sku=field('sku',40); $name=field('name'); $category=field('category'); $price=amount('price'); $stock=integer('stock',0); if($price<1) throw new DomainException('Fiyat sıfırdan büyük olmalıdır.');
     foreach($d['products'] as $p) if($p['sku']===$sku && $p['id']!==$id) throw new DomainException('Ürün kodu zaten mevcut.');
     $p=['id'=>$id?:$d['next']['product']++,'sku'=>$sku,'name'=>$name,'category'=>$category,'price'=>$price,'stock'=>$stock,'active'=>post('active')==='1']; if($id) $d['products'][idx($d['products'],$id)]=$p; else $d['products'][]=$p; break;
    case 'dealer_add':
     $email=strtolower(field('email',150)); if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new DomainException('Geçersiz e-posta.'); foreach($d['users'] as $v) if($v['email']===$email) throw new DomainException('E-posta zaten kullanılıyor.'); $password=post('password'); if(strlen($password)<10||strlen($password)>72) throw new DomainException('Şifre 10–72 karakter olmalıdır.');
     $d['users'][]=['id'=>$d['next']['user']++,'name'=>field('name'),'email'=>$email,'role'=>'dealer','password'=>password_hash($password,PASSWORD_DEFAULT),'active'=>true]; break;
    case 'dealer_toggle':
     $i=idx($d['users'],integer('id')); if($d['users'][$i]['role']!=='dealer') throw new DomainException('Bu kullanıcı değiştirilemez.'); $d['users'][$i]['active']=!$d['users'][$i]['active']; break;
    case 'order_add':
     $dealer=$admin?integer('dealer'):$u['id']; $v=lookup($d['users'],$dealer); if(!$v||$v['role']!=='dealer'||!$v['active']) throw new DomainException('Geçersiz bayi.');
     $i=idx($d['products'],integer('product')); $p=$d['products'][$i]; $qty=integer('qty',1,10000); if(!$p['active']||$qty>$p['stock']) throw new DomainException('Yeterli stok yok.');
     $d['products'][$i]['stock']-=$qty; $d['orders'][]=['id'=>$d['next']['order']++,'dealer'=>$dealer,'product'=>$p['id'],'name'=>$p['name'],'qty'=>$qty,'price'=>$p['price'],'total'=>$qty*$p['price'],'status'=>'pending','date'=>date('Y-m-d H:i')]; break;
    case 'order_status':
     $i=idx($d['orders'],integer('id')); $o=$d['orders'][$i]; $s=post('status'); $allowed=['pending'=>['approved','cancelled'],'approved'=>['completed','cancelled'],'completed'=>[],'cancelled'=>[]]; if(!in_array($s,$allowed[$o['status']],true)) throw new DomainException('Geçersiz durum değişikliği.'); if($s==='cancelled') $d['products'][idx($d['products'],$o['product'])]['stock']+=$o['qty']; $d['orders'][$i]['status']=$s; break;
    case 'payment':
     $dealer=integer('dealer'); $v=lookup($d['users'],$dealer); if(!$v||$v['role']!=='dealer') throw new DomainException('Geçersiz bayi.'); $n=amount('amount'); if($n<1) throw new DomainException('Tutar sıfırdan büyük olmalıdır.'); $d['payments'][]=['id'=>$d['next']['payment']++,'dealer'=>$dealer,'amount'=>$n,'note'=>field('note'),'date'=>date('Y-m-d H:i')]; break;
    case 'password':
     $i=idx($d['users'],$u['id']); $p=post('new_password'); if(!password_verify(post('old_password'),$u['password'])) throw new DomainException('Mevcut şifre hatalı.'); if(strlen($p)<10||strlen($p)>72||$p!==post('confirm_password')) throw new DomainException('Şifreler eşleşmeli ve 10–72 karakter olmalıdır.'); $d['users'][$i]['password']=password_hash($p,PASSWORD_DEFAULT); break;
    default: throw new DomainException('Geçersiz işlem.');
   }
  },true);
  flash('İşlem başarıyla kaydedildi.'); redirect($page);
 }
 $d=db(fn($d)=>$d); $u=user($d);
} catch(DomainException $e) { flash($e->getMessage(),'error'); redirect($page); } catch(Throwable $e) { error_log($e->getMessage()); http_response_code(500); exit('Veri erişim hatası. storage klasörünün PHP tarafından yazılabilir olduğunu kontrol edin.'); }
if(!$u) $page='login'; elseif($page==='login') redirect();
$admin=$u&&$u['role']==='admin'; if($page==='dealers'&&!$admin) redirect();
$messages=$_SESSION['flash']??null; unset($_SESSION['flash']);
$labels=['dashboard'=>'Genel Bakış','products'=>'Ürünler','orders'=>'Siparişler','dealers'=>'Bayi Yönetimi','account'=>'Cari Hesap','profile'=>'Hesabım'];
$icons=['dashboard'=>'▦','products'=>'▣','orders'=>'▤','dealers'=>'♙','account'=>'₺','profile'=>'⚙'];
$dealers=array_values(array_filter($d['users'],fn($v)=>$v['role']==='dealer'));
$orders=array_values(array_filter($d['orders'],fn($o)=>$admin||$o['dealer']===($u['id']??0))); $orders=array_reverse($orders);
$payments=array_reverse(array_values(array_filter($d['payments'],fn($p)=>$admin||$p['dealer']===($u['id']??0))));
function startform(string $action,string $class=''): void { echo '<form method="post" class="'.h($class).'">'.csrf().'<input type="hidden" name="action" value="'.h($action).'">'; }
function dealerselect(array $dealers,bool $active=true): void { echo '<label>Bayi<select name="dealer" required>'; foreach($dealers as $v) if(!$active||$v['active']) echo '<option value="'.$v['id'].'">'.h($v['name']).'</option>'; echo '</select></label>'; }
require __DIR__.'/views.php';
