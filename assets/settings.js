(()=>{'use strict';
const form=document.querySelector('[data-pwab-settings]');if(!form)return;
const group=form.dataset.pwabSettings;
const section=form.dataset.section;
const extras=[...document.querySelectorAll('[data-pwab-settings-extra]')];
if(group==='general'){
  for(const tr of form.querySelectorAll('tr')){
    const notif=tr.querySelector('[name^="pwab_settings[internal_notifications]"],[name="pwab_settings[notifications_enabled]"],[name="pwab_settings[reminder_enabled]"],[name="pwab_settings[client_expired]"]');
    tr.dataset.pwabGroup=notif?'notifications':'general';
  }
}else{
  const headings={'Activation':'booking','Prestations accessibles en ligne':'booking','Collaborateurs réservables':'booking','Règles de réservation':'booking','Sécurité et retour vers la réservation':'security','Confirmation des réservations':'booking','Textes et traductions':'form','Attribution automatique et compétences':'assignment','Modification par le client':'booking','Personnalisation du formulaire public':'form'};
  let current='booking';for(const child of [...form.children]){
    if(child.tagName==='H2')current=headings[child.textContent.trim()]||current;
    if(child.matches('input[type=hidden],.submit'))continue;
    child.dataset.pwabGroup=current;
  }
}
function show(key){for(const x of form.querySelectorAll('[data-pwab-group]'))x.hidden=x.dataset.pwabGroup!==key;for(const x of extras)x.hidden=x.dataset.pwabSettingsExtra!==key;}
show(section);
// Invalid controls in another tab must remain focusable. Show the entire form on error.
form.addEventListener('invalid',e=>{if(e.target.closest('[data-pwab-group]')?.hidden){for(const n of form.querySelectorAll('[data-pwab-group]'))n.hidden=false;}},true);
// Tabs are normal links so settings work without JavaScript; warn about unsaved changes.
let dirty=false;form.addEventListener('input',()=>{dirty=true;});form.addEventListener('change',()=>{dirty=true;});form.addEventListener('submit',()=>{dirty=false;});
for(const a of document.querySelectorAll('[data-pwab-tab]'))a.addEventListener('click',e=>{if(dirty&&!window.confirm('Des réglages n’ont pas été enregistrés. Changer de rubrique ?'))e.preventDefault();});
})();
