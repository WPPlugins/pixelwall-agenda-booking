/* Pixelwall Agenda — local civil-time editor. Existing form fields remain authoritative. */
(()=>{'use strict';
 const zone=window.pwab_date_editor_zone||document.currentScript?.dataset.tz||'Europe/Zurich';
 const pad=n=>String(n).padStart(2,'0');
 const dateText=d=>`${String(d.getUTCFullYear()).padStart(4,'0')}-${pad(d.getUTCMonth()+1)}-${pad(d.getUTCDate())}`;
 const timeText=d=>`${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`;
 const parse=s=>{if(!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(s||''))return null;const d=new Date(s+':00Z');return Number.isFinite(+d)&&dateText(d)+'T'+timeText(d)===s?d:null;};
 const add=(s,n)=>{const d=parse(s);if(!d)return '';d.setUTCMinutes(d.getUTCMinutes()+n);return dateText(d)+'T'+timeText(d);};
 const diff=(a,b)=>{const x=parse(a),y=parse(b);return x&&y?(+y-+x)/60000:0;};
 function today(){try{const p=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(x=>[x.type,x.value]));return `${p.year}-${p.month}-${p.day}`;}catch(_){const d=new Date();return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;}}
 function element(tag,cls,text){const e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;}
 function button(text,fn,cls=''){const b=element('button','pwab-date-btn '+cls,text);b.type='button';b.addEventListener('click',fn);return b;}
 function label(text,input){const l=element('label','pwab-date-label',text);l.append(input);return l;}
 const nice=s=>s?`${s.slice(8,10)}.${s.slice(5,7)}.${s.slice(0,4)}`:'';
 function announce(input,value){input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));}
 const refreshers=new WeakMap();
 function refresh(input){refreshers.get(input)?.();}
 function enhance(input){
  if(input.disabled||input.readOnly||!input.parentElement||typeof HTMLDialogElement==='undefined'||typeof HTMLDialogElement.prototype.showModal!=='function')return;
  const type=input.type, hasDate=type!=='time',hasTime=type!=='date',parent=input.closest('label');
  const name=parent?Array.from(parent.childNodes).filter(n=>n.nodeType===3).map(n=>n.textContent).join(' ').trim():input.getAttribute('aria-label')||'Date ou heure';
  const trigger=button('',()=>open(),'pwab-date-trigger');trigger.setAttribute('aria-haspopup','dialog');
  const show=()=>{const v=input.value;trigger.textContent=v?(hasDate?nice(v)+(hasTime?' · '+v.slice(11,16):''):v):'Choisir '+(hasDate?(hasTime?'la date et l’heure':'la date'):'l’heure');trigger.setAttribute('aria-label',name+' : '+trigger.textContent);};
  input.insertAdjacentElement('afterend',trigger);input.classList.add('pwab-date-native');input.tabIndex=-1;input.setAttribute('aria-hidden','true');refreshers.set(input,show);show();input.addEventListener('input',show);input.addEventListener('change',show);
  input.addEventListener('invalid',e=>{if(document.querySelector('dialog.pwab-date-dialog[open]')){e.preventDefault();return;}e.preventDefault();trigger.focus();open();});
  function open(){
   if(document.querySelector('dialog.pwab-date-dialog[open]'))return;
   let chosen=hasDate?(input.value.slice(0,10)||today()):today();let tm=hasTime?(type==='time'?input.value:input.value.slice(11,16))||'09:00':'00:00';let month=Number(chosen.slice(5,7))-1,year=Number(chosen.slice(0,4));
   const dlg=element('dialog','pwab-date-dialog'),title=element('h2','pwab-date-title',name),content=element('div','pwab-date-content'),error=element('p','pwab-date-error');error.setAttribute('role','alert');dlg.setAttribute('aria-label',name);dlg.append(title,content,error);
   const selectedLabel=element('p','pwab-date-selected');selectedLabel.setAttribute('aria-live','polite');const grid=element('div','pwab-date-days'),monthSelect=element('select','pwab-date-month'),yearInput=element('input','pwab-date-year');yearInput.type='number';yearInput.min='1900';yearInput.max='9999';yearInput.step='1';yearInput.setAttribute('aria-label','Année');monthSelect.setAttribute('aria-label','Mois');
   const monthNames=Array.from({length:12},(_,m)=>new Intl.DateTimeFormat('fr-CH',{month:'long',timeZone:'UTC'}).format(new Date(Date.UTC(2027,m,1))));monthNames.forEach((n,i)=>{const o=element('option','',n);o.value=i;monthSelect.append(o);});
   function render(){selectedLabel.textContent='Date choisie : '+nice(chosen);monthSelect.value=String(month);yearInput.value=year;grid.replaceChildren();['Lu','Ma','Me','Je','Ve','Sa','Di'].forEach(n=>grid.append(element('span','pwab-date-weekday',n)));let first=new Date(Date.UTC(year,month,1)),last=new Date(Date.UTC(year,month+1,0)).getUTCDate();for(let i=0;i<(first.getUTCDay()+6)%7;i++)grid.append(element('span'));for(let d=1;d<=last;d++){const value=`${year}-${pad(month+1)}-${pad(d)}`;const b=button(String(d),()=>{chosen=value;render();grid.querySelector('[aria-pressed="true"]')?.focus();},'pwab-date-day');b.setAttribute('aria-pressed',String(chosen===value));b.setAttribute('aria-label',nice(value));if(value===today())b.classList.add('pwab-date-today');grid.append(b);} }
   function jump(delta){const d=new Date(Date.UTC(year,month+delta,1));if(d.getUTCFullYear()<1900||d.getUTCFullYear()>9999)return;year=d.getUTCFullYear();month=d.getUTCMonth();render();}
   function chooseDay(v){chosen=v;year=Number(v.slice(0,4));month=Number(v.slice(5,7))-1;render();}
   if(hasDate){const shortcuts=element('div','pwab-date-row');shortcuts.append(button('Aujourd’hui',()=>chooseDay(today())),button('Demain',()=>chooseDay(add(today()+'T00:00',1440).slice(0,10))));const nav=element('div','pwab-date-month-nav');const prev=button('‹',()=>jump(-1)),next=button('›',()=>jump(1));prev.setAttribute('aria-label','Mois précédent');next.setAttribute('aria-label','Mois suivant');nav.append(prev,monthSelect,yearInput,next);monthSelect.addEventListener('change',()=>{month=Number(monthSelect.value);render();});yearInput.addEventListener('change',()=>{const y=Number(yearInput.value);if(Number.isInteger(y)&&y>=1900&&y<=9999){year=y;render();}else yearInput.value=year;});content.append(shortcuts,nav,grid,selectedLabel);render();}
   let hh,mm;
   if(hasTime){const time=element('div','pwab-date-time');hh=element('input');mm=element('input');for(const [el,max,val] of [[hh,23,tm.slice(0,2)],[mm,59,tm.slice(3,5)]]){el.type='number';el.inputMode='numeric';el.min='0';el.max=String(max);el.step='1';el.value=val;el.required=true;}time.append(label('Heures (0–23)',hh),label('Minutes (0–59)',mm));const quick=element('div','pwab-date-row pwab-date-minutes');[0,15,30,45].forEach(n=>quick.append(button(':'+pad(n),()=>{mm.value=pad(n);})));content.append(element('h3','pwab-date-subtitle','Heure précise'),time,quick);}
   function close(){dlg.close();}
   const actions=element('div','pwab-date-actions');if(!input.required)actions.append(button('Effacer',()=>{announce(input,'');close();}));actions.append(button('Annuler',close),button('Définir',()=>{if(hasTime&&(!hh.checkValidity()||!mm.checkValidity())){error.textContent='Saisissez une heure et des minutes valides.';return;}const t=hasTime?pad(Number(hh.value))+':'+pad(Number(mm.value)):'';const v=hasDate?chosen+(hasTime?'T'+t:''):t;const previous=input.value;input.value=v;if(!input.checkValidity()){input.value=previous;error.textContent='Cette date ou heure n’est pas autorisée.';return;}announce(input,v);close();},'pwab-date-primary'));dlg.append(actions);dlg.addEventListener('close',()=>{dlg.remove();trigger.focus();});document.body.append(dlg);dlg.showModal();
  }
 }
 function setupRange(form){
  const a=form.querySelector('input[name="start"][type="datetime-local"]'),b=form.querySelector('input[name="end"][type="datetime-local"]');if(!a||!b)return;
  const kind=form.querySelector('[name="kind"]')?.value;if(!['save','private_block','absence'].includes(kind))return;
  const service=form.querySelector('select[name="service_id"]'),block=kind!=='save',existing=Number(form.querySelector('[name="id"]')?.value)>0;
  const serviceDuration=()=>Number(service?.selectedOptions[0]?.dataset.duration)||30;
  let duration=diff(a.value,b.value);if(duration<=0)duration=block?30:serviceDuration();
  let autoService=!existing&&!b.value;let updating=false;
  const pane=element('div','pwab-date-duration'),head=element('div','pwab-date-duration-title','Durée du rendez-vous'),choices=element('div','pwab-date-duration-choices'),custom=element('input','pwab-date-custom');custom.type='number';custom.inputMode='numeric';custom.min='1';custom.max=block?'5256000':'1440';custom.step='1';custom.value=duration;custom.setAttribute('aria-label','Durée en minutes');const customLabel=label('Durée personnalisée (minutes)',custom);const summary=element('div','pwab-date-end-summary');summary.setAttribute('aria-live','polite');pane.append(head,choices,customLabel,summary);
  const allDay=element('input');allDay.type='checkbox';allDay.checked=block&&!!a.value&&!!b.value&&a.value.endsWith('T00:00')&&b.value.endsWith('T00:00')&&duration>=1440;let beforeAllDay=null;
  if(block){head.textContent='Durée de l’indisponibilité';const l=element('label','pwab-date-allday');l.append(allDay,document.createTextNode(' Toute la journée (fin à minuit le lendemain du dernier jour)'));pane.append(l);}
  const options=[15,30,45,60,90,120,180,240];if(block)options.push(1440,10080);if(!block)choices.append(button('Durée de la prestation',()=>{autoService=true;duration=serviceDuration();updateEnd();},'pwab-date-service'));
  for(const n of options){const text=n===1440?'1 jour':n===10080?'7 jours':n<60?n+' min':`${Math.floor(n/60)} h${n%60?' '+pad(n%60):''}`;const bt=button(text,()=>{autoService=false;allDay.checked=false;duration=n;updateEnd();});bt.dataset.minutes=n;choices.append(bt);}
  function paint(){custom.value=duration;for(const x of choices.querySelectorAll('[data-minutes]'))x.setAttribute('aria-pressed',String(Number(x.dataset.minutes)===duration&&!allDay.checked&&!autoService));const sb=choices.querySelector('.pwab-date-service');if(sb)sb.setAttribute('aria-pressed',String(autoService));summary.textContent=b.value?'Fin : '+nice(b.value)+' à '+b.value.slice(11,16)+(allDay.checked?' (borne de fin exclue)':''):'Choisissez le début pour calculer la fin.';if(a.value&&b.value&&diff(a.value,b.value)<=0)summary.textContent='La fin doit être postérieure au début.';}
  function updateEnd(){if(!a.value){paint();return;}updating=true;if(allDay.checked&&!a.value.endsWith('T00:00')){a.value=a.value.slice(0,10)+'T00:00';refresh(a);}const end=add(a.value,duration);if(end){b.value=end;refresh(b);}updating=false;paint();}
  a.addEventListener('change',()=>{if(!updating)updateEnd();});b.addEventListener('change',()=>{if(updating)return;const n=diff(a.value,b.value);if(n>0){duration=n;autoService=false;if(!b.value.endsWith('T00:00'))allDay.checked=false;}else if(!b.value&&!block){duration=serviceDuration();autoService=true;}paint();});
  custom.addEventListener('change',()=>{const n=Number(custom.value);if(Number.isInteger(n)&&n>=1&&n<=Number(custom.max)){duration=n;autoService=false;allDay.checked=false;updateEnd();}else paint();});
  service?.addEventListener('change',()=>{if(autoService||!existing&&!b.value){duration=serviceDuration();autoService=true;updateEnd();}});
  allDay.addEventListener('change',()=>{if(allDay.checked){beforeAllDay={duration,start:a.value,end:b.value};duration=Math.max(1,Math.ceil(duration/1440))*1440;updateEnd();}else if(beforeAllDay){duration=beforeAllDay.duration;if(a.value&&beforeAllDay.start){a.value=a.value.slice(0,10)+beforeAllDay.start.slice(10);refresh(a);}updateEnd();}else paint();});
  const before=b.closest('label')||b;before.insertAdjacentElement('beforebegin',pane);if(!existing&&a.value&&!b.value&&block)updateEnd();else paint();
  form.addEventListener('submit',e=>{if(a.value&&b.value&&diff(a.value,b.value)<=0){e.preventDefault();summary.textContent='La fin doit être postérieure au début.';pane.scrollIntoView({block:'center'});b.nextElementSibling?.focus();}});
 }
 function init(){document.querySelectorAll('.pwab input[type="date"],.pwab input[type="datetime-local"],.pwab input[type="time"]').forEach(enhance);document.querySelectorAll('.pwab form').forEach(setupRange);}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
