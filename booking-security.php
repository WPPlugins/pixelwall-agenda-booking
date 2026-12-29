<?php
namespace Pixelwall\AgendaBooking;
if (!defined('ABSPATH')) exit;

function booking_security_text($lang){
 $texts=[
 'fr'=>['rebook'=>'Choisir un autre créneau','send_code'=>'Envoyer le code par e-mail','email_code'=>'Code à six chiffres','code_sent'=>'Code envoyé. Consultez votre messagerie, y compris les indésirables.','code_invalid'=>'Code incorrect ou expiré. Réessayez ou demandez un nouveau code.','code_needed'=>'Vérifiez votre adresse e-mail avant de confirmer.','code_mail'=>'Votre code de vérification','code_body'=>'Voici votre code de vérification pour votre réservation. Il expire dans dix minutes au maximum. Si vous n’avez pas demandé ce code, ignorez ce message.','code_failed'=>'Le code n’a pas pu être envoyé. Réessayez plus tard ou contactez-nous.'],
 'de'=>['rebook'=>'Anderen Termin auswählen','send_code'=>'Code per E-Mail senden','email_code'=>'Sechsstelliger Code','code_sent'=>'Code gesendet. Prüfen Sie auch Ihren Spamordner.','code_invalid'=>'Code falsch oder abgelaufen. Versuchen Sie es erneut oder fordern Sie einen neuen Code an.','code_needed'=>'Bitte bestätigen Sie Ihre E-Mail-Adresse vor der Buchung.','code_mail'=>'Ihr Bestätigungscode','code_body'=>'Hier ist Ihr Bestätigungscode für Ihre Buchung. Er ist höchstens zehn Minuten gültig. Wenn Sie ihn nicht angefordert haben, ignorieren Sie diese Nachricht.','code_failed'=>'Der Code konnte nicht gesendet werden. Versuchen Sie es später erneut oder kontaktieren Sie uns.'],
 'en'=>['rebook'=>'Choose another time','send_code'=>'Send code by email','email_code'=>'Six-digit code','code_sent'=>'Code sent. Check your inbox and spam folder.','code_invalid'=>'Incorrect or expired code. Try again or request a new code.','code_needed'=>'Verify your email address before confirming.','code_mail'=>'Your verification code','code_body'=>'Here is your booking verification code. It expires within ten minutes. If you did not request it, ignore this message.','code_failed'=>'Unable to send the code. Try again later or contact us.']];
 $extra=[
 'fr'=>['booking_limit'=>'La réservation ne peut pas être enregistrée : limite temporaire de réservations ou de tentatives atteinte. Contactez-nous ou réessayez plus tard. Votre code reste utilisable tant qu’il est valide.','code_sending'=>'Envoi du code en cours…','code_rate'=>'Trop de demandes de code. Vous pourrez réessayer après le délai indiqué. Si vous avez déjà un code valide, vous pouvez encore l’utiliser.','code_retry'=>'Nouvel envoi possible dans :','code_retry_ready'=>'Vous pouvez demander un nouveau code. Si votre sélection a expiré, recherchez à nouveau les disponibilités.','code_timeout'=>'Le service de messagerie ne répond pas. Vérifiez votre boîte e-mail avant de réessayer.'],
 'de'=>['booking_limit'=>'Die Buchung konnte nicht gespeichert werden: Das vorübergehende Buchungs- oder Versuchslimit ist erreicht. Kontaktieren Sie uns oder versuchen Sie es später erneut. Ihr Code bleibt bis zum Ablauf gültig.','code_sending'=>'Code wird gesendet…','code_rate'=>'Zu viele Code-Anfragen. Versuchen Sie es nach Ablauf der Wartezeit erneut. Ein noch gültiger Code kann weiterhin verwendet werden.','code_retry'=>'Erneuter Versand möglich in:','code_retry_ready'=>'Sie können einen neuen Code anfordern. Falls Ihre Auswahl abgelaufen ist, suchen Sie erneut nach freien Terminen.','code_timeout'=>'Der E-Mail-Dienst antwortet nicht. Prüfen Sie Ihr Postfach, bevor Sie es erneut versuchen.'],
 'en'=>['booking_limit'=>'Your booking could not be saved: a temporary booking or attempt limit has been reached. Contact us or try again later. Your code remains usable until it expires.','code_sending'=>'Sending your code…','code_rate'=>'Too many code requests. Try again after the displayed waiting time. You can still use a valid code you already received.','code_retry'=>'Request another code in:','code_retry_ready'=>'You can request another code. If your selection has expired, search for availability again.','code_timeout'=>'The mail service is not responding. Check your inbox before trying again.']];
 return ($texts[$lang]??$texts['fr'])+($extra[$lang]??$extra['fr']);
}
// Only a configured HTTPS page on this WordPress site's own origin is allowed.
function booking_safe_url($url){
 if(!is_string($url)||strlen($url)>2000||preg_match('/[\x00-\x20\x7f\\\\]/',$url))return '';
 $a=wp_parse_url($url);$b=wp_parse_url(home_url('/'));
 if(!is_array($a)||!is_array($b)||strtolower($a['scheme']??'')!=='https'||strtolower($b['scheme']??'')!=='https'||empty($a['host'])||strcasecmp($a['host'],$b['host']??'')!==0||($a['port']??443)!==($b['port']??443)||isset($a['user'])||isset($a['pass'])||isset($a['fragment']))return '';
 if(isset($a['query'])){parse_str($a['query'],$q);if(isset($q['pwab_booking_manage'])||isset($q['preview'])||isset($q['pwab_ics'])||isset($q['pwab_proposal'])||isset($q['pwab_calendar_cancel']))return '';}
 return $url;
}
function booking_verify_key($id){return 'pwab_verify_'.hash('sha256',$id);}
function booking_verify_digest($id,$code){return hash_hmac('sha256',$id.'|'.$code,wp_salt('auth'));}
function booking_verify_create($email,$token,$code,$id){
 $data=['email'=>hash_hmac('sha256',strtolower($email),wp_salt('auth')),'slot'=>hash('sha256',$token),'code'=>booking_verify_digest($id,$code),'attempts'=>0,'expires'=>time()+600];
 return set_transient(booking_verify_key($id),$data,600);
}
// Called only under the shared calendar lock. Optionally check a code before checking final quotas; a correct code is consumed once, before saving.
function booking_verify_consume($id,$code,$email,$token,$consume=true){
 if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^[0-9]{6}$/D',$code))return false;
 $key=booking_verify_key($id);$data=get_transient($key);
 if(!is_array($data)||$data['expires']<=time()||$data['attempts']>=5)return false;
 if(!hash_equals($data['email'],hash_hmac('sha256',strtolower($email),wp_salt('auth')))||!hash_equals($data['slot'],hash('sha256',$token)))return false;
 if(!hash_equals($data['code'],booking_verify_digest($id,$code))){$data['attempts']++;if($data['attempts']>=5)delete_transient($key);else set_transient($key,$data,max(1,$data['expires']-time()));return false;}
 return $consume?delete_transient($key):true;
}
// Keep the original integer transient keys for compatibility with earlier versions.
// The companion transient stores the deadline for new requests, including external object caches.
function booking_verify_rate_state($key,$now){
 $n=(int)get_transient($key);if($n<=0)return [0,0];
 $expires=(int)get_transient($key.'_until');
 if($expires<=$now){
  // Older installations did not record the deadline separately. Recover it from the DB when available.
  $legacy=wp_using_ext_object_cache()?0:(int)get_option('_transient_timeout_'.$key,0);
  $expires=$legacy>$now?min($legacy,$now+HOUR_IN_SECONDS):$now+HOUR_IN_SECONDS;
  set_transient($key.'_until',$expires,max(1,$expires-$now));
 }
 return [$n,$expires];
}
function booking_verify_rate_increment($key,$count,$now){
 if(!set_transient($key,$count+1,HOUR_IN_SECONDS))return false;
 set_transient($key.'_until',$now+HOUR_IN_SECONDS,HOUR_IN_SECONDS);
 return true;
}
// Call under the verification-send lock. A rejected request does not consume either quota.
function booking_verify_rate_reserve($email,$ip,$now){
 $keys=[booking_rate_key('verify_ip',$ip),booking_rate_key('verify_email',strtolower($email))];
 $states=[booking_verify_rate_state($keys[0],$now),booking_verify_rate_state($keys[1],$now)];
 $wait=0;foreach([8,3] as $i=>$max)if($states[$i][0]>=$max)$wait=max($wait,$states[$i][1]-$now);
 if($wait>0)return min(HOUR_IN_SECONDS,$wait);
 foreach($keys as $i=>$key)if(!booking_verify_rate_increment($key,$states[$i][0],$now))return -1;
 return 0;
}
function booking_verify_lock(){return 'pwab_verify_send_'.md5(tbl('appointments'));}
function booking_verify_ajax(){
 global $wpdb;[$preview,$o]=booking_request();$email=val('email');$token=val('token');
 if(empty($o['verify_email'])||val('website')!==''||val('consent')!=='1'||strlen($email)>190||!is_email($email))booking_error('invalid');
 if(!booking_read_token($token,$preview))booking_error('expired');
 if(!$preview&&!booking_token_mature($token))booking_error('invalid');
 $lock=booking_verify_lock();if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)booking_error('error',503);
 $result=null;$error='code_failed';$status=503;$retry=0;
 try{
  $ip=(string)(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']??'unknown')));
  $retry=booking_verify_rate_reserve($email,$ip,time());
  if($retry>0){$error='limit';$status=429;}
  elseif($retry===0){$id=bin2hex(random_bytes(16));$code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);if(booking_verify_create($email,$token,$code,$id))$result=[$id,$code];}
 }catch(\Throwable $e){}finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
 if(!$result){if($retry>0){header('Retry-After: '.(int)$retry);wp_send_json_error(['code'=>'limit','retry_after'=>(int)$retry],429);}booking_error($error,$status);}
 [$id,$code]=$result;$lang=booking_lang(val('lang'));$t=booking_security_text($lang);$ok=false;
 try{$ok=communication_direct('client_verify',0,'verify:'.wp_generate_uuid4(),$email,$t['code_mail'].' — '.brand_name(),$t['code_body']."\n\n".$code,false,$lang);}catch(\Throwable $e){}
 if(!$ok){delete_transient(booking_verify_key($id));booking_error('code_failed',503);}
 wp_send_json_success(['challenge'=>$id]);
}
// Read-only check under the shared calendar lock, before the one-time code is consumed.
function booking_submission_blocked($email,$ip,$verified,$check_email=true){
 return ($check_email&&(int)get_transient(booking_rate_key('email',strtolower($email)))>=4)
  ||(int)get_transient(booking_rate_key('ip',$ip))>=8
  ||($verified&&(int)get_transient(booking_rate_key('verify_attempt',$ip))>=30);
}
// Separate administrative action; additional booking quotas require an explicit opt-in.
function booking_verify_reset_admin(){
 if(!((sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'')))==='POST')||!current_user_can('manage_options'))return 'Accès refusé.';
 check_admin_referer('pwab_verify_reset');
 $email=val('pwab_reset_email');$reset_ip=isset($_POST['pwab_reset_ip']);$reset_booking=isset($_POST['pwab_reset_booking']);
 if(($email!==''&&(!is_email($email)||strlen($email)>190))||($email===''&&!$reset_ip))return 'Indiquez une adresse e-mail valide ou sélectionnez votre IP actuelle.';
 $ip=(string)(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']??'')));if($reset_ip&&!filter_var($ip,FILTER_VALIDATE_IP))return 'Adresse IP actuelle non disponible.';
 global $wpdb;$lock=booking_verify_lock();if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return 'Service occupé. Réessayez.';
 $calendar_lock='pwab_'.md5(tbl('appointments'));$calendar_locked=false;
 try{
  if($reset_booking){$calendar_locked=(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$calendar_lock))===1;if(!$calendar_locked)return 'Agenda occupé. Aucun compteur réinitialisé. Réessayez.';}
  $keys=[];if($email!==''){$keys[]=booking_rate_key('verify_email',strtolower($email));if($reset_booking)$keys[]=booking_rate_key('email',strtolower($email));}
  if($reset_ip){$keys[]=booking_rate_key('verify_ip',$ip);if($reset_booking){$keys[]=booking_rate_key('ip',$ip);$keys[]=booking_rate_key('verify_attempt',$ip);}}
  foreach($keys as $key){delete_transient($key);delete_transient($key.'_until');if(get_transient($key)!==false)return 'Réinitialisation incomplète. Réessayez.';}
  return $reset_booking?'Compteurs d’envoi et de réservation sélectionnés réinitialisés. Les autres protections et les rendez-vous sont inchangés.':'Compteurs d’envoi sélectionnés réinitialisés. Les autres protections et les rendez-vous sont inchangés.';
 }finally{if($calendar_locked)$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$calendar_lock));$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
}
function booking_verify_reset_panel(){
 echo '<div class="pwab-card"><h2>Déblocage des codes et des réservations</h2><p>Les envois sont limités à 3 par adresse e-mail et 8 par IP, sur une heure après le dernier envoi comptabilisé. La réservation finale a aussi ses propres limites : 4 réservations par e-mail sur 24 h, 8 par IP sur une heure et 30 tentatives de vérification par IP sur une heure. Réinitialisez uniquement un blocage identifié. Les autres protections restent actives.</p><form method="post">';
 wp_nonce_field('pwab_verify_reset');echo '<input type="hidden" name="pwab_verify_reset" value="1"><p><label>Adresse e-mail à débloquer (facultative) <input type="email" name="pwab_reset_email" maxlength="190" class="regular-text" placeholder="contact@votre-entreprise.ch"></label></p><p><label><input type="checkbox" name="pwab_reset_ip" value="1"> Inclure mon IP actuelle (peut concerner plusieurs utilisateurs sur le même réseau).</label></p><p><label><input type="checkbox" name="pwab_reset_booking" value="1"> Réinitialiser également les compteurs de réservation finale et de tentatives pour les identifiants sélectionnés.</label></p><p>Cette action ne désactive pas la vérification, ne remet pas à zéro les essais de saisie du code et ne modifie aucun rendez-vous. Après le déblocage, rechargez la page publique et choisissez de nouveau un créneau.</p>';
 submit_button('Réinitialiser les compteurs sélectionnés','secondary','submit',false);echo '</form></div>';
}
add_action('wp_ajax_pwab_booking_verify',__NAMESPACE__.'\\booking_verify_ajax');
add_action('wp_ajax_nopriv_pwab_booking_verify',__NAMESPACE__.'\\booking_verify_ajax');
