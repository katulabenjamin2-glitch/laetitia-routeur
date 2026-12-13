const $=s=>document.querySelector(s);
async function post(url,form){
 const fd=form instanceof FormData?form:new FormData(form);
 const r=await fetch(url,{method:'POST',body:fd,headers:{'X-CSRF-Token':window.BM_CSRF},cache:'no-store'});
 let d; try{d=await r.json()}catch(e){throw new Error('Réponse serveur invalide (HTTP '+r.status+'). Vérifie les journaux PHP.');}
 if(!r.ok||d.ok===false) throw new Error(d.error||'Erreur HTTP '+r.status);
 return d;
}
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function openModal(ip,port){
 $('#connectForm').reset();$('#connectForm [name=ip]').value=ip;$('#connectForm [name=port]').value=port;
 $('#targetInfo').textContent='Équipement '+ip+' · port '+port;$('#modal').classList.remove('hidden');
}
$('#scanForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const box=$('#scanResult'),btn=e.currentTarget.querySelector('button');btn.disabled=true;box.textContent='Analyse du réseau…';
 try{const d=await post('api/discover.php',e.currentTarget);
 box.innerHTML='<div class="notice success">'+esc(d.message)+'</div>'+d.results.map(x=>'<div class="device"><span><b>'+esc(x.ip)+'</b><small>'+esc(x.transport)+' TCP '+x.port+'</small></span><button class="btn small" data-ip="'+esc(x.ip)+'" data-port="'+x.port+'">Authentifier</button></div>').join('');
 box.querySelectorAll('[data-ip]').forEach(x=>x.onclick=()=>openModal(x.dataset.ip,x.dataset.port));
 if(!d.results.length)box.innerHTML+='<p>Aucun port API accessible.</p>';
 }catch(err){box.innerHTML='<div class="notice error">'+esc(err.message)+'</div>';}finally{btn.disabled=false;}
});
$('#closeModal')?.addEventListener('click',()=>$('#modal').classList.add('hidden'));
$('#connectForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const out=$('#connectResult'),btn=e.currentTarget.querySelector('button');btn.disabled=true;out.textContent='Connexion et lecture des informations…';
 try{const d=await post('api/connect.php',e.currentTarget);out.innerHTML='<div class="notice success"><b>Routeur identifié et enregistré.</b><br>'+esc(d.router.model)+' · RouterOS '+esc(d.router.version)+'<br>Identité : '+esc(d.router.name)+'<br>CPU : '+esc(d.router.cpu)+'% · Interfaces : '+esc(d.router.interfaces)+'<br>Uptime : '+esc(d.router.uptime)+'</div><button class="btn primary" onclick="location.reload()">Actualiser</button>';}
 catch(err){out.innerHTML='<div class="notice error">'+esc(err.message)+'</div>';}finally{btn.disabled=false;}
});
async function loadHotspot(routerId){
 if(!routerId)return;
 const state=$('#hotspotState');if(state)state.textContent='Lecture de la configuration Hotspot…';
 const fd=new FormData();fd.append('router_id',routerId);fd.append('action','list');
 try{
  const d=await post('api/hotspot.php',fd);
  const tp=$('#ticketProfile'),old=tp?.value;
  if(tp){tp.innerHTML=d.profiles.map(p=>'<option value="'+esc(p.name)+'">'+esc(p.name)+'</option>').join('')||'<option value="">Aucun profil utilisateur</option>';if(old&&[...tp.options].some(o=>o.value===old))tp.value=old;}
  const sp=$('#serverProfile'),oldSp=sp?.value;
  if(sp){sp.innerHTML=d.server_profiles.map(p=>'<option value="'+esc(p['.id'])+'">'+esc(p.name||p['.id'])+' — '+esc(p['html-directory']||'hotspot')+'</option>').join('')||'<option value="">Aucun profil serveur</option>';if(oldSp&&[...sp.options].some(o=>o.value===oldSp))sp.value=oldSp;}
  if(state)state.innerHTML='<div class="notice success">Configuration lue : '+d.servers.length+' serveur(s) Hotspot, '+d.profiles.length+' profil(s) utilisateur et '+d.server_profiles.length+' profil(s) serveur.</div><div class="hint">'+(d.servers.length?'Hotspot présent sur le routeur.':'Aucun serveur Hotspot : crée/configure d’abord le Hotspot dans RouterOS.')+'</div>';
 }catch(err){if(state)state.innerHTML='<div class="notice error">'+esc(err.message)+'</div>';}
}
$('#diagnosticForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const out=$('#diagnosticResult'),btn=e.currentTarget.querySelector('button');btn.disabled=true;out.textContent='Diagnostic du MikroTik en cours…';
 try{const d=await post('api/diagnostics.php',e.currentTarget);out.innerHTML='<div class="notice success"><b>Diagnostic terminé · '+esc(d.router.name)+' ('+esc(d.router.ip)+')</b><br>'+esc(d.transfer)+'</div>'+d.checks.map(c=>'<div class="device"><span><b>'+esc(c.name)+'</b><small>'+esc(c.detail)+'</small></span><span class="tag '+(c.status==='ok'?'success-tag':(c.status==='error'?'error-tag':'warning-tag'))+'">'+esc(c.status==='ok'?'OK':(c.status==='error'?'ERREUR':'À VÉRIFIER'))+'</span></div>').join('');}
 catch(err){out.innerHTML='<div class="notice error">Diagnostic impossible : '+esc(err.message)+'</div>';}
 finally{btn.disabled=false;}
});
$('#hotspotLoadForm')?.addEventListener('submit',e=>{e.preventDefault();loadHotspot($('#hotspotRouter').value);});
$('#hotspotRouter')?.addEventListener('change',()=>{loadHotspot($('#hotspotRouter').value);});
$('#ticketRouter')?.addEventListener('change',()=>{const id=$('#ticketRouter').value;$('#hotspotRouter').value=id;$('#portalRouter').value=id;loadHotspot(id);});
$('#portalRouter')?.addEventListener('change',()=>{const id=$('#portalRouter').value;$('#hotspotRouter').value=id;if($('#diagnosticRouter'))$('#diagnosticRouter').value=id;loadHotspot(id);});
$('#hotspotRouter')?.addEventListener('change',()=>{if($('#diagnosticRouter'))$('#diagnosticRouter').value=$('#hotspotRouter').value;});
$('#profileCreateForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const out=$('#profileResult'),btn=e.currentTarget.querySelector('button');
 $('#profileRouterId').value=$('#hotspotRouter').value;const fd=new FormData(e.currentTarget);fd.append('action','add_profile');btn.disabled=true;
 try{const d=await post('api/hotspot.php',fd);out.innerHTML='<div class="notice success">'+esc(d.message)+'</div>';await loadHotspot($('#hotspotRouter').value);}
 catch(err){out.innerHTML='<div class="notice error">'+esc(err.message)+'</div>';}finally{btn.disabled=false;}
});
$('#ticketForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const out=$('#ticketResult'),btn=e.currentTarget.querySelector('button');btn.disabled=true;out.textContent='Création des comptes sur le MikroTik…';
 try{const d=await post('api/tickets.php',e.currentTarget);out.innerHTML='<h3>'+esc(d.message)+'</h3><div class="ticket-grid">'+d.tickets.map(t=>'<div class="ticket" data-ticket="'+esc(t.id)+'"><b>LAETITIA WIFI</b><strong>'+esc(t.code)+'</strong><small>Profil '+esc(t.profile)+' · '+esc(t.duration)+'</small><small>'+esc(t.price)+' '+esc(t.currency)+'</small><small>Compte créé sur le routeur</small><button type="button" class="btn small mark-sold" data-id="'+esc(t.id)+'">Marquer vendu</button></div>').join('')+'</div><button class="btn" onclick="window.print()">Imprimer les tickets</button>';}
 catch(err){out.innerHTML='<div class="notice error"><b>Tickets non créés</b><br>'+esc(err.message)+'</div>';}finally{btn.disabled=false;}
});
$('#portalForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const out=$('#portalResult'),btn=e.currentTarget.querySelector('button');btn.disabled=true;out.textContent='Transfert des fichiers vers le MikroTik…';
 try{const d=await post('api/portal.php',e.currentTarget);out.innerHTML='<div class="notice success"><b>'+esc(d.message)+'</b><br>Dossier : '+esc(d.directory)+'</div>';}
 catch(err){out.innerHTML='<div class="notice error"><b>Déploiement non terminé</b><br>'+esc(err.message)+'<p>Le transfert V0.4 passe par l’API RouterOS. Vérifie les droits read/write/api du compte et consulte le diagnostic.</p></div>';}finally{btn.disabled=false;}
});
if($('#hotspotRouter')?.value)loadHotspot($('#hotspotRouter').value);
if($('#diagnosticRouter') && $('#hotspotRouter')) $('#diagnosticRouter').value=$('#hotspotRouter').value;

document.querySelectorAll('[data-manage]').forEach(b=>b.addEventListener('click',()=>{
 const id=b.dataset.manage; if($('#hotspotRouter'))$('#hotspotRouter').value=id;
 if($('#portalRouter'))$('#portalRouter').value=id; if($('#ticketRouter'))$('#ticketRouter').value=id; if($('#diagnosticRouter'))$('#diagnosticRouter').value=id;
 loadHotspot(id); document.querySelector('#hotspot')?.scrollIntoView({behavior:'smooth'});
}));

document.addEventListener('click',async e=>{
 const b=e.target.closest('.mark-sold'); if(!b)return;
 b.disabled=true;const fd=new FormData();fd.append('ticket_id',b.dataset.id);
 try{const d=await post('api/sell.php',fd);b.textContent='Vendu ✓';b.disabled=true;b.closest('.ticket')?.classList.add('sold');}
 catch(err){alert(err.message);b.disabled=false;}
});

// AUTO NETWORK MANAGER V1.0 — analyse strictement en lecture seule.
$('#autoScanForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const out=$('#autoScanResult'),btn=e.currentTarget.querySelector('button');btn.disabled=true;out.innerHTML='<div class="notice">Analyse du routeur en cours… Aucune configuration ne sera modifiée.</div>';
 try{
  const d=await post('api/auto_scan.php',e.currentTarget);
  const rows=(title,items,render)=>'<div class="subpanel"><h3>'+title+' ('+items.length+')</h3>'+(items.length?items.map(render).join(''):'<p class="hint">Aucun élément détecté.</p>')+'</div>';
  const line=(a,b)=>'<div class="device"><span><b>'+esc(a)+'</b><small>'+esc(b)+'</small></span></div>';
  let html='<div class="notice success"><b>Analyse terminée · '+esc(d.router.name)+' ('+esc(d.router.ip)+')</b><br>'+esc(d.router.model)+' · RouterOS '+esc(d.router.version)+'<br>'+d.summary.interfaces+' interface(s), '+d.summary.wifi+' radio(s) Wi-Fi, '+d.summary.bridges+' port(s) de bridge, '+d.summary.dhcp+' serveur(s) DHCP, '+d.summary.hotspots+' serveur(s) Hotspot.</div>';
  html+=rows('Interfaces Wi-Fi',d.wifi,x=>line(x.name+' · '+(x.ssid||'SSID non publié'),x.type+' · '+(x.running?'actif':'inactif')+' · '+(x.disabled?'désactivé':'activé')+' · mode '+(x.mode||'inconnu')));
  html+=rows('Interfaces réseau',d.interfaces,x=>line(x.name+' · '+x.type,(x.running?'actif':'inactif')+' · '+(x.disabled?'désactivé':'activé')+(x.mac?' · '+x.mac:'')));
  html+=rows('Ports de bridge',d.bridges,x=>line(x.interface,'Bridge : '+x.bridge+(x.disabled?' · désactivé':'')));
  html+=rows('Adresses IP',d.addresses,x=>line(x.address,'Interface : '+x.interface+' · réseau : '+x.network));
  html+=rows('Serveurs DHCP',d.dhcp,x=>line(x.name,'Interface : '+x.interface+' · '+(x.running?'actif':'inactif')));
  html+=rows('Serveurs Hotspot',d.hotspots,x=>line(x.name||'Hotspot','Interface : '+x.interface+' · profil : '+x.profile));
  if(d.warnings.length)html+='<div class="notice error"><b>Points à vérifier</b><ul>'+d.warnings.map(x=>'<li>'+esc(x)+'</li>').join('')+'</ul></div>';
  html+='<div class="notice">'+esc(d.next_step)+'<br><b>Protection :</b> aucun SSID, mot de passe Wi-Fi ou secret n’est modifié par cette analyse.</div>';
  out.innerHTML=html;
 }catch(err){out.innerHTML='<div class="notice error">Analyse impossible : '+esc(err.message)+'</div>';}
 finally{btn.disabled=false;}
});


// V1.1 — inspection détaillée strictement en lecture seule et plan de réparation non appliqué.
$('#networkInspectForm')?.addEventListener('submit',async e=>{
 e.preventDefault();
 const out=$('#networkInspectResult'),btn=e.currentTarget.querySelector('button');
 btn.disabled=true;
 out.innerHTML='<div class="notice">Lecture des profils Wi-Fi, du bridge et du DHCP… Aucun changement ne sera appliqué.</div>';
 try{
  const d=await post('api/network_inspect.php',e.currentTarget);
  const line=(a,b)=>'<div class="device"><span><b>'+esc(a)+'</b><small>'+esc(b)+'</small></span></div>';
  const section=(title,items,render)=>'<div class="subpanel"><h3>'+title+' ('+items.length+')</h3>'+(items.length?items.map(render).join(''):'<p class="hint">Aucun élément lisible.</p>')+'</div>';
  let html='<div class="notice success"><b>Inspection terminée · '+esc(d.router.name)+' ('+esc(d.router.ip)+')</b><br>'+esc(d.router.model)+' · RouterOS '+esc(d.router.version)+'<br>Mode lecture seule : aucune modification effectuée.</div>';
  html+=section('Radios Wi-Fi',d.wifi,x=>line(x.name+' · '+(x.ssid||'SSID non publié'),(x.running?'running':'inactive')+' · '+(x.disabled?'désactivée':'activée')+' · mode '+(x.mode||'non communiqué')+' · configuration '+(x.configuration||'non communiquée')+' · sécurité '+(x.security_profile?'profil '+x.security_profile:'profil non communiqué')));
  html+=section('Profils de configuration Wi-Fi',d.wifi_profiles,x=>line(x.name||'Profil', 'SSID '+(x.ssid||'—')+' · mode '+(x.mode||'—')+' · pays '+(x.country||'—')+' · sécurité '+(x.security_profile||'non communiquée')));
  html+=section('Bridges',d.bridges,x=>line(x.name,(x.running?'actif':'inactif')+' · '+(x.disabled?'désactivé':'activé')+' · VLAN filtering '+(x.vlan_filtering||'—')+' · protocole '+(x.protocol_mode||'—')));
  html+=section('Ports de bridge',d.bridge_ports,x=>line(x.interface,'Bridge '+x.bridge+' · PVID '+(x.pvid||'—')+(x.disabled?' · désactivé':'')));
  html+=section('Adresses IP',d.addresses,x=>line(x.address,'Interface '+x.interface+' · réseau '+x.network));
  html+=section('Serveurs DHCP',d.dhcp,x=>line(x.name,'Interface '+x.interface+' · '+(x.running?'actif':'inactif')+' · '+(x.disabled?'désactivé':'activé')+' · pool '+(x.address_pool||'—')));
  html+=section('Réseaux DHCP',d.dhcp_networks,x=>line(x.address,'Passerelle '+(x.gateway||'—')+' · DNS '+(x.dns_server||'—')));
  html+=section('Pools DHCP',d.pools,x=>line(x.name,'Plage '+(x.ranges||'—')));
  html+='<div class="subpanel"><h3>Plan de réparation proposé (non appliqué)</h3>'+d.plan.map(x=>'<div class="notice '+(x.level==='error'?'error':(x.level==='success'?'success':''))+'"><b>'+esc(x.title)+'</b><br>'+esc(x.detail)+'</div>').join('')+'</div>';
  if(Object.keys(d.read_errors||{}).length){
   html+='<div class="notice"><b>Menus non accessibles</b>'+Object.entries(d.read_errors).map(([k,v])=>'<div><b>'+esc(k)+'</b> : '+esc(v)+'</div>').join('')+'</div>';
  }
  html+='<div class="notice">'+esc(d.security_note)+'</div>';
  out.innerHTML=html;
 }catch(err){out.innerHTML='<div class="notice error">Inspection impossible : '+esc(err.message)+'</div>';}
 finally{btn.disabled=false;}
});

// V1.2 — assistant séquentiel : analyse en lecture seule, sauvegarde après validation explicite.
let wizardAnalysis=null, wizardBackupVerified=false;
$('#wizardForm')?.addEventListener('submit',async e=>{
 e.preventDefault(); const out=$('#wizardResult'),btn=e.currentTarget.querySelector('button');
 btn.disabled=true; wizardAnalysis=null; wizardBackupVerified=false; $('#wizardBackupArea').hidden=true;
 out.innerHTML='<div class="notice">Analyse automatique en cours. Aucune modification ne sera appliquée…</div>';
 try{
  const fd=new FormData(e.currentTarget);fd.append('action','analyze');
  const d=await post('api/auto_wizard.php',fd); wizardAnalysis=d;
  const c=d.counts, r=d.readiness;
  let html='<div class="notice success"><b>Analyse terminée · '+esc(d.router.name)+' ('+esc(d.router.ip)+')</b><br>'+esc(d.router.model||'Modèle non communiqué')+' · RouterOS '+esc(d.router.version||'—')+'<br>'+c.interfaces+' interfaces · '+c.wifi+' Wi-Fi · '+c.bridges+' bridges · '+c.bridge_ports+' ports · '+c.addresses+' adresses IP · '+c.routes+' route(s) par défaut active(s) · '+c.dhcp+' DHCP actif(s) · '+c.nat+' règle(s) NAT.</div>';
  html+='<div class="subpanel"><h3>Contrôle des prérequis</h3>'+[['Interface WAN détectée',r.wan_interface_detected],['Route par défaut active',r.default_route],['DHCP opérationnel',r.dhcp_active],['Fonction Hotspot autorisée par Device Mode',r.hotspot_allowed],['Sauvegarde préalable',false]].map(x=>'<div class="device"><b>'+x[0]+'</b><span class="tag '+(x[1]?'success-tag':'warning-tag')+'">'+(x[1]?'Confirmé':'À vérifier / bloqué')+'</span></div>').join('')+'</div>';
  if(d.device_mode && !d.device_mode.hotspot_allowed){
   html+='<div class="notice error"><b>Blocage prioritaire : Device Mode</b><br>Mode : '+esc(d.device_mode.mode)+' · hotspot='+esc(d.device_mode.hotspot_value)+' · flagged='+(d.device_mode.flagged?'yes':'no')+'<p>Le Hotspot est interdit par les restrictions actuelles du routeur. Pour l’autoriser, il faut demander uniquement l’activation de cette fonction, sans remplacer le mode ni les autres options :</p><code>/system/device-mode/update hotspot=yes</code><p><b>Important :</b> cette demande doit être confirmée physiquement sur le MikroTik dans le délai affiché (bouton reset/mode ou coupure puis remise sous tension selon les indications RouterOS). Le routeur redémarrera. Prévois une interruption et ne lance cette étape que si tu es près du routeur et prêt à confirmer.</p><p>Ne remplace pas le mode par advanced : cela pourrait réinitialiser d’autres réglages Device Mode.</p></div>';
  }
  if(d.warnings.length) html+='<div class="notice error"><b>Points à vérifier avant configuration</b><ul>'+d.warnings.map(x=>'<li>'+esc(x)+'</li>').join('')+'</ul></div>';
  if(Object.keys(d.read_errors||{}).length) html+='<div class="notice"><b>Menus RouterOS non lisibles</b>'+Object.entries(d.read_errors).map(([k,v])=>'<div>'+esc(k)+' : '+esc(v)+'</div>').join('')+'</div>';
  html+='<div class="notice">Aucun réglage réseau n’a été modifié. Tu peux autoriser la création de la sauvegarde avant de poursuivre.</div>';
  out.innerHTML=html; $('#wizardBackupArea').hidden=false;
 }catch(err){out.innerHTML='<div class="notice error">Analyse impossible : '+esc(err.message)+'</div>';}
 finally{btn.disabled=false;}
});
$('#wizardBackupBtn')?.addEventListener('click',async()=>{
 if(!wizardAnalysis){alert('Lance d’abord l’analyse du routeur.');return;}
 if(!confirm('Autorises-tu la création d’une sauvegarde sur le MikroTik avant toute configuration ?'))return;
 const btn=$('#wizardBackupBtn'),out=$('#wizardBackupResult');btn.disabled=true;out.innerHTML='<div class="notice">Création et vérification de la sauvegarde…</div>';
 try{const fd=new FormData();fd.append('router_id',$('#wizardRouter').value);fd.append('action','backup');const d=await post('api/auto_wizard.php',fd);wizardBackupVerified=true;out.innerHTML='<div class="notice success"><b>'+esc(d.message)+'</b><br>Fichier : '+esc(d.backup.name)+'<br>Étape 2 validée. La configuration réseau reste en attente de validation de chaque opération.</div>';
 }catch(err){out.innerHTML='<div class="notice error">Sauvegarde non confirmée : '+esc(err.message)+'</div>';}
 finally{btn.disabled=false;}
});
