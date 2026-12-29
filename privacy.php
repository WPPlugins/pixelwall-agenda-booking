<?php
namespace Pixelwall\AgendaBooking;
if (!defined('ABSPATH')) exit;

// WordPress invokes these callbacks from its authenticated privacy request workflow.
add_filter('wp_privacy_personal_data_exporters', __NAMESPACE__ . '\\privacy_exporters');
add_filter('wp_privacy_personal_data_erasers', __NAMESPACE__ . '\\privacy_erasers');
function privacy_label($key) {
 $labels=[
  'clients'=>__('Clients','pixelwall-agenda-booking'),
  'appointments'=>__('Appointments','pixelwall-agenda-booking'),
  'notifications'=>__('Notifications','pixelwall-agenda-booking'),
  'staff'=>__('Staff','pixelwall-agenda-booking'),
  'name'=>__('Name','pixelwall-agenda-booking'),
  'email'=>__('Email address','pixelwall-agenda-booking'),
  'phone'=>__('Phone','pixelwall-agenda-booking'),
  'client_name'=>__('Customer name','pixelwall-agenda-booking'),
  'client_email'=>__('Customer email','pixelwall-agenda-booking'),
  'client_phone'=>__('Customer phone','pixelwall-agenda-booking'),
  'subject'=>__('Subject','pixelwall-agenda-booking'),
  'street'=>__('Street','pixelwall-agenda-booking'),
  'postcode'=>__('Postal code','pixelwall-agenda-booking'),
  'city'=>__('City','pixelwall-agenda-booking'),
  'country'=>__('Country','pixelwall-agenda-booking'),
  'starts_utc'=>__('Start (UTC)','pixelwall-agenda-booking'),
  'ends_utc'=>__('End (UTC)','pixelwall-agenda-booking'),
  'status'=>__('Status','pixelwall-agenda-booking'),
  'location_address'=>__('Appointment address','pixelwall-agenda-booking'),
  'booking_reject_reason'=>__('Reason for refusal','pixelwall-agenda-booking'),
  'category'=>__('Category','pixelwall-agenda-booking'),
  'recipient_email'=>__('Recipient email','pixelwall-agenda-booking'),
  'mail_subject'=>__('Email subject','pixelwall-agenda-booking'),
  'state'=>__('Delivery state','pixelwall-agenda-booking'),
  'created_utc'=>__('Created (UTC)','pixelwall-agenda-booking'),
  'sent_utc'=>__('Sent (UTC)','pixelwall-agenda-booking'),
  'active'=>__('Active','pixelwall-agenda-booking'),
  'additional_data'=>__('Additional data','pixelwall-agenda-booking'),
 ];
 return $labels[$key]??$key;
}
function privacy_group_label($kind) {
 /* translators: %s: Type of personal data. */
 return sprintf(__('Pixelwall Agenda – Appointment Booking — %s','pixelwall-agenda-booking'),privacy_label($kind));
}
function privacy_display_value($field,$value) {
 $value=(string)$value;
 if ($field==='active' && in_array($value,['0','1'],true)) return $value==='1'?__('Yes','pixelwall-agenda-booking'):__('No','pixelwall-agenda-booking');
 if ($field==='status'||$field==='state') {
  $states=[
  'confirmed'=>__('Confirmed','pixelwall-agenda-booking'),
  'cancelled'=>__('Cancelled','pixelwall-agenda-booking'),
  'pending'=>__('Pending','pixelwall-agenda-booking'),
  'completed'=>__('Completed','pixelwall-agenda-booking'),
  'rejected'=>__('Rejected','pixelwall-agenda-booking'),
  'sending'=>__('Sending','pixelwall-agenda-booking'),
  'sent'=>__('Sent','pixelwall-agenda-booking'),
  'failed'=>__('Failed','pixelwall-agenda-booking'),
  'skipped'=>__('Skipped','pixelwall-agenda-booking'),
  ];
  return $states[$value]??$value;
 }
 return $value;
}
function privacy_exporters($exporters) {
 foreach (['clients','appointments','notifications','staff'] as $kind) {
  $exporters['pixelwall-agenda-booking-'.$kind] = [
   'exporter_friendly_name' => privacy_group_label($kind),
   'callback' => static function($email,$page=1) use ($kind) { return privacy_export($kind,$email,$page); },
  ];
 }
 return $exporters;
}
function privacy_erasers($erasers) {
 $erasers['pixelwall-agenda-booking'] = [
  'eraser_friendly_name' => 'Pixelwall Agenda – Appointment Booking',
  'callback' => __NAMESPACE__ . '\\privacy_erase',
 ];
 return $erasers;
}
function privacy_export($kind,$email,$page=1) {
 global $wpdb;
 $email=sanitize_email($email);
 if (!is_email($email)) return ['data'=>[],'done'=>true];
 $fields=[
  'clients'=>['name','email','phone'],
  'appointments'=>['client_name','client_email','client_phone','subject','street','postcode','city','country','starts_utc','ends_utc','status','location_address','booking_reject_reason'],
  'notifications'=>['category','recipient_email','mail_subject','state','created_utc','sent_utc'],
  'staff'=>['name','email','active'],
 ];
 if (!isset($fields[$kind])) return ['data'=>[],'done'=>true];
 $offset=(max(1,(int)$page)-1)*50;
 $column=$kind==='appointments'?'client_email':($kind==='notifications'?'recipient_email':'email');
 $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE %i=%s ORDER BY id LIMIT 50 OFFSET %d',tbl($kind),$column,$email,$offset));
 if ($wpdb->last_error) throw new \RuntimeException('Pixelwall Agenda: personal data export could not read the database.');
 $data=[];
 foreach ($rows?:[] as $row) {
  $values=[];
  foreach ($fields[$kind] as $field) $values[]=['name'=>privacy_label($field),'value'=>privacy_display_value($field,$row->$field??'')];
  // Free-text internal notes and third-party data require a separate manual review.
  if ($kind==='appointments') $values[]=['name'=>privacy_label('additional_data'),'value'=>__('Ask the site operator to review internal notes and related proposal records for additional personal data.','pixelwall-agenda-booking')];
  $data[]=['group_id'=>'pixelwall-agenda-booking-'.$kind,'group_label'=>privacy_group_label($kind),'item_id'=>'pwab-'.$kind.'-'.(int)$row->id,'data'=>$values];
 }
 return ['data'=>$data,'done'=>count($rows?:[])<50];
}
function privacy_query_ok($result) {
 global $wpdb;
 if ($result===false || $wpdb->last_error) throw new \RuntimeException('Pixelwall Agenda privacy database operation failed.');
 return $result;
}
function privacy_erase($email,$page=1) {
 global $wpdb;
 $result=['items_removed'=>false,'items_retained'=>false,'messages'=>[],'done'=>true];
 $email=sanitize_email($email);
 if (!is_email($email)) return $result;
 $mail='pwab_mail_'.md5(tbl('notifications'));
 $cal='pwab_'.md5(tbl('appointments'));
 $mail_locked=false; $cal_locked=false; $tx=false; $removed=false;
 try {
  // Same lock order as the scheduled mail worker. Do not race booking changes.
  $mail_locked=(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$mail))===1;
  if (!$mail_locked) throw new \RuntimeException('Mail queue busy.');
  $cal_locked=(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$cal))===1;
  if (!$cal_locked) throw new \RuntimeException('Calendar busy.');
  privacy_query_ok($wpdb->query('START TRANSACTION')); $tx=true;
  $now=gmdate('Y-m-d H:i:s');
  // No OFFSET: anonymised records no longer match the email on subsequent pages.
  $rows=privacy_query_ok($wpdb->get_results($wpdb->prepare("SELECT a.id FROM %i a WHERE a.client_email=%s AND (a.status='cancelled' OR a.ends_utc<%s) AND NOT EXISTS (SELECT 1 FROM %i n WHERE n.reference_id=a.id AND n.state IN ('pending','sending')) ORDER BY a.id LIMIT 50",tbl('appointments'),$email,$now,tbl('notifications'))));
  foreach ($rows as $row) {
   $id=(int)$row->id;
   privacy_query_ok($wpdb->query($wpdb->prepare("UPDATE %i SET message='', decision_reason='' WHERE appointment_id=%d",tbl('proposals'),$id)));
   // Preserve delivery state and idempotency keys; redact related free text.
   privacy_query_ok($wpdb->query($wpdb->prepare("UPDATE %i SET recipient_email=CASE WHEN recipient_email=%s THEN '' ELSE recipient_email END, mail_subject='', error_summary='', change_summary=NULL WHERE reference_id=%d AND state NOT IN ('pending','sending')",tbl('notifications'),$email,$id)));
   $changed=privacy_query_ok($wpdb->query($wpdb->prepare("UPDATE %i SET client_id=0,client_name='',client_email='',client_phone='',subject='',street='',postcode='',city='',country='',internal_note=NULL,booking_reject_reason='',location_address='',booking_return_url='',booking_lang='',notify_changes=0,notify_confirm=0,revision=revision+1 WHERE id=%d AND client_email=%s",tbl('appointments'),$id,$email)));
   $removed=$removed||$changed>0;
  }
  // Delete only orphaned customer records; references to other appointments require manual review.
  $clients=privacy_query_ok($wpdb->get_results($wpdb->prepare('SELECT c.id FROM %i c WHERE c.email=%s AND NOT EXISTS (SELECT 1 FROM %i a WHERE a.client_id=c.id) ORDER BY c.id LIMIT 50',tbl('clients'),$email,tbl('appointments'))));
  foreach ($clients as $row) { $changed=privacy_query_ok($wpdb->delete(tbl('clients'),['id'=>(int)$row->id],['%d'])); $removed=$removed||$changed>0; }
  // Standalone completed verification messages have no appointment reference.
  $notices=privacy_query_ok($wpdb->get_results($wpdb->prepare("SELECT id FROM %i WHERE recipient_email=%s AND reference_id=0 AND category='client_verify' AND state NOT IN ('pending','sending') ORDER BY id LIMIT 50",tbl('notifications'),$email)));
  foreach ($notices as $row) { $changed=privacy_query_ok($wpdb->update(tbl('notifications'),['recipient_email'=>'','mail_subject'=>'','error_summary'=>'','change_summary'=>null],['id'=>(int)$row->id])); $removed=$removed||$changed>0; }
  privacy_query_ok($wpdb->query('COMMIT')); $tx=false;
  $result['items_removed']=$removed;
  $result['done']=count($rows)<50&&count($clients)<50&&count($notices)<50;
  if ($result['done']) {
   $remaining=0;
   foreach (['appointments'=>'client_email','clients'=>'email','staff'=>'email','notifications'=>'recipient_email'] as $kind=>$column) {
    $remaining+=(int)privacy_query_ok($wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE %i=%s',tbl($kind),$column,$email)));
   }
   $result['items_retained']=$remaining>0;
   if ($remaining>0) $result['messages'][]=__('Pixelwall Agenda retained active appointments, linked customer records, staff data or notification records requiring manual review.','pixelwall-agenda-booking');
   $result['messages'][]=__('Review additional personal data in internal notes, proposal records, unlinked records, external email/calendar services and backups manually. Temporary security data expires automatically.','pixelwall-agenda-booking');
  }
 } catch (\Throwable $e) {
  if ($tx) $wpdb->query('ROLLBACK');
  $result['items_retained']=true;
  $result['messages'][]=__('Pixelwall Agenda could not complete the erasure. Check the database and retry the request.','pixelwall-agenda-booking');
 } finally {
  if ($cal_locked) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$cal));
  if ($mail_locked) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$mail));
 }
 return $result;
}
