<?php
namespace Pixelwall\AgendaBooking;
if (!defined('ABSPATH')) exit;
// Private customer URLs use per-record signatures; changes require a separate form HMAC.


// One-time event links: never pass client details or management credentials to providers.
function calendar_public_description($r,$label,$lang){
 $s=get_option('pwab_settings',[]);$lang=booking_lang($lang);$t=['fr'=>['Prestation','Contact','Site web'],'de'=>['Dienstleistung','Kontakt','Website'],'en'=>['Service','Contact','Website']][$lang];
 $company=trim((string)($s['company']??''))?:brand_name();$email=calendar_organizer_email();
 return implode("\n",array_filter([$company,$t[0].': '.$label,$email?$t[1].': '.$email:'',$t[2].': '.home_url('/'),calendar_staff_line($r,$lang)]));
}
// Google and Outlook accept basic HTML in their calendar compose descriptions.
// WordPress esc_url strips encoded CR/LF from HTTPS URLs, so use safe HTML breaks.
function calendar_web_description($r,$label,$lang){
 return implode('<br>',array_map(static fn($line)=>esc_html($line),explode("\n",calendar_public_description($r,$label,$lang))));
}
function calendar_organizer_email(){
 $s=get_option('pwab_settings',[]);foreach([$s['email']??'',get_option('admin_email')] as $raw){$email=sanitize_email((string)$raw);if(is_email($email))return $email;}return '';
}
function calendar_organizer_line(){
 $email=calendar_organizer_email();if(!$email)return '';
 $s=get_option('pwab_settings',[]);$name=trim((string)($s['company']??''))?:brand_name();
 $name=preg_replace('/[\x00-\x1f\x7f]/u',' ',$name);$name=str_replace(['^','"'],['^^',"^'"],$name);
 return 'ORGANIZER;CN="'.$name.'":mailto:'.str_replace('%40','@',rawurlencode($email));
}
function calendar_section_title($lang){return ['fr'=>'Ajouter à mon calendrier','de'=>'Zu meinem Kalender hinzufügen','en'=>'Add to my calendar'][booking_lang($lang)];}
function calendar_is_add_action($label,$lang){$l=calendar_labels($lang);$t=booking_common_text($lang);return in_array($label,[$t['google'],$l[0],$l[1],$l[2]],true);}
function calendar_outlook_url($r,$label,$personal=false){
 if(!$r||$r->status!=='confirmed')return '';
 $date=static fn($s)=>gmdate('Y-m-d\TH:i:s\Z',strtotime($s.' UTC'));
 $base=$personal?'https://outlook.live.com/calendar/deeplink/compose':'https://outlook.office.com/calendar/deeplink/compose';
 return $base.'?'.http_build_query(['path'=>'/calendar/action/compose','rru'=>'addevent','subject'=>calendar_event_title($r,$label),'startdt'=>$date($r->starts_utc),'enddt'=>$date($r->ends_utc),'body'=>calendar_web_description($r,$label,$r->booking_lang??'fr'),'location'=>($r->location_type??'')==='office'?($r->location_address??''):''],'','&',PHP_QUERY_RFC3986);
}
function calendar_labels($lang){return [
 'fr'=>['Outlook.com (personnel)','Outlook Microsoft 365','Apple / Outlook (.ics)','Télécharger l’annulation (.ics)','Les ajouts ponctuels ne sont pas synchronisés : en cas de modification ou d’annulation, vérifiez votre calendrier et corrigez ou supprimez l’ancien événement si nécessaire.'],
 'de'=>['Outlook.com (privat)','Outlook Microsoft 365','Apple / Outlook (.ics)','Absage herunterladen (.ics)','Einmalig hinzugefügte Termine werden nicht synchronisiert. Prüfen und korrigieren oder löschen Sie den alten Eintrag bei Änderungen oder Absagen.'],
 'en'=>['Outlook.com (personal)','Outlook Microsoft 365','Apple / Outlook (.ics)','Download cancellation (.ics)','One-time additions do not sync. If your appointment changes or is cancelled, check your calendar and update or remove the old event if needed.']][booking_lang($lang)];}
function calendar_add_actions($r,$label,$lang){$l=calendar_labels($lang);$t=booking_common_text($lang);$url=booking_manage_url($r,['pwab_ics'=>1]);if(!$url||$r->status!=='confirmed')return [];return [$t['google']=>booking_google_calendar_url($r,$label),$l[0]=>calendar_outlook_url($r,$label,true),$l[1]=>calendar_outlook_url($r,$label),$l[2]=>$url];}
function calendar_cancel_url($r){if(!$r||$r->status!=='cancelled'||!empty($r->booking_rejected))return ''; $token=booking_manage_token($r);return $token?add_query_arg('pwab_calendar_cancel',$token,home_url('/','https')):'';}
function calendar_private_headers(){nocache_headers();header('Cache-Control: private, no-store, no-cache, max-age=0',true);header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow, noarchive');header('X-Content-Type-Options: nosniff');}
function calendar_cancel_record($token){if(!is_string($token)||!preg_match('/^([1-9][0-9]{0,18})\.[a-f0-9]{64}$/D',$token,$m))return null;$r=record('appointments',(int)$m[1]);if(!$r||$r->status!=='cancelled'||!empty($r->booking_rejected))return null;$expected=booking_manage_token($r);return $expected&&hash_equals($expected,$token)?$r:null;}
function calendar_cancel_dispatch(){if(!query_has('pwab_calendar_cancel'))return;calendar_private_headers();$raw=query_text('pwab_calendar_cancel');$r=is_ssl()&&get_option('pwab_schema_version')===VERSION&&(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'GET')))==='GET'&&is_string($raw)?calendar_cancel_record($raw):null;if(!$r){status_header(404);exit;}header('Content-Type: text/calendar; charset=UTF-8');header('Content-Disposition: attachment; filename="annulation.ics"');
 // iCalendar TEXT values are escaped and folded by booking_ics(), not HTML.
 echo booking_ics($r); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- RFC 5545 calendar file.
 exit;}
add_action('template_redirect',__NAMESPACE__.'\\calendar_cancel_dispatch',-120);

