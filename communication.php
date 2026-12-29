<?php
namespace Pixelwall\AgendaBooking;
if (!defined('ABSPATH')) exit;

// Keep existing tables and options. Do not send historical expiry notifications on upgrade.
function communication_install(){
 global $wpdb;
 if(get_option('pwab_communication_started')===false){
  $now=gmdate('Y-m-d H:i:s');
  if($wpdb->query($wpdb->prepare('UPDATE %i SET state=\'expired\' WHERE state=\'pending\' AND expires_utc<=%s',tbl('proposals'),$now))===false)wp_die('Migration des propositions incomplète.');
  add_option('pwab_communication_started',$now,'',false);
 }
}
function settings_section(){
 $v=sanitize_key(query_text('section','general'));
 return array_key_exists($v,settings_sections())?$v:'general';
}
function settings_sections(){return ['general'=>'Entreprise et général','booking'=>'Réservations','assignment'=>'Attribution','form'=>'Formulaire public','notifications'=>'Notifications','security'=>'Sécurité'];}
function settings_nav($active){echo '<nav class="pwab-settings-nav" aria-label="Paramètres">';foreach(settings_sections() as $key=>$name)echo '<a class="button" data-pwab-tab="'.esc_attr($key).'" '.($active===$key?'aria-current="page"':'').' href="'.esc_url(admin_url('admin.php?page=pwab-settings&section='.$key)).'">'.esc_html($name).'</a>';echo '</nav><p class="description">Enregistrez vos modifications avant de changer de rubrique. Les réglages existants restent conservés.</p>';}
function communication_meta($id,$to,$subject){global $wpdb;return $wpdb->update(tbl('notifications'),['recipient_email'=>substr(sanitize_email($to),0,190),'mail_subject'=>wp_html_excerpt(sanitize_text_field($subject),255,'')],['id'=>(int)$id])!==false;}
// Direct transactional messages: reserve an idempotency key before sending. Never store OTPs or signed URLs.
function communication_direct($category,$ref,$key,$to,$subject,$body,$staff=false,$lang='fr',$actions=[]){
 global $wpdb;if(get_option('pwab_schema_version')!==VERSION)return false;
 $now=gmdate('Y-m-d H:i:s');$hash=hash('sha256','direct:'.$key);
 $insert=$wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (event_key,category,reference_id,recipient_email,mail_subject,due_utc,created_utc,state) VALUES (%s,%s,%d,%s,%s,%s,%s,%s)',tbl('notifications'),$hash,$category,(int)$ref,substr(sanitize_email($to),0,190),wp_html_excerpt(sanitize_text_field($subject),255,''),$now,$now,'sending'));
 if($insert!==1){return $insert===0&&$wpdb->get_var($wpdb->prepare('SELECT state FROM %i WHERE event_key=%s',tbl('notifications'),$hash))==='sent';}
 $id=(int)$wpdb->insert_id;$ok=false;try{$ok=notice_mail($to,$subject,$body,$staff,$lang,$actions);}catch(\Throwable $e){}
 $wpdb->update(tbl('notifications'),['state'=>$ok?'sent':'failed','sent_utc'=>$ok?gmdate('Y-m-d H:i:s'):null,'error_summary'=>$ok?'':'Envoi non confirmé par WordPress.'],['id'=>$id,'state'=>'sending']);return $ok;
}
function communication_mail_body($body){
 $parts=preg_split('/\R/u',(string)$body);$html='';
 foreach($parts as $line){if(trim($line)===''){$html.='<div style="height:12px;line-height:12px">&nbsp;</div>';continue;}
  if(preg_match('/^(Avant|Après|Rendez-vous initial|Nouvel horaire proposé|Before|After|Original appointment|Proposed new time|Vorher|Nachher|Ursprünglicher Termin|Vorgeschlagener neuer Termin)\s*:\s*(.*)$/u',$line,$m)){$html.='<div style="background:#f0f5f9;border-left:3px solid #1685c5;margin:6px 0;padding:10px 12px"><strong>'.esc_html($m[1]).'</strong><br>'.esc_html($m[2]).'</div>';}
  else $html.='<div style="margin:2px 0;overflow-wrap:anywhere">'.esc_html($line).'</div>';
 }return $html;
}
function communication_words($lang){return [
 'fr'=>['service'=>'Prestation','expired'=>'La proposition a expiré sans réponse. Le rendez-vous initial reste inchangé.','request_declined'=>'Votre demande de modification n’a pas été acceptée. Votre rendez-vous initial reste confirmé.','maintained'=>'Votre rendez-vous initial est maintenu','expiry_title'=>'Expiration de la proposition','reason'=>'Motif du refus','manage'=>'Gérer mon rendez-vous','no_reply'=>'Sans réponse dans le délai, le rendez-vous initial est conservé.','current'=>'Votre rendez-vous actuel','proposed'=>'Nouvel horaire proposé','reserved'=>'Réservé provisoirement','message'=>'Message de notre équipe','confirmed'=>'Rendez-vous confirmé','contact'=>'Contactez notre équipe','request_expired'=>'Le délai de traitement de votre demande de modification a expiré. Votre rendez-vous initial reste confirmé.'],
 'de'=>['service'=>'Leistung','expired'=>'Der Vorschlag ist ohne Antwort abgelaufen. Der ursprüngliche Termin bleibt unverändert.','request_declined'=>'Ihre Änderungsanfrage wurde abgelehnt. Ihr ursprünglicher Termin bleibt bestätigt.','maintained'=>'Ihr ursprünglicher Termin bleibt bestehen','expiry_title'=>'Vorschlag abgelaufen','reason'=>'Grund der Ablehnung','manage'=>'Termin verwalten','no_reply'=>'Ohne Antwort innerhalb der Frist bleibt der ursprüngliche Termin bestehen.','current'=>'Ihr aktueller Termin','proposed'=>'Vorgeschlagener neuer Termin','reserved'=>'Vorläufig reserviert','message'=>'Nachricht unseres Teams','confirmed'=>'Termin bestätigt','contact'=>'Kontaktieren Sie unser Team','request_expired'=>'Die Bearbeitungsfrist Ihrer Änderungsanfrage ist abgelaufen. Ihr ursprünglicher Termin bleibt bestätigt.'],
 'en'=>['service'=>'Service','expired'=>'The proposal expired without a response. Your original appointment remains unchanged.','request_declined'=>'Your change request was declined. Your original appointment remains confirmed.','maintained'=>'Your original appointment remains in place','expiry_title'=>'Proposal expired','reason'=>'Reason for refusal','manage'=>'Manage my appointment','no_reply'=>'Without a response by the deadline, your original appointment remains in place.','current'=>'Your current appointment','proposed'=>'Proposed new time','reserved'=>'Provisionally reserved','message'=>'Message from our team','confirmed'=>'Appointment confirmed','contact'=>'Contact our team','request_expired'=>'The deadline for your change request has passed. Your original appointment remains confirmed.']
 ][booking_lang($lang)];}
function communication_service($r,$lang){$s=record('services',$r->service_id);return $s?booking_service_label($s,$lang):'';}
function communication_agenda_url($r){return admin_url('admin.php?page=pwab-calendar&pwab_date='.local($r->starts_utc)->format('Y-m-d').'&pwab_staff='.(int)$r->staff_id);}
function communication_proposal_body($p,$r,$lang){$w=communication_words($lang);return $w['service'].' : '.communication_service($r,$lang)."\n".proposal_body($p,$r,$lang)."\n\n".$w['no_reply'];}
function proposal_send($p,$r){
 $lang=booking_lang($r->booking_lang?:'fr');$t=proposal_words($lang);$w=communication_words($lang);$id=(int)$p->id;$ref=(int)$r->id;
 if($p->direction==='offer')return communication_direct('client_proposal',$ref,'offer:'.$id,$r->client_email,$t['title'],smart_greeting($r,$lang)."\n\n".communication_proposal_body($p,$r,$lang),false,$lang,[$t['review']=>proposal_url($p,$r)]);
 $prefs=array_merge(internal_notice_defaults(),(array)(get_option('pwab_settings',[])['internal_notifications']??[]));$staff=empty($prefs['customer_change'])||communication_direct('staff_change_request',$ref,'request:staff:'.$id,get_option('pwab_settings',[])['email']??'','Demande de modification à valider',event_client_name($r)."\n".communication_proposal_body($p,$r,'fr'),true,'fr',['Traiter la demande'=>admin_url('admin.php?page=pwab-booking#pwab-proposals')]);
 $actions=($url=booking_manage_url($r))?[$w['manage']=>$url]:[];
 $client=communication_direct('client_change_request',$ref,'request:client:'.$id,$r->client_email,$t['request'],smart_greeting($r,$lang)."\n\n".communication_proposal_body($p,$r,$lang),false,$lang,$actions);return $staff&&$client;
}
function proposal_outcome_mail($p,$r,$state,$by_client,$reason=''){
 if($state==='accepted'||!$p||!$r||!notice_enabled())return;
 $lang=booking_lang($r->booking_lang?:'fr');$t=proposal_words($lang);$w=communication_words($lang);$request=$p->direction==='request';
 $message=$state==='expired'?($request?$w['request_expired']:$w['expired']):($state==='declined'&&$request?$w['request_declined']:($t[$state]??$t['invalid']));
 $subject=$state==='expired'?$w['expiry_title']:$w['maintained'];$reason=$state==='declined'&&!$by_client?$reason:'';
 $body=smart_greeting($r,$lang)."\n\n".$message."\n\n".$w['service'].' : '.communication_service($r,$lang)."\n".$t['old'].' : '.proposal_time($r->starts_utc,$r->ends_utc)."\n".$t['new'].' : '.proposal_time($p->starts_utc,$p->ends_utc)."\n".calendar_staff_line($r,$lang).($reason?"\n\n".$w['reason'].' : '.$reason:'');
 $suffix=$request?'change_':'proposal_';$cat=$suffix.$state;
 $settings=get_option('pwab_settings',[]);$prefs=array_merge(internal_notice_defaults(),(array)($settings['internal_notifications']??[]));
 if($state!=='expired'||!empty($settings['client_expired']??1))communication_direct('client_'.$cat,$r->id,'outcome:client:'.$p->id.':'.$state,$r->client_email,$subject,$body,false,$lang,($url=booking_manage_url($r))?[$w['manage']=>$url]:[]);
 if(($by_client&&!empty($prefs['customer_change']))||($state==='expired'&&!empty($prefs['proposal_expired']))){
  $label=$state==='expired'?($request?'Demande de modification expirée':'Proposition expirée'):'Proposition refusée par le client';
  $fr=proposal_words('fr');$body=event_client_name($r)."\nPrestation : ".communication_service($r,'fr')."\n".calendar_staff_line($r,'fr')."\n".$fr['old'].' : '.proposal_time($r->starts_utc,$r->ends_utc)."\n".$fr['new'].' : '.proposal_time($p->starts_utc,$p->ends_utc)."\n\nLe rendez-vous initial reste inchangé.";
  communication_direct('staff_'.$cat,$r->id,'outcome:staff:'.$p->id.':'.$state,get_option('pwab_settings',[])['email']??'',$label,$body,true,'fr',['Ouvrir l’agenda'=>communication_agenda_url($r)]);
 }
}
// Expiry has always released the hold by timestamp. Persist the status and notify for live parents only.
function communication_expire(){
 global $wpdb;if(get_option('pwab_schema_version')!==VERSION)return;
 $key=null;$now=gmdate('Y-m-d H:i:s');$cutoff=get_option('pwab_communication_started','9999-12-31 00:00:00');
 try{$key=proposal_lock();$rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE state=\'pending\' AND expires_utc<=%s ORDER BY expires_utc,id LIMIT 50',tbl('proposals'),$now))?:[];
 foreach($rows as $p){$r=record('appointments',$p->appointment_id);$valid=$r&&(int)$p->parent_revision===(int)$r->revision&&(int)$p->buffer_before===(int)$r->buffer_before&&(int)$p->buffer_after===(int)$r->buffer_after&&in_array($r->status,['confirmed','pending'],true)&&$r->starts_utc>$now;
 $wpdb->update(tbl('proposals'),['state'=>$valid?'expired':'obsolete','expiry_processed'=>$valid&&$p->expires_utc>$cutoff?0:1],['id'=>$p->id,'state'=>'pending']);}
 }catch(\Throwable $e){return;}finally{if($key)proposal_unlock($key);}
 // Resume unfinished expiry notifications after a crash, without resending a previously journaled email.
 $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE state=\'expired\' AND expiry_processed=0 AND expires_utc>%s ORDER BY expires_utc,id LIMIT 50',tbl('proposals'),$cutoff))?:[];
 foreach($rows as $p){try{$r=record('appointments',$p->appointment_id);$valid=$r&&(int)$r->revision===(int)$p->parent_revision&&in_array($r->status,['confirmed','pending'],true)&&$r->starts_utc>gmdate('Y-m-d H:i:s');
 $settings=get_option('pwab_settings',[]);$prefs=array_merge(internal_notice_defaults(),(array)($settings['internal_notifications']??[]));$complete=true;
 if($valid&&notice_enabled()){proposal_outcome_mail($p,$r,'expired',false);foreach(['client'=>!empty($settings['client_expired']??1),'staff'=>!empty($prefs['proposal_expired'])] as $role=>$enabled){if(!$enabled)continue;$hash=hash('sha256','direct:outcome:'.$role.':'.$p->id.':expired');if(!$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE event_key=%s',tbl('notifications'),$hash)))$complete=false;}}
 if($complete)$wpdb->update(tbl('proposals'),['expiry_processed'=>1],['id'=>$p->id,'state'=>'expired']);
 }catch(\Throwable $e){}}
}
add_action('pwab_notifications_tick',__NAMESPACE__.'\\communication_expire',8);
add_action('pwab_notifications_flush',__NAMESPACE__.'\\communication_expire',8);
function communication_proposal_page($p,$r,$valid,$result,$token,$lang){
 $t=proposal_words($lang);$w=communication_words($lang);$s=get_option('pwab_settings',[]);status_header($valid||$result?200:404);header('Content-Type: text/html; charset=UTF-8');
 echo '<!doctype html><html lang="'.esc_attr($lang).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';wp_enqueue_style('pwab-booking',plugins_url('assets/booking.css',__FILE__),[],VERSION);wp_print_styles(['pwab-booking']);echo '<title>'.esc_html($t['title']).'</title></head><body class="pwab-standalone"><main class="pwab-public" style="--pwab-public-header:'.esc_attr(brand_color()).';--pwab-public-accent:'.esc_attr(sanitize_hex_color($s['color']??'')?:'#1685c5').'"><header class="pwab-public-header"><img src="'.esc_url(brand_icon(192)).'" width="44" height="44" alt=""><strong>'.esc_html(brand_name()).'</strong></header><div class="pwab-public-content"><h2>'.esc_html($t['title']).'</h2>';
 if($valid){echo '<p>'.esc_html(communication_service($r,$lang)).'</p><div class="pwab-proposal-slots">';foreach([[$w['current'],$r->starts_utc,$r->ends_utc,calendar_staff_line($r,$lang)],[$w['proposed'],$p->starts_utc,$p->ends_utc,calendar_staff_line((object)['staff_id'=>$p->staff_id],$lang).' · '.$w['reserved']]] as $i=>$slot)echo '<section class="pwab-proposal-slot '.($i?'is-proposed':'').'"><small>'.esc_html($slot[0]).'</small><strong>'.esc_html(proposal_time($slot[1],$slot[2])).'</strong><p>'.esc_html($slot[3]).'</p></section>';echo '</div>';
 if($p->message)echo '<div class="pwab-public-message"><strong>'.esc_html($w['message']).'</strong><p>'.esc_html($p->message).'</p></div>';
 echo '<p><strong>'.esc_html($t['expires']).' : '.esc_html(local($p->expires_utc)->format('d.m.Y H:i').' ('.tz()->getName().')').'</strong></p><p>'.esc_html($w['no_reply']).'</p><form method="post" class="pwab-proposal-buttons"><input type="hidden" name="_pwab_nonce" value="'.esc_attr(wp_create_nonce(booking_manage_nonce_action($token))).'"><input type="hidden" name="proof" value="'.esc_attr(hash_hmac('sha256','form|'.$token,wp_salt('nonce'))).'"><button name="decision" value="accept">'.esc_html($t['accept']).'</button><button class="pwab-public-danger" name="decision" value="decline">'.esc_html($t['decline']).'</button></form>';
 }else{echo '<p class="'.(in_array($result,['accepted','declined'],true)?'pwab-public-success':'pwab-public-message').'" role="status">'.esc_html($t[$result?:'invalid']).'</p>';
 // Only a successfully authenticated POST may display appointment information; invalid GETs disclose nothing.
 if(in_array($result,['accepted','declined'],true)&&$r){$latest=record('appointments',$r->id);if($latest&&(int)$latest->revision===(int)$r->revision+($result==='accepted'?1:0)&&hash_equals((string)$r->client_email,(string)$latest->client_email)&&in_array($latest->status,['confirmed','pending'],true)){$label=communication_service($latest,$lang);echo '<section class="pwab-proposal-slot"><small>'.esc_html($latest->status==='confirmed'?$w['confirmed']:$w['current']).'</small><strong>'.esc_html(proposal_time($latest->starts_utc,$latest->ends_utc)).'</strong><p>'.esc_html($label).' · '.esc_html(calendar_staff_line($latest,$lang)).'</p></section>';if($url=booking_manage_url($latest))echo '<p><a class="pwab-public-rebook" href="'.esc_url($url).'">'.esc_html($w['manage']).'</a></p>';if($result==='accepted'&&$latest->status==='confirmed'){echo '<div class="pwab-public-calendar-actions">';foreach(calendar_add_actions($latest,$label,$lang) as $caption=>$href)echo '<a rel="noreferrer noopener" href="'.esc_url($href).'">'.esc_html($caption).'</a>';echo '</div><p>'.esc_html(calendar_labels($lang)[4]).'</p>';}}}
 }
 if(is_email($s['email']??''))echo '<p class="pwab-proposal-contact">'.esc_html($w['contact']).' : <a href="'.esc_url('mailto:'.$s['email']).'">'.esc_html($s['email']).'</a></p>';echo '</div></main></body></html>';
}
function communication_test_panel(){
 if(!current_user_can('manage_options'))return;
 echo '<div class="pwab-card"><h2>Test de messagerie</h2><p>Dernière exécution : '.(get_option('pwab_last_mail_tick')?esc_html(wp_date('d.m.Y H:i:s',(int)get_option('pwab_last_mail_tick'),tz())):'Pas encore enregistrée').'</p>';
 if((sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'GET')))==='POST'&&isset($_POST['pwab_mail_test_submit'])){check_admin_referer('pwab_mail_test');$to=sanitize_email(val('test_email'));$ok=is_email($to)&&communication_direct('staff_test',0,'test:'.wp_generate_uuid4(),$to,'Pixelwall Agenda — test','Message de test de la messagerie.',true);echo '<p role="status">'.esc_html($ok?'Message accepté par WordPress. Vérifiez sa réception.':'Échec de l’envoi.').'</p>';}
 echo '<form method="post">';wp_nonce_field('pwab_mail_test');echo '<input type="hidden" name="pwab_mail_test_submit" value="1">';field('Adresse de test','test_email',get_option('admin_email'),'email');submit_button('Envoyer un test','secondary');echo '</form></div>';
}
function communication_labels(){return ['request'=>'Demande reçue','confirm'=>'Confirmation','change'=>'Modification','cancel'=>'Annulation / refus','day'=>'Rappel du jour','proposal'=>'Proposition envoyée','change_request'=>'Demande de modification','change_declined'=>'Modification refusée','change_expired'=>'Demande de modification expirée','proposal_declined'=>'Proposition déclinée','proposal_withdrawn'=>'Proposition retirée','proposal_expired'=>'Proposition expirée','verify'=>'Vérification e-mail','test'=>'Test de messagerie'];}
function communication_label($cat){$staff=str_starts_with($cat,'staff_');return (communication_labels()[substr($cat,$staff?6:7)]??$cat).' — '.($staff?'Interne':'Client');}
function communication_state($state){return ['sent'=>'Envoyé','pending'=>'En attente','obsolete'=>'Obsolète','sending'=>'En cours / à vérifier','failed'=>'Échec'][$state]??$state;}
// Read-only journal filters; callers enforce the administrator capability, and exports additionally verify a nonce.
function communication_filters(){
 global $wpdb;
 $filters=[];
 foreach(['type','state','q','from','to'] as $k)$filters[$k]=query_text($k);
 $type=preg_match('/^(client|staff)_[a-z_]+$/D',$filters['type'])?$filters['type']:'';
 $state=in_array($filters['state'],['sent','pending','obsolete','sending','failed'],true)?$filters['state']:'';
 $like='%'.$wpdb->esc_like($filters['q']).'%';
 $dates=['from'=>'','to'=>''];
 foreach(['from','to'] as $k){if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$filters[$k]))continue;$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$filters[$k],tz());if($d&&$d->format('Y-m-d')===$filters[$k])$dates[$k]=utc($k==='to'?$d->modify('+1 day'):$d);}
 return [$filters,[tbl('notifications'),(int)($type!==''),$type,(int)($state!==''),$state,(int)($filters['q']!==''),$like,$like,$filters['q'],(int)($dates['from']!==''),($dates['from']?:'1000-01-01 00:00:00'),(int)($dates['to']!==''),($dates['to']?:'9999-12-31 23:59:59')]];
}
function communication_csv_cell($x){$x=(string)$x;return preg_match('/^[\s\p{Z}\x{FEFF}]*[=+\-@]|^[\t\r\n]/u',$x)?"'".$x:$x;}
function communication_csv_row(array $fields): string {
 $escaped=array_map(static fn($value)=>'"'.str_replace('"','""',communication_csv_cell($value)).'"',$fields);
 return implode(';',$escaped)."\r\n";
}
function communication_csv(){
 if(!current_user_can('manage_options'))wp_die('Accès refusé.');
 check_admin_referer('pwab_export_notifications');
 global $wpdb;[, $query_args]=communication_filters();
 [$query_table,$has_type,$filter_type,$has_state,$filter_state,$has_search,$email_like,$subject_like,$search_id,$has_from,$date_from,$has_to,$date_to]=$query_args;
 nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="pixelwall-notifications.csv"');header('X-Content-Type-Options: nosniff');
 echo "\xEF\xBB\xBF";
 // CSV encoding is performed in communication_csv_row; HTML escaping would corrupt the download.
 echo communication_csv_row(['Type','Rendez-vous','Destinataire','Objet','État','Création locale','Envoi local','Diagnostic']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV-specific quoting and formula neutralization.
 foreach($wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE (%d=0 OR category=%s) AND (%d=0 OR state=%s) AND (%d=0 OR recipient_email LIKE %s OR mail_subject LIKE %s OR CAST(reference_id AS CHAR)=%s) AND (%d=0 OR created_utc >= %s) AND (%d=0 OR created_utc < %s) ORDER BY id DESC LIMIT 10000',$query_table,$has_type,$filter_type,$has_state,$filter_state,$has_search,$email_like,$subject_like,$search_id,$has_from,$date_from,$has_to,$date_to))?:[] as $n) {
  echo communication_csv_row([communication_label($n->category),$n->reference_id,$n->recipient_email,$n->mail_subject,communication_state($n->state),local($n->created_utc)->format('d.m.Y H:i:s'),$n->sent_utc?local($n->sent_utc)->format('d.m.Y H:i:s'):'',$n->error_summary]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV-specific quoting and formula neutralization.
 }
 exit;
}
add_action('admin_post_pwab_export_notifications',__NAMESPACE__.'\\communication_csv');
function communication_history(){
 if(!current_user_can('manage_options'))return;global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE state<>\'pending\' ORDER BY id DESC LIMIT 50',tbl('proposals')))?:[];
 echo '<div class="pwab-card"><h2>Historique des propositions (50 dernières)</h2><div class="pwab-journal-scroll"><table class="widefat striped"><thead><tr><th>Rendez-vous</th><th>Type</th><th>Créneau proposé</th><th>État</th><th>Échéance</th><th>Motif</th></tr></thead><tbody>';
 foreach($rows as $p){$r=record('appointments',$p->appointment_id);echo '<tr><td>'.(int)$p->appointment_id.($r?' · '.esc_html(event_client_name($r)):'').'</td><td>'.esc_html($p->direction==='offer'?'Proposition entreprise':'Demande client').'</td><td>'.esc_html(proposal_time($p->starts_utc,$p->ends_utc)).'</td><td>'.esc_html(['accepted'=>'Acceptée','declined'=>'Refusée','withdrawn'=>'Retirée','expired'=>'Expirée','obsolete'=>'Obsolète','failed'=>'Envoi non confirmé'][$p->state]??$p->state).'</td><td>'.esc_html(local($p->expires_utc)->format('d.m.Y H:i')).'</td><td>'.esc_html($p->decision_reason?:'—').'</td></tr>';}
 echo '</tbody></table></div></div>';
}
function communication_retryable($n){return $n&&$n->state==='failed'&&in_array($n->category,['client_request','client_confirm','client_change','client_cancel','staff_request','staff_confirm','staff_change','staff_cancel'],true)&&$n->event_stamp!=='';}
function communication_retry(){
 if(!current_user_can('manage_options')||(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'')))!=='POST')wp_die('Accès refusé.');global $wpdb;$id=absint(val('id'));check_admin_referer('pwab_retry_'.$id);$result='error';$key=null;
 try{$key=proposal_lock();$n=record('notifications',$id);$r=$n?record('appointments',$n->reference_id):null;$staff=$n&&str_starts_with($n->category,'staff_');$to=$staff?(get_option('pwab_settings',[])['email']??''):($r->client_email??'');$expected=['request'=>'pending','confirm'=>'confirmed','change'=>'confirmed','cancel'=>'cancelled'];$kind=$n?substr($n->category,$staff?6:7):'';
 if(communication_retryable($n)&&$r&&notice_enabled()&&val('confirm')==='1'&&(string)$r->revision===(string)$n->event_stamp&&$r->status===($expected[$kind]??'')&&($kind==='cancel'||$r->starts_utc>gmdate('Y-m-d H:i:s'))&&is_email($to)&&$to===$n->recipient_email){if($wpdb->update(tbl('notifications'),['state'=>'pending','due_utc'=>gmdate('Y-m-d H:i:s'),'error_summary'=>''],['id'=>$id,'state'=>'failed'])===1){$result='queued';if(!wp_next_scheduled('pwab_notifications_flush'))wp_schedule_single_event(time()+1,'pwab_notifications_flush');}}
 }catch(\Throwable $e){}finally{if($key)proposal_unlock($key);}wp_safe_redirect(admin_url('admin.php?page=pwab-notifications&pwab_retry='.$result),303);exit;
}
add_action('admin_post_pwab_retry_notification',__NAMESPACE__.'\\communication_retry');
function communication_retry_form($n){if(!communication_retryable($n))return;echo '<details><summary>Relancer</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('pwab_retry_'.(int)$n->id);echo '<input type="hidden" name="action" value="pwab_retry_notification"><input type="hidden" name="id" value="'.(int)$n->id.'"><label><input type="checkbox" name="confirm" value="1" required> Je confirme après vérification de la réception.</label><button class="button">Relancer l’envoi</button></form></details>';}
function notifications_page(){
 if(!current_user_can('manage_options'))return;global $wpdb;[$f,$query_args]=communication_filters();[$query_table,$has_type,$filter_type,$has_state,$filter_state,$has_search,$email_like,$subject_like,$search_id,$has_from,$date_from,$has_to,$date_to]=$query_args;$table=tbl('notifications');$total=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE (%d=0 OR category=%s) AND (%d=0 OR state=%s) AND (%d=0 OR recipient_email LIKE %s OR mail_subject LIKE %s OR CAST(reference_id AS CHAR)=%s) AND (%d=0 OR created_utc >= %s) AND (%d=0 OR created_utc < %s)',$query_table,$has_type,$filter_type,$has_state,$filter_state,$has_search,$email_like,$subject_like,$search_id,$has_from,$date_from,$has_to,$date_to));$pages=max(1,(int)ceil($total/50));$page=min($pages,max(1,absint(query_text('pwab_paged','1'))));$offset=($page-1)*50;if(query_has('pwab_retry'))echo '<div class="notice notice-info"><p>'.esc_html(sanitize_key(query_text('pwab_retry'))==='queued'?'Envoi placé en file d’attente.':'Relance impossible : vérifiez le rendez-vous et le destinataire.').'</p></div>';
 echo '<div class="wrap pwab"><h1>Journal des notifications <small>V'.esc_html(VERSION).'</small></h1><p>« Envoyé » signifie que WordPress a accepté le message, pas que le destinataire l’a reçu. Les anciennes lignes ne contiennent pas toujours le destinataire.</p><p><a class="button" href="'.esc_url(admin_url('admin.php?page=pwab-settings&section=notifications')).'">Paramètres et test de messagerie</a></p><div class="pwab-grid">';foreach(['sent'=>'Envoyées','pending'=>'En attente','failed'=>'En échec'] as $k=>$l){$count=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE state=%s',$table,$k));echo '<div class="pwab-card"><span>'.esc_html($l).'</span><strong>'.(int)$count.'</strong></div>';}echo '</div><div class="pwab-card"><form method="get" class="pwab-journal-filter"><input type="hidden" name="page" value="pwab-notifications"><label>Type<select name="type"><option value="">Tous les types</option>';foreach(['client','staff'] as $role)foreach(communication_labels() as $suffix=>$label){$cat=$role.'_'.$suffix;echo '<option value="'.esc_attr($cat).'" '.selected($f['type'],$cat,false).'>'.esc_html(communication_label($cat)).'</option>';}echo '</select></label><label>État<select name="state"><option value="">Tous les états</option>';foreach(['sent','pending','failed','sending','obsolete'] as $state)echo '<option value="'.esc_attr($state).'" '.selected($f['state'],$state,false).'>'.esc_html(communication_state($state)).'</option>';echo '</select></label>';foreach(['q'=>'Destinataire, objet ou n° RDV','from'=>'Du','to'=>'Au'] as $k=>$l)field($l,$k,$f[$k],$k==='q'?'search':'date',false);echo '<button class="button button-primary">Filtrer</button><a class="button" href="'.esc_url(admin_url('admin.php?page=pwab-notifications')).'">Réinitialiser</a></form><p>'.esc_html($total.' enregistrement(s)').' · <a class="button" href="'.esc_url(wp_nonce_url(add_query_arg($f+['action'=>'pwab_export_notifications'],admin_url('admin-post.php')),'pwab_export_notifications')).'">Exporter CSV (max. 10 000)</a></p><div class="pwab-journal-scroll"><table class="widefat striped"><thead><tr><th>Type / objet</th><th>RDV</th><th>Destinataire</th><th>État</th><th>Création locale</th><th>Envoi local</th><th>Diagnostic</th></tr></thead><tbody>';
 foreach($wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE (%d=0 OR category=%s) AND (%d=0 OR state=%s) AND (%d=0 OR recipient_email LIKE %s OR mail_subject LIKE %s OR CAST(reference_id AS CHAR)=%s) AND (%d=0 OR created_utc >= %s) AND (%d=0 OR created_utc < %s) ORDER BY id DESC LIMIT 50 OFFSET %d',$query_table,$has_type,$filter_type,$has_state,$filter_state,$has_search,$email_like,$subject_like,$search_id,$has_from,$date_from,$has_to,$date_to,$offset))?:[] as $n){echo '<tr><td><strong class="pwab-journal-title">'.esc_html(communication_label($n->category)).'</strong>'.($n->mail_subject!==''?'<small class="pwab-journal-subject">'.esc_html($n->mail_subject).'</small>':'').'</td><td>'.($n->reference_id?(int)$n->reference_id:'—').'</td><td>'.esc_html($n->recipient_email?:'—').'</td><td><span class="pwab-journal-state pwab-state-'.esc_attr($n->state).'">'.esc_html(communication_state($n->state)).'</span></td><td>'.esc_html(local($n->created_utc)->format('d.m.Y H:i:s')).'</td><td>'.esc_html($n->sent_utc?local($n->sent_utc)->format('d.m.Y H:i:s'):'—').'</td><td>'.esc_html($n->error_summary?:'—');communication_retry_form($n);echo '</td></tr>';}
 echo '</tbody></table></div><p>Page '.(int)$page.' / '.(int)$pages.' ';foreach([$page-1=>'Précédente',$page+1=>'Suivante'] as $i=>$label)if($i>=1&&$i<=$pages)echo '<a class="button" href="'.esc_url(add_query_arg($f+['page'=>'pwab-notifications','pwab_paged'=>$i],admin_url('admin.php'))).'">'.esc_html($label).'</a> ';echo '</p><p class="description">Les codes de vérification, liens privés et corps des e-mails ne sont pas conservés dans le journal. Aucun renvoi automatique après un résultat d’envoi incertain.</p></div></div>';
}
