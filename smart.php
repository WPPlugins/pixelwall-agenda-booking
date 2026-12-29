<?php
namespace Pixelwall\AgendaBooking;
if (!defined('ABSPATH')) exit;

// Public staff eligibility: missing service configuration preserves legacy behaviour.
function smart_staff_allowed($service,$staff,$o){
 $map=$o['service_staff']??[];
 return !array_key_exists((int)$service,$map)||in_array((int)$staff,array_map('intval',(array)$map[(int)$service]),true);
}
function smart_staff_load($staff,$date){
 global $wpdb;$day=booking_day($date);$a=utc($day);$b=utc($day->modify('+1 day'));
 $rows=$wpdb->get_results($wpdb->prepare('SELECT DATE_SUB(x.starts_utc,INTERVAL x.buffer_before MINUTE) AS a,DATE_ADD(x.ends_utc,INTERVAL COALESCE(x.buffer_after,s.buffer,0) MINUTE) AS b FROM %i x LEFT JOIN %i s ON s.id=x.service_id WHERE x.staff_id=%d AND x.status<>%s AND DATE_SUB(x.starts_utc,INTERVAL x.buffer_before MINUTE)<%s AND DATE_ADD(x.ends_utc,INTERVAL COALESCE(x.buffer_after,s.buffer,0) MINUTE)>%s',tbl('appointments'),tbl('services'),$staff,'cancelled',$b,$a));
 if(!is_array($rows)||$wpdb->last_error)throw new \Exception('read');
 $load=0;foreach($rows as $r)$load+=max(0,strtotime(min($b,$r->b).' UTC')-strtotime(max($a,$r->a).' UTC'));return $load;
}
// Called under the same lock as the final insert. Never silently substitute a specifically chosen staff member.
function smart_choose_staff($service,$date,$clock,$o){
 $best=null;$load=null;
 foreach(booking_catalog('staff',$o) as $s){$id=(int)$s->id;if(!smart_staff_allowed($service->id,$id,$o))continue;$slots=booking_staff_slots($date,$service,$id,$o);if(!isset($slots[$clock]))continue;
  if(($o['assignment']??'balanced')==='first')return $s;
  $n=smart_staff_load($id,$date);if($best===null||$n<$load||($n===$load&&$id<(int)$best->id)){$best=$s;$load=$n;}
 }return $best;
}
function smart_booking_settings_input(){
 if(!((sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'')))==='POST')||!current_user_can('manage_options'))wp_die(esc_html__('Access denied.','pixelwall-agenda-booking'));
 check_admin_referer('pwab_booking_settings');
 $assignment=val('assignment');$change=val('change_mode');$map=[];$staff=array_map(static fn($r)=>(int)$r->id,rows('staff')?:[]);
 foreach(rows('services')?:[] as $s){$id=(int)$s->id;if(empty($_POST['limit_service'][$id]))continue;$raw=is_array($_POST['service_staff'][$id]??null)?array_map('sanitize_text_field',wp_unslash($_POST['service_staff'][$id])):[];$map[$id]=array_values(array_intersect($staff,array_map('absint',array_filter($raw,static fn($v)=>is_string($v)&&ctype_digit($v)))));}
 return ['assignment'=>in_array($assignment,['balanced','first'],true)?$assignment:'balanced','change_mode'=>in_array($change,['auto','manual','disabled'],true)?$change:'auto','service_staff'=>$map,'proposal_hours'=>max(1,min(72,absint(val('proposal_hours'))?:24))];
}
function smart_booking_settings_fields($o){
 echo '<h2>Attribution automatique et compétences</h2><p><label>Mode d’attribution <select name="assignment">';foreach(['balanced'=>'Répartition équilibrée (temps déjà réservé)','first'=>'Premier collaborateur disponible'] as $v=>$l)echo '<option value="'.esc_attr($v).'" '.selected($o['assignment']??'balanced',$v,false).'>'.esc_html($l).'</option>';echo '</select></label></p><p class="description">Les créneaux sont recalculés au moment de la réservation. Les demandes en attente et les battements comptent dans la charge.</p><div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Prestation</th><th>Limiter aux collaborateurs cochés</th>';$staff=rows('staff')?:[];foreach($staff as $r)echo '<th>'.esc_html($r->name).'</th>';echo '</tr></thead><tbody>';foreach(rows('services')?:[] as $s){$id=(int)$s->id;$restricted=array_key_exists($id,$o['service_staff']??[]);echo '<tr><th scope="row">'.esc_html($s->name).'</th><td><input type="checkbox" name="limit_service['.(int)$id.']" value="1" '.checked($restricted,true,false).' aria-label="Restreindre cette prestation"></td>';foreach($staff as $r){$sid=(int)$r->id;echo '<td><input type="checkbox" name="service_staff['.(int)$id.'][]" value="'.(int)$sid.'" '.checked(smart_staff_allowed($id,$sid,$o),true,false).' aria-label="'.esc_attr($s->name.' — '.$r->name).'"></td>';}echo '</tr>';}echo '</tbody></table></div><p>Sans restriction, tous les collaborateurs réservables sont habilités. Une restriction sans collaborateur coché rend la prestation indisponible en ligne.</p><h2>Modification par le client</h2><p><label>Mode <select name="change_mode">';foreach(['auto'=>'Confirmation automatique si disponible','manual'=>'Validation manuelle (conserver les deux créneaux)','disabled'=>'Modification en ligne désactivée'] as $v=>$l)echo '<option value="'.esc_attr($v).'" '.selected($o['change_mode']??'auto',$v,false).'>'.esc_html($l).'</option>';echo '</select></label></p><p><label>Délai maximal des propositions et demandes (heures) <input type="number" name="proposal_hours" min="1" max="72" value="'.(int)($o['proposal_hours']??24).'"></label></p><p class="description">Le rendez-vous initial reste inchangé. Le nouveau créneau est réservé jusqu’à la décision ou l’expiration, au plus tard avant le début de l’un des deux rendez-vous.</p>';
}
function smart_text($lang,$key){$strings=[
 'fr'=>['withdraw'=>'Annuler ma demande','unchanged'=>'Aucune modification : votre rendez-vous reste inchangé.','invalid'=>'Ce lien ne permet plus de gérer un rendez-vous. Il peut avoir expiré, ou votre rendez-vous peut avoir été modifié, annulé ou refusé. Utilisez votre dernier e-mail ou contactez notre équipe.','staff'=>'Votre interlocuteur'],
 'de'=>['withdraw'=>'Meine Anfrage zurückziehen','unchanged'=>'Keine Änderung: Ihr Termin bleibt unverändert.','invalid'=>'Dieser Link ist nicht mehr gültig. Der Termin wurde möglicherweise geändert, abgesagt oder abgelehnt. Verwenden Sie Ihre letzte E-Mail oder kontaktieren Sie uns.','staff'=>'Ihre Kontaktperson'],
 'en'=>['withdraw'=>'Withdraw my request','unchanged'=>'No change: your appointment remains unchanged.','invalid'=>'This link can no longer manage an appointment. It may have expired, or your appointment may have been changed, cancelled or declined. Use your latest email or contact our team.','staff'=>'Your team member']];return $strings[booking_lang($lang)][$key]??'';}
function calendar_staff_line($r,$lang){$person=record('staff',$r->staff_id);return $person?smart_text($lang,'staff').' : '.$person->name:'';}
function calendar_event_title($r,$label){$person=record('staff',$r->staff_id);return $label.' — '.($person&&$person->name?$person->name.' · ':'').brand_name();}
function smart_greeting($r,$lang){$name=event_client_name($r);return ($lang==='de'?'Guten Tag':($lang==='en'?'Hello':'Bonjour')).($name?' '.$name:'').',';}
function smart_rebook($r,$lang){$o=booking_options();return booking_safe_url($o['booking_urls'][$lang]??'')?:booking_safe_url($r->booking_return_url??'');}
function smart_notice_label($cat){$staff=str_starts_with($cat,'staff_');$suffix=substr($cat,$staff?6:7);return (['request'=>'Demande reçue','confirm'=>'Confirmation','change'=>'Modification','cancel'=>'Annulation / refus','day'=>'Rappel du jour'][$suffix]??$cat).' — '.($staff?'Interne':'Client');}
