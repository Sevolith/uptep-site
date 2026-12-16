'use strict';
// UPTEP+ in the game, Alliance › Mouvements: one day of arrivals (floods, convoys, hunts) by hour.
// Started by portal.js once the userscript token is received; data comes from the "movements" action.
window.uptepMovements=(()=>{
 const el=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;};
 const fmt=n=>new Intl.NumberFormat('fr-FR').format(n);
 const paris=(ts,opts)=>new Intl.DateTimeFormat('fr-FR',{timeZone:'Europe/Paris',...opts}).format(new Date(ts*1000));
 const TYPES={flood:['Floods','Flood'],outside:['Hors UPTEP','Flood hors UPTEP'],convoy:['Convois','Convoi'],hunt:['Chasses','Chasse']};
 const NO_TIME=99;// "Sans heure" group of the hidden arrival times
 const left=seconds=>{if(seconds<=0)return 'arrivé';const d=Math.floor(seconds/86400),h=Math.floor(seconds%86400/3600),m=Math.floor(seconds%3600/60);return d?`dans ${d} j ${h} h`:h?`dans ${h} h ${String(m).padStart(2,'0')}`:`dans ${m} min`;};
 let api=null,root=null,data=null,clock=null,version=0,showEarlier=false;
 // Member filter (one or several), kept from day to day; names of selected members are remembered.
 const selected=new Set(),names=new Map();let membersOpen=false,membersQuery='';
 // Keep a tooltip inside the frame: shift it left when it would pass the right edge, and show it above
 // the item when there is no room below (the in-game page is an iframe that clips what overflows).
 function fitTip(item,tip){
  tip.style.left='';tip.style.top='';tip.style.bottom='';
  const box=tip.getBoundingClientRect(),width=document.documentElement.clientWidth,height=document.documentElement.clientHeight;
  if(box.right>width-6)tip.style.left=Math.min(0,width-6-box.right)+'px';
  if(box.bottom>height-6&&item.getBoundingClientRect().top>box.height+12){tip.style.top='auto';tip.style.bottom='calc(100% + 5px)';}
 }

 const shown=new Set(Object.keys(TYPES));let onlyMe=false,withTargets=false,depth=4,prefsLoaded=false,saveTimer=null;
 // Filters are saved on the UPTEP account, as on uptep.top › Mouvements; they are read once, on the first day loaded.
 function applyPrefs(p){
  if(prefsLoaded||!p)return;prefsLoaded=true;
  shown.clear();for(const t of p.types||[])if(TYPES[t])shown.add(t);onlyMe=p.me===true;withTargets=p.targets===true;depth=[3,4,5].includes(p.depth)?p.depth:4;
  selected.clear();for(const id of p.members||[]){selected.add(String(id));if(p.names?.[id])names.set(String(id),p.names[id]);}
 }
 function save(){clearTimeout(saveTimer);saveTimer=setTimeout(()=>{api({action:'movements-prefs',prefs:{v:2,types:Object.keys(TYPES).filter(t=>shown.has(t)),me:onlyMe,targets:withTargets,depth,members:[...selected]}}).catch(()=>{});},600);}
 function reset(){clearTimeout(saveTimer);shown.clear();for(const t of Object.keys(TYPES))shown.add(t);onlyMe=false;withTargets=false;depth=4;selected.clear();render();api({action:'movements-prefs',reset:true}).catch(()=>{});}
 async function load(day){
  const turn=++version;root.setAttribute('aria-busy','true');
  try{const result=await api({action:'movements',...(day?{day}:{})});if(turn!==version)return;if(result.day!==data?.day)showEarlier=false;data=result;applyPrefs(result.prefs);render();}
  catch(e){if(turn===version){root.replaceChildren(el('p','pm-error',e.message||'Mouvements indisponibles.'));}}
  finally{if(turn===version)root.removeAttribute('aria-busy');}
 }
 function navButton(target,text,rel){const b=el('button','pm-step',text);b.type='button';if(!target){b.disabled=true;return b;}b.title=target.label;b.setAttribute('aria-label',(rel==='prev'?'Jour précédent : ':'Jour suivant : ')+target.label);b.addEventListener('click',()=>load(target.day));return b;}
 function render(){
  const offset=Date.now()/1000-data.now;// local clock vs server, for the countdowns
  const isToday=data.day===data.today;
  // Identical movements at the same minute share one chip "×n".
  const hours=new Map(),counts={flood:0,outside:0,convoy:0,hunt:0},dayStart=Date.parse(data.day+'T12:00:00Z')/1000;
  for(const e of data.events){
   // Hidden time (precision "hidden"): one "Sans heure" group at the end; a time rounded past midnight stays in the last hour.
   counts[e.type]++;const untimed=e.at===null,later=!untimed&&paris(e.at,{year:'numeric',month:'2-digit',day:'2-digit'})!==paris(dayStart,{year:'numeric',month:'2-digit',day:'2-digit'});
   const minute=untimed?'':paris(e.at,{hour:'2-digit',minute:'2-digit',hourCycle:'h23'});const hour=untimed?NO_TIME:later?23:Number(minute.slice(0,2));
   if(!hours.has(hour))hours.set(hour,new Map());const group=hours.get(hour),key=[e.type,e.label,e.amount??'',minute].join('|');
   if(group.has(key)){const g=group.get(key);g.count++;for(const p of e.players)if(!g.players.includes(p))g.players.push(p);}else group.set(key,{...e,minute,later,count:1,players:[...e.players]});
  }
  const nav=el('div','pm-nav');
  const form=el('form','pm-date');const input=el('input');input.type='date';input.value=data.day;input.min=data.first;input.max=data.last;input.setAttribute('aria-label','Jour affiché');
  input.addEventListener('change',()=>{if(input.value)load(input.value);});form.addEventListener('submit',ev=>{ev.preventDefault();if(input.value)load(input.value);});form.append(input);
  if(!isToday){const today=el('button','pm-today','Aujourd’hui');today.type='button';today.addEventListener('click',()=>load(null));form.append(today);}
  nav.append(navButton(data.prev,'‹ '+(data.prev?.label??''),'prev'),form,navButton(data.next,(data.next?.label??'')+' ›','next'));
  const filters=el('div','pm-filters');filters.setAttribute('role','group');filters.setAttribute('aria-label','Filtrer les mouvements');
  for(const [type,[plural]] of Object.entries(TYPES)){const b=el('button','pm-filter');b.type='button';b.setAttribute('aria-pressed',String(shown.has(type)));b.append(el('span','pm-dot is-'+type),document.createTextNode(plural+' '),el('span','pm-count',String(counts[type])));b.addEventListener('click',()=>{shown.has(type)?shown.delete(type):shown.add(type);render();save();});filters.append(b);}
  const me=el('button','pm-filter pm-me','Seulement moi');me.type='button';me.setAttribute('aria-pressed',String(onlyMe));me.addEventListener('click',()=>{onlyMe=!onlyMe;render();save();});filters.append(me);
  // "Mes cibles": chain players below the viewer (level 1 = next position down), floods and hunts only.
  const chain=data.targets,targetIds=new Set((chain?.targets||[]).filter(t=>t.level<=depth).map(t=>String(t.id)));let targetsPanel=null;
  if(chain){
   const tb=el('button','pm-filter pm-targets','🎯 Mes cibles');tb.type='button';tb.setAttribute('aria-pressed',String(withTargets));tb.addEventListener('click',()=>{withTargets=!withTargets;render();save();});filters.append(tb);
   if(withTargets){
    targetsPanel=el('div','pm-targets-panel');const head=el('p');head.append(el('strong','','Mes cibles'),document.createTextNode(' · '+chain.grade+(chain.order!==null?' '+chain.order:'')+' · TDC '+fmt(chain.field)));
    if(chain.targets.length){const label=el('label','',' · jusqu’à '),select=el('select');for(const n of [3,4,5]){const o=el('option','',n+' rangs');o.value=String(n);o.selected=n===depth;select.append(o);}select.addEventListener('change',()=>{depth=Number(select.value);render();save();});label.append(select,document.createTextNode(' en dessous'));head.append(label);}
    targetsPanel.append(head);
    if(!chain.targets.length)targetsPanel.append(el('p','pm-targets-note','Aucune cible : personne n’est classé en dessous de toi dans la chaîne'+(chain.grade==='Chasseur'?' (les Chasseurs n’ont que les joueurs « A flooder » en dessous)':'')+'.'));
    else{const ul=el('ul','pm-targets-list');for(const t of chain.targets){if(t.level>depth)continue;const li=el('li',t.in_range?'':'is-out');li.title=t.grade+(t.order!==null?' '+t.order:'')+' · TDC '+fmt(t.field)+(t.in_range?'':' · hors portée');li.append(el('span','pm-targets-level',String(t.level)),document.createTextNode(t.pseudo));if(!t.in_range)li.append(el('small','',' hors portée'));ul.append(li);}targetsPanel.append(ul,el('p','pm-targets-note','Floods et chasses où une de ces cibles est concernée. Portée : TDC entre la moitié et 3 fois le tien.'));}
   }
  }
  const resetButton=el('button','pm-reset','Réinitialiser');resetButton.type='button';resetButton.addEventListener('click',reset);filters.append(resetButton);
  // Today: hours already past are folded behind a button.
  const currentHour=isToday?parseInt(paris(data.now,{hour:'2-digit',hourCycle:'h23'}),10):-1;let folded=0,foldedHours=0;
  const list=el('ol','pm-hours');let visible=0,n=0;
  for(const hour of [...hours.keys()].sort((a,b)=>a-b)){
   const items=el('div','pm-items');
   for(const e of hours.get(hour).values()){
    // "Mes cibles" and chosen members add up; "Seulement moi" narrows both.
    const byTargets=withTargets&&!!chain&&e.type!=='convoy'&&e.players.some(p=>targetIds.has(String(p))),byMembers=selected.size>0&&e.players.some(p=>selected.has(String(p)));
    if(!shown.has(e.type)||(onlyMe&&!e.players.includes(data.me))||((withTargets&&chain)||selected.size?!(byTargets||byMembers):false))continue;visible++;n++;
    const untimed=e.at===null,approx=e.precision==='approx';
    const chip=el('div','pm-item is-'+e.type+(!untimed&&isToday&&e.at<=data.now?' is-past':'')+(untimed?' is-hidden':approx?' is-approx':'')+(e.in_range===false?' is-out-of-range':''));chip.tabIndex=0;const tipId='pm-tip-'+n;chip.setAttribute('aria-describedby',tipId);if(!untimed)chip.dataset.at=e.at;
    chip.append(el('span','pm-dot is-'+e.type),el('span','pm-time',untimed?'—':(approx?'~':'')+e.minute+(e.later?' (+1 j)':'')),el('span','pm-label',e.label+(e.type==='convoy'?' · '+fmt(e.amount):'')));
    if(e.in_range===false)chip.append(el('small','pm-out-of-range','hors fourchette TDC'));
    if(e.count>1)chip.append(el('span','pm-times','×'+e.count));
    const tip=el('span','pm-tip');tip.id=tipId;tip.setAttribute('role','tooltip');
    const row=(k,v)=>{const r=el('span','pm-row');r.append(el('span','',k),el('span','',v));tip.append(r);};
    if(untimed){tip.append(el('strong','',TYPES[e.type][1]+' · heure masquée'));row('Heure','réservée aux joueurs concernés et aux rangs juste au-dessus');}
    else{
     tip.append(el('strong','',TYPES[e.type][1]+' · arrivée '+(approx?'vers':'le')+' '+paris(e.at,{day:'2-digit',month:'2-digit'})+' à '+e.minute));
     const remaining=el('span','pm-left',left(e.at-(Date.now()/1000-offset)));remaining.dataset.at=e.at;tip.append(remaining);
     if(approx)row('Heure','arrondie '+(data.round||'à l’heure supérieure'));
    }
    if(e.count>1)row(e.type==='flood'||e.type==='outside'?'Floods identiques':e.type==='hunt'?'Chasses identiques':'Convois identiques',String(e.count)+(e.type==='hunt'?' · '+fmt(e.amount*e.count)+' cm² au total':''));
    for(const [k,v] of e.details)row(k,v);
    chip.append(tip);items.append(chip);
    for(const type of ['mouseenter','focus'])chip.addEventListener(type,()=>fitTip(chip,tip));
   }
   if(!items.childElementCount)continue;
   if(hour<currentHour){folded+=items.childElementCount;foldedHours++;if(!showEarlier){visible-=items.childElementCount;continue;}}
   const li=el('li','pm-hour'+(hour===NO_TIME?' is-untimed':''));li.append(el('span','pm-hour-label',hour===NO_TIME?'Sans heure':String(hour).padStart(2,'0')+' h'),items);list.append(li);
  }
  const people=new Map();for(const e of data.events)for(const [pid,name] of e.people||[]){const id=String(pid);names.set(id,name);people.set(id,(people.get(id)||0)+1);}
  for(const id of selected)if(!people.has(id))people.set(id,0);
  const members=el('details','pm-members');members.open=membersOpen;members.addEventListener('toggle',()=>{membersOpen=members.open;});
  const chosen=[...selected].map(id=>names.get(id)||id);
  const summary=el('summary','','Membres : ');summary.append(el('span','pm-members-label',!chosen.length?'tous':chosen.length<=3?chosen.join(', '):chosen.length+' membres'));members.append(summary);
  const panel=el('div','pm-members-panel'),actions=el('div','pm-members-actions'),search=el('input');search.type='search';search.placeholder='Rechercher un membre';search.setAttribute('aria-label','Rechercher un membre');search.value=membersQuery;
  const clear=el('button','','Tout effacer');clear.type='button';clear.addEventListener('click',()=>{selected.clear();render();save();});actions.append(search,clear);panel.append(actions);
  const ul=el('ul');
  for(const [id,count] of [...people].sort((a,b)=>(names.get(a[0])||'').localeCompare(names.get(b[0])||'','fr',{sensitivity:'base'}))){
   const li=el('li'),label=el('label'),box=el('input');box.type='checkbox';box.value=id;box.checked=selected.has(id);
   box.addEventListener('change',()=>{box.checked?selected.add(id):selected.delete(id);render();save();});
   label.append(box,el('span','',names.get(id)||id),el('span','pm-count',String(count)));li.append(label);li.hidden=!!membersQuery&&!(names.get(id)||'').toLowerCase().includes(membersQuery);ul.append(li);
  }
  search.addEventListener('input',()=>{membersQuery=search.value.trim().toLowerCase();for(const li of ul.children)li.hidden=!!membersQuery&&!li.textContent.toLowerCase().includes(membersQuery);});
  panel.append(ul);members.append(panel);
  const body=[nav,el('h2','pm-title',data.label),filters,...(targetsPanel?[targetsPanel]:[]),members];
  if(folded){const toggle=el('button','pm-earlier',showEarlier?`Masquer les heures précédentes (${folded} mouvement${folded>1?'s':''})`:`Afficher les heures précédentes · ${foldedHours} heure${foldedHours>1?'s':''}, ${folded} mouvement${folded>1?'s':''}`);toggle.type='button';toggle.setAttribute('aria-expanded',String(showEarlier));toggle.addEventListener('click',()=>{showEarlier=!showEarlier;render();});body.push(toggle);}
  if(!data.events.length)body.push(el('p','pm-empty',data.day<data.today?'Aucune arrivée enregistrée ce jour-là.':'Aucune arrivée prévue ce jour-là pour le moment.'));
  else if(!visible)body.push(el('p','pm-empty',folded&&!showEarlier?'Plus aucune arrivée prévue pour le reste de la journée.':'Aucun mouvement pour ces filtres.'));
  else body.push(list);
  body.push(el('p','pm-note','Floods et convois déclarés, chasses relevées par UPTEP+ ou déclarées sur Discord. Heures de Paris ; ce ne sont pas des confirmations du jeu. Chasses et floods à venir : heure exacte pour le chasseur ou l’attaquant et pour les chefs, arrondie (« ~ ») pour la cible du flood et pour les rangs juste au-dessus d’eux dans la chaîne, masquée pour les autres. Détail des troupes réservé à l’attaquant et aux chefs.'));
  root.replaceChildren(...body);
  clearInterval(clock);clock=setInterval(()=>{const now=Date.now()/1000-offset;for(const node of root.querySelectorAll('.pm-left'))node.textContent=left(Number(node.dataset.at)-now);if(isToday)for(const chip of root.querySelectorAll('.pm-item[data-at]'))chip.classList.toggle('is-past',Number(chip.dataset.at)<=now);
   // A new hour starts: the hour just ended joins the folded ones.
   if(isToday&&parseInt(paris(now,{hour:'2-digit',hourCycle:'h23'}),10)!==currentHour){data.now=Math.floor(now);render();}},30000);
 }
 // A click or Escape outside the member list closes it.
 document.addEventListener('click',e=>{const box=root?.querySelector('.pm-members');if(box?.open&&!box.contains(e.target)){box.open=false;membersOpen=false;}});
 // In the game this page is an iframe: a click on the game around it only shows as the frame losing focus.
 window.addEventListener('blur',()=>{const box=root?.querySelector('.pm-members');if(box?.open){box.open=false;membersOpen=false;}});
 document.addEventListener('keydown',e=>{const box=root?.querySelector('.pm-members');if(e.key==='Escape'&&box?.open){box.open=false;membersOpen=false;box.querySelector('summary').focus();}});
 return {start(apiFn,container){api=apiFn;root=container;load(null);}};
})();
