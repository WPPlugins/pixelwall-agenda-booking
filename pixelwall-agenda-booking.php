<?php
/**
 * Plugin Name: Pixelwall Agenda – Appointment Booking
 * Description: Appointment scheduling and online booking, hosted on your own WordPress site.
 * Version: 1.0.3
 * Author: Pixelwall Sàrl
 * Author URI: https://pixelwall.ch/
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pixelwall-agenda-booking
 */
namespace Pixelwall\AgendaBooking;
if (!defined('ABSPATH')) exit;
const VERSION = '1.0.3';
function install() {
 global $wpdb;
 require_once ABSPATH . 'wp-admin/includes/upgrade.php';
 $p=$wpdb->prefix.'pwab_'; $c=$wpdb->get_charset_collate();
 $schemas=[
 'staff'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL, email varchar(190) NOT NULL DEFAULT '', user_id bigint unsigned NOT NULL DEFAULT 0, color varchar(7) NOT NULL DEFAULT '#1685c5', active tinyint NOT NULL DEFAULT 1, PRIMARY KEY  (id)",
 'services'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL, duration smallint unsigned NOT NULL DEFAULT 30, buffer smallint unsigned NOT NULL DEFAULT 0, buffer_before smallint unsigned NOT NULL DEFAULT 0, location_type varchar(24) NOT NULL DEFAULT 'later', description text, active tinyint NOT NULL DEFAULT 1, PRIMARY KEY  (id)",
 'clients'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL, email varchar(190) NOT NULL DEFAULT '', phone varchar(60) NOT NULL DEFAULT '', PRIMARY KEY  (id)",
 'appointments'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, staff_id bigint unsigned NOT NULL, service_id bigint unsigned NOT NULL, client_id bigint unsigned NOT NULL, starts_utc datetime NOT NULL, ends_utc datetime NOT NULL, status varchar(24) NOT NULL DEFAULT 'pending', client_name varchar(190) NOT NULL DEFAULT '', client_email varchar(190) NOT NULL DEFAULT '', client_phone varchar(60) NOT NULL DEFAULT '', subject varchar(190) NOT NULL DEFAULT '', street varchar(190) NOT NULL DEFAULT '', postcode varchar(32) NOT NULL DEFAULT '', city varchar(100) NOT NULL DEFAULT '', country varchar(100) NOT NULL DEFAULT '', internal_note text, notify_changes tinyint NOT NULL DEFAULT 0, notify_confirm tinyint NOT NULL DEFAULT 0, revision bigint unsigned NOT NULL DEFAULT 0, booking_lang varchar(2) NOT NULL DEFAULT '', booking_rejected tinyint NOT NULL DEFAULT 0, booking_reject_reason varchar(250) NOT NULL DEFAULT '', buffer_before smallint unsigned NOT NULL DEFAULT 0, buffer_after smallint unsigned NULL DEFAULT NULL, location_type varchar(24) NOT NULL DEFAULT 'later', location_address varchar(500) NOT NULL DEFAULT '', booking_return_url varchar(2000) NOT NULL DEFAULT '', PRIMARY KEY  (id), KEY staff_start (staff_id,starts_utc), KEY client_id (client_id)",
 'availability'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, staff_id bigint unsigned NOT NULL, weekday tinyint unsigned NOT NULL, starts_local time NOT NULL, ends_local time NOT NULL, PRIMARY KEY  (id), KEY staff_day (staff_id,weekday)",
 'proposals'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, appointment_id bigint unsigned NOT NULL, parent_revision bigint unsigned NOT NULL, staff_id bigint unsigned NOT NULL, starts_utc datetime NOT NULL, ends_utc datetime NOT NULL, buffer_before smallint unsigned NOT NULL DEFAULT 0, buffer_after smallint unsigned NOT NULL DEFAULT 0, direction varchar(12) NOT NULL, state varchar(16) NOT NULL DEFAULT 'pending', expires_utc datetime NOT NULL, created_utc datetime NOT NULL, message varchar(500) NOT NULL DEFAULT '', decision_reason varchar(250) NOT NULL DEFAULT '', expiry_processed tinyint NOT NULL DEFAULT 0, PRIMARY KEY  (id), KEY parent (appointment_id), KEY staff_start (staff_id,starts_utc)",
 'absences'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, staff_id bigint unsigned NOT NULL, starts_utc datetime NOT NULL, ends_utc datetime NOT NULL, absence_type varchar(32) NOT NULL DEFAULT 'unspecified', note text, buffer_before smallint unsigned NOT NULL DEFAULT 0, buffer_after smallint unsigned NOT NULL DEFAULT 0, superior_state varchar(24) NOT NULL DEFAULT 'none', PRIMARY KEY  (id), KEY staff_start (staff_id,starts_utc)"
 ];
 foreach($schemas as $table=>$schema) dbDelta("CREATE TABLE {$p}{$table} (\n".str_replace(', ',",\n",$schema)."\n) $c;");
 foreach(array_keys($schemas) as $table){ $name=$p.$table; if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($name)))!==$name) wp_die(esc_html__('Impossible de créer les tables Pixelwall Agenda.','pixelwall-agenda-booking')); }
 add_option('pwab_settings',['company'=>get_bloginfo('name'),'email'=>get_option('admin_email'),'color'=>'#1685c5','timezone'=>wp_timezone_string(),'language'=>substr(get_locale(),0,2)==='de'?'de':(substr(get_locale(),0,2)==='fr'?'fr':'en')]);
 foreach(['absence_type','note'] as $column){if(!$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s',$p.'absences',$column))) wp_die('Migration des absences incomplète.');}
 foreach(['services'=>['buffer_before','location_type'],'appointments'=>['buffer_before','buffer_after','location_type','location_address','booking_return_url'],'absences'=>['buffer_before','buffer_after','superior_state'],'proposals'=>['appointment_id','parent_revision','staff_id','starts_utc','ends_utc','buffer_before','buffer_after','direction','state','expires_utc','created_utc','message','decision_reason','expiry_processed']] as $table=>$cols)foreach($cols as $col)if(!$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s',$p.$table,$col)))wp_die('Migration incomplète.');
 if($wpdb->query($wpdb->prepare('UPDATE %i a LEFT JOIN %i s ON s.id=a.service_id SET a.buffer_after=COALESCE(s.buffer,0) WHERE a.buffer_after IS NULL',$p.'appointments',$p.'services'))===false)wp_die('Migration des battements incomplète.');
 professional_install();
 communication_install();
 update_option('pwab_schema_version',VERSION);
}
function legacy_free_active(){
 $legacy='pixelwall-agenda-free/pixelwall-agenda-free.php';
 return in_array($legacy,(array)get_option('active_plugins',[]),true)||(is_multisite()&&isset(get_site_option('active_sitewide_plugins',[])[$legacy]));
}
register_activation_hook(__FILE__,function(){
 if(legacy_free_active())wp_die(esc_html__('Deactivate the former Pixelwall Agenda Free plugin before activating this edition. Your existing data will not be migrated automatically.','pixelwall-agenda-booking'));
 install();
});
if(legacy_free_active()){
 add_action('admin_notices',function(){
  if(current_user_can('activate_plugins'))echo '<div class="notice notice-warning"><p>'.esc_html__('Pixelwall Agenda Booking is paused because the former Pixelwall Agenda Free plugin is active.','pixelwall-agenda-booking').'</p></div>';
 });
 return;
}
add_action('admin_init',function(){ if(current_user_can('manage_options') && get_option('pwab_schema_version')!==VERSION) install(); });
function settings_clean($v){
 $v=is_array($v)?$v:[]; $old=get_option('pwab_settings',[]);
 $logo=absint($v['logo_id']??0);if($logo&&!brand_logo_id($logo))add_settings_error('pwab_settings','logo','Logo invalide : une image PNG de 512 × 512 px est requise.');$tz=sanitize_text_field($v['timezone']??''); $lang=$v['language']??'fr'; $email=sanitize_email($v['email']??'');
 if(!is_email($email)){add_settings_error('pwab_settings','email','Adresse e-mail invalide.'); $email=$old['email']??get_option('admin_email');}
 return ['client_expired'=>empty($v['client_expired'])?0:1,'public_fields'=>public_fields_clean($v['public_fields']??$old['public_fields']??public_field_modes()),'internal_notifications'=>internal_notice_clean($v['internal_notifications']??[]),'reminder_enabled'=>empty($v['reminder_enabled'])?0:1,'reminder_hour'=>preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',(string)($v['reminder_hour']??''))?$v['reminder_hour']:'07:00','office_address'=>substr(sanitize_text_field($v['office_address']??''),0,500),'app_name'=>sanitize_text_field($v['app_name']??''),'header_color'=>sanitize_hex_color($v['header_color']??'')?:'#12334d','logo_id'=>brand_logo_id(absint($v['logo_id']??0)),'notifications_enabled'=>empty($v['notifications_enabled'])?0:1,'company'=>sanitize_text_field($v['company']??''),'email'=>$email,'color'=>sanitize_hex_color($v['color']??'')?:'#1685c5','timezone'=>in_array($tz,timezone_identifiers_list(),true)?$tz:wp_timezone_string(),'language'=>in_array($lang,['fr','de','en'],true)?$lang:'fr'];
}
add_action('admin_init',function(){register_setting('pwab_settings_group','pwab_settings',['type'=>'array','sanitize_callback'=>__NAMESPACE__.'\\settings_clean']);});
require_once __DIR__.'/calendar.php';
require_once __DIR__.'/collaborative.php';
require_once __DIR__.'/professional.php';
require_once __DIR__.'/booking-security.php';
require_once __DIR__.'/booking.php';
require_once __DIR__.'/booking-common.php';
require_once __DIR__.'/calendar-integrations.php';
require_once __DIR__.'/refinements.php';
require_once __DIR__.'/experience.php';
require_once __DIR__.'/smart.php';
require_once __DIR__.'/proposals.php';
require_once __DIR__.'/communication.php';
require_once __DIR__.'/privacy.php';
add_action('admin_menu',function(){
 add_menu_page('Pixelwall Agenda – Appointment Booking','Agenda Booking','manage_options','pwab-dashboard',__NAMESPACE__.'\\dashboard','dashicons-calendar-alt',26);
 add_submenu_page('pwab-dashboard','Tableau de bord','Tableau de bord','manage_options','pwab-dashboard',__NAMESPACE__.'\\dashboard');
 foreach(['calendar'=>'Agenda','staff'=>'Collaborateurs','services'=>'Prestations','availability'=>'Disponibilités','clients'=>'Clients'] as $key=>$label) add_submenu_page('pwab-dashboard',$label,$label,'manage_options','pwab-'.$key,__NAMESPACE__.'\\calendar_page');
 add_submenu_page('pwab-dashboard','Paramètres','Paramètres','manage_options','pwab-settings',__NAMESPACE__.'\\settings_page');
});
add_action('admin_enqueue_scripts',function($hook){if(str_contains($hook,'page_pwab-')||str_starts_with(sanitize_key(query_text('page')),'pwab-')) {wp_enqueue_style('pwab-admin',plugins_url('admin.css',__FILE__),[],VERSION);wp_enqueue_style('pwab-date-editor',plugins_url('assets/date-editor.css',__FILE__),['pwab-admin'],VERSION);wp_enqueue_media();wp_enqueue_script('pwab-refinements',plugins_url('assets/admin-refinements.js',__FILE__),[],VERSION,true);wp_enqueue_script('pwab-date-editor',plugins_url('assets/date-editor.js',__FILE__),['pwab-refinements'],VERSION,true);wp_enqueue_script('pwab-experience',plugins_url('assets/experience.js',__FILE__),['pwab-date-editor'],VERSION,true);wp_enqueue_script('pwab-settings-ui',plugins_url('assets/settings.js',__FILE__),[],VERSION,true);wp_add_inline_script('pwab-date-editor','window.pwab_date_editor_zone='.wp_json_encode(tz()->getName()).';','before');}});
function dashboard(){
 if(!current_user_can('manage_options')) return;
 global $wpdb; $s=get_option('pwab_settings',[]);
 echo '<div class="wrap pwab"><h1>'.esc_html(brand_name()).' <small>V'.esc_html(VERSION).'</small></h1><p>Votre temps. Votre organisation. Votre indépendance.</p><div class="pwab-banner"><h2>Bienvenue chez '.esc_html($s['company']??'Pixelwall').'</h2><p>Agenda administratif et réservations en ligne.</p></div><div class="pwab-grid">';
 foreach(['appointments'=>'Rendez-vous','staff'=>'Collaborateurs','services'=>'Prestations','clients'=>'Clients'] as $t=>$label){$count=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',tbl($t))); echo '<div class="pwab-card"><span>'.esc_html($label).'</span><strong>'.esc_html($count===null?'—':$count).'</strong></div>';}
 echo '</div>'; experience_dashboard(); echo '<div class="pwab-card"><h2>Configuration</h2><p>Fuseau horaire : '.esc_html($s['timezone']??'').'</p><p>Adresse de contact : '.esc_html($s['email']??'').'</p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=pwab-settings')).'">Configurer Pixelwall Agenda</a></div><div class="pwab-card"><h2>Réservations en ligne</h2><p>Configurez les prestations et les collaborateurs dans Paramètres → Réservations. État actuel : '.(booking_ready(false)?'ouverte':'fermée').'.</p><p>Shortcode public : <code>[pixelwall_agenda_booking]</code></p></div></div>';
}
function settings_page(){if(!current_user_can('manage_options'))return; $section=settings_section();if(in_array($section,['booking','assignment','form','security'],true)){booking_settings_page(true);return;} $s=get_option('pwab_settings',[]); echo '<div class="wrap pwab"><h1>Paramètres '.esc_html(brand_name()).' </h1>';settings_nav($section);settings_errors();echo '<form method="post" action="options.php" class="pwab-card" data-pwab-settings="general" data-section="'.esc_attr($section).'">';settings_fields('pwab_settings_group');echo '<table class="form-table">';
 foreach(['company'=>['Nom de l’entreprise','text'],'email'=>['E-mail de contact','email'],'color'=>['Couleur principale','color']] as $k=>$f){echo '<tr><th><label for="pwab-'.esc_attr($k).'">'.esc_html($f[0]).'</label></th><td><input required id="pwab-'.esc_attr($k).'" type="'.esc_attr($f[1]).'" name="pwab_settings['.esc_attr($k).']" value="'.esc_attr($s[$k]??'').'" class="regular-text"></td></tr>';}
 echo '<tr><th>Nom personnalisé de l’agenda (facultatif)</th><td><input name="pwab_settings[app_name]" value="'.esc_attr($s['app_name']??'').'" placeholder="'.esc_attr(($s['company']??'Pixelwall').' Agenda').'"></td></tr><tr><th>Couleur de l’en-tête</th><td><input type="color" name="pwab_settings[header_color]" value="'.esc_attr($s['header_color']??'#12334d').'"></td></tr><tr><th>Logo / icône</th><td><input type="number" min="0" name="pwab_settings[logo_id]" value="'.(int)($s['logo_id']??0).'"><button type="button" class="button" data-pwab-logo>Choisir une image</button><p class="description">ID d’une image PNG carrée de 512 × 512 px dans la médiathèque (0 = icône standard).</p><img width="64" height="64" src="'.esc_url(brand_icon(192)).'" alt=""></td></tr><tr><th>Notifications automatiques</th><td><label><input type="checkbox" name="pwab_settings[notifications_enabled]" value="1" '.checked($s['notifications_enabled']??0,1,false).'> Activer après test SMTP et Cron</label></td></tr>';echo '<tr><th>Adresse principale de l’entreprise</th><td><input class="regular-text" name="pwab_settings[office_address]" maxlength="500" value="'.esc_attr($s['office_address']??'').'" placeholder="Rue, NPA, localité, pays"></td></tr><tr><th>Rappel le matin du rendez-vous</th><td><label><input type="checkbox" name="pwab_settings[reminder_enabled]" value="1" '.checked($s['reminder_enabled']??0,1,false).'> Activer les rappels client</label><p><label>Heure locale <input type="time" name="pwab_settings[reminder_hour]" value="'.esc_attr($s['reminder_hour']??'07:00').'"></label></p><p class="description">Un rappel par rendez-vous confirmé avec notifications client actives. L’envoi dépend de WP-Cron ; aucun rappel après le début du rendez-vous.</p></td></tr><tr><th>Expiration des propositions</th><td><label><input type="checkbox" name="pwab_settings[client_expired]" value="1" '.checked($s['client_expired']??1,1,false).'> Informer le client à l’expiration d’une proposition ou demande de modification</label></td></tr>';internal_notice_settings($s);echo '<tr><th><label for="pwab-tz">Fuseau horaire</label></th><td><select id="pwab-tz" name="pwab_settings[timezone]">';foreach(array_unique(array_merge([wp_timezone_string()],timezone_identifiers_list())) as $tz) echo '<option '.selected($s['timezone']??'', $tz,false).'>'.esc_html($tz).'</option>';echo '</select></td></tr><tr><th><label for="pwab-lang">Langue publique</label></th><td><select id="pwab-lang" name="pwab_settings[language]">';foreach(['fr'=>'Français','de'=>'Deutsch','en'=>'English'] as $k=>$v)echo '<option value="'.esc_attr($k).'" '.selected($s['language']??'fr',$k,false).'>'.esc_html($v).'</option>';echo '</select></td></tr></table>';submit_button('Enregistrer les paramètres');echo '</form>';if($section==='notifications')communication_test_panel();echo '</div>';}
add_shortcode('pixelwall_agenda_booking',__NAMESPACE__.'\\booking_shortcode');

register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook('pwab_notifications_tick');wp_clear_scheduled_hook('pwab_notifications_flush');});

add_action('admin_init', function(){if(function_exists('wp_add_privacy_policy_content'))wp_add_privacy_policy_content('Pixelwall Agenda – Appointment Booking',wp_kses_post(__('When visitors book an appointment, their name, email, optional phone and address, appointment time and service are stored in this website’s database. Temporary verification and abuse-prevention counters are used to protect booking. Emails are sent through the website’s configured mail provider. Calendar links are optional and are opened only when selected. WordPress privacy tools can export contact records, appointment information and notification metadata associated with your email. Erasure anonymises completed or cancelled appointments and removes eligible unlinked contact data. Active bookings, staff records, pending notifications and other records may require manual review. Contact the site operator for access, correction or deletion of your data.','pixelwall-agenda-booking')));});
