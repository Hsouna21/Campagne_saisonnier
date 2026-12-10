/* Connecte le back-office aux routes réservées à la session administrateur. */
(() => {
  const endpoint="../backend/index.php?route=", $id=id=>document.getElementById(id);
  const escHtml=value=>String(value??"").replace(/[&<>\"]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]));
  const request=async(route,method="GET",data)=>{
    const response=await fetch(endpoint+route,{method,credentials:"same-origin",headers:data?{"Content-Type":"application/json"}:{},body:data?JSON.stringify(data):undefined});
    const result=await response.json();if(!response.ok)throw new Error(result.erreur||"La requête a échoué.");return result;
  };
  const reload=async()=>{
    const [campaigns,parts]=await Promise.all([request("admin/campagnes"),request("admin/participations")]);
    db.c=campaigns.map(c=>({id:+c.id,titre:c.titre,produit:c.produit,ferme:c.ferme,total:+c.quantite_totale,u:c.unite,prix:+c.prix_unitaire,limite:c.date_limite,recolte:c.date_recolte,relais:c.point_relais,reserved:+c.reserve,waitlist_count:+c.waitlist_count,waitlist_quantity:+c.waitlist_quantity,annulee:c.statut==="Annulée"}));
    db.p=parts.map(p=>({id:+p.id,cid:+p.campagne,nom:[p.prenom,p.nom].filter(Boolean).join(" ")||p.email||`Utilisateur ${p.user_id}`,user_id:+p.user_id,qte:+p.quantite,date:p.date,statut:p.statut,queue_position:+p.queue_position||null,confirmed_at:p.confirmed_at}));
  };
  const renderDashboard=()=>{
    const reservedStatuses=["En attente","Confirmée","Retirée"], active=db.p.filter(p=>reservedStatuses.includes(p.statut));
    const waiting=db.p.filter(p=>p.statut==="En liste d'attente"), revenue=active.reduce((sum,p)=>{const c=db.c.find(c=>c.id===p.cid);return sum+(c?p.qte*c.prix:0);},0);
    const metrics=[
      {label:"Campagnes ouvertes",value:db.c.filter(c=>!c.annulee&&statut(c)==="Ouverte").length,note:`${db.c.filter(c=>!c.annulee).length} au total`,color:"#e4f3e8",icon:'<path d="M32 5c-3 13-16 15-18 27-2 11 6 18 16 17 15-1 22-19 11-31C35 12 37 7 32 5Z" fill="#318454"/><path d="M17 45c7-11 13-18 23-25M26 36l-2-10m9 2 8-1" fill="none" stroke="#e8f6eb" stroke-width="3" stroke-linecap="round"/>'},
      {label:"Parts réservées",value:active.length,note:`${db.c.reduce((s,c)=>s+(c.reserved||0),0).toLocaleString("fr-FR")} unités allouées`,color:"#e5f0fa",icon:'<circle cx="25" cy="18" r="8" fill="#3974a8"/><circle cx="43" cy="22" r="6" fill="#72a3cc"/><path d="M9 48c1-10 7-16 16-16s15 6 16 16H9Zm29-12c8-2 14 3 15 12H44" fill="#3974a8"/>'},
      {label:"Liste d'attente",value:waiting.length,note:`${waiting.reduce((s,p)=>s+p.qte,0).toLocaleString("fr-FR")} unités demandées`,color:"#f0eafa",icon:'<path d="M32 7a21 21 0 1 0 21 21" fill="none" stroke="#8058aa" stroke-width="5" stroke-linecap="round"/><path d="M32 15v14l10 6M42 8h12v12" fill="none" stroke="#8058aa" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>'},
      {label:"Revenu prévisionnel",value:`${Math.round(revenue).toLocaleString("fr-FR")} DT`,note:"Hors liste d'attente et annulations",color:"#fff1df",icon:'<path d="M10 46V25h9v21m5 0V13h9v33m5 0V20h9v26" fill="none" stroke="#c47a2d" stroke-width="5" stroke-linecap="round"/><path d="M8 49h43" stroke="#c47a2d" stroke-width="3" stroke-linecap="round"/>'}
    ];
    $id("stats").innerHTML=metrics.map(m=>`<div class="box metric"><p>${m.label}</p><b class="metric-value">${m.value}</b><small class="metric-note">${m.note}</small><svg class="metric-icon" viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="30" fill="${m.color}"/>${m.icon}</svg></div>`).join("");
  };
  const renderAnalytics=()=>{
    const palette=["#27844e","#427ba5","#d99440","#8a62b2","#a7aea8"];
    const statusNames=["En attente","Confirmée","Retirée","En liste d'attente","Annulée"];
    const statusValues=statusNames.map(name=>db.p.filter(p=>p.statut===name).length),totalStatus=statusValues.reduce((a,b)=>a+b,0);
    const now=new Date(),dates=[];for(let i=6;i>=0;i--){const d=new Date(now);d.setDate(d.getDate()-i);dates.push(d);}
    const iso=d=>`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,"0")}-${String(d.getDate()).padStart(2,"0")}`;
    const daily=dates.map(d=>db.p.filter(p=>String(p.date).slice(0,10)===iso(d)).reduce((sum,p)=>sum+p.qte,0));
    const maxDaily=Math.max(1,...daily),points=daily.map((v,i)=>({x:48+i*68,y:164-v/maxDaily*122,value:v}));
    const linePath=points.map((p,i)=>`${i?"L":"M"}${p.x},${p.y}`).join(" ");
    const areaPath=`${linePath} L${points.at(-1).x},174 L${points[0].x},174 Z`;
    const trend=`<svg class="chart-svg" viewBox="0 0 500 220" role="img" aria-label="Quantités demandées par jour sur les sept derniers jours"><defs><linearGradient id="trendFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#2f9458" stop-opacity=".25"/><stop offset="1" stop-color="#2f9458" stop-opacity="0"/></linearGradient></defs>${[42,82,123,164].map(y=>`<line x1="42" y1="${y}" x2="475" y2="${y}" stroke="#e8ede8"/>`).join("")}<path d="${areaPath}" fill="url(#trendFill)"/><path d="${linePath}" fill="none" stroke="#27844e" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>${points.map((p,i)=>`<circle cx="${p.x}" cy="${p.y}" r="5" fill="#fff" stroke="#27844e" stroke-width="3"><title>${p.value} unités demandées</title></circle><text x="${p.x}" y="199" text-anchor="middle" fill="#718076" font-size="11">${dates[i].toLocaleDateString("fr-FR",{weekday:"short"})}</text>`).join("")}</svg>`;
    const campaigns=db.c.filter(c=>!c.annulee).sort((a,b)=>(b.reserved/b.total)-(a.reserved/a.total)).slice(0,5);
    const fillBars=campaigns.length?`<div class="fill-list">${campaigns.map(c=>{const pct=Math.min(100,Math.round(c.reserved/c.total*100));return `<div class="fill-row"><span class="fill-name" title="${escHtml(c.titre)}">${escHtml(c.titre)}</span><span class="fill-track"><i style="width:${pct}%"></i></span><span class="fill-count">${pct}%</span></div>`;}).join("")}</div>`:`<div class="chart-empty">Aucune campagne à comparer.</div>`;
    let offset=0;const circumference=2*Math.PI*43;
    const ring=totalStatus?statusValues.map((v,i)=>{const length=v/totalStatus*circumference,segment=`<circle cx="60" cy="60" r="43" fill="none" stroke="${palette[i]}" stroke-width="13" stroke-dasharray="${length} ${circumference-length}" stroke-dashoffset="${-offset}" transform="rotate(-90 60 60)"/>`;offset+=length;return segment;}).join(""):`<circle cx="60" cy="60" r="43" fill="none" stroke="#e8ede8" stroke-width="13"/>`;
    const legend=totalStatus?statusNames.map((name,i)=>`<div class="legend-row"><i class="legend-dot" style="background:${palette[i]}"></i><span>${name}</span><b>${statusValues[i]}</b></div>`).join(""):`<div class="chart-empty">Les statuts apparaîtront dès la première participation.</div>`;
    const hero='<div class="analytics-banner"><div><h3>Le pouls des récoltes</h3><p>Suivez les réservations, les campagnes et la demande en attente.</p></div><svg viewBox="0 0 190 100" role="img" aria-label="Illustration de champs cultivés"><path d="M0 78 Q48 36 94 68T190 49V100H0Z" fill="#a8d59b"/><path d="M0 91 Q47 54 96 81T190 64V100H0Z" fill="#72b17b"/><path d="M0 101 Q52 69 104 91T190 78V100H0Z" fill="#d8edc2"/><path d="M131 54c-2-22 10-35 28-41-1 20-8 32-28 41Zm2 4c-13-17-25-18-38-14 11 14 22 19 38 14Z" fill="#e4f2d7"/><path d="M132 68V48" stroke="#e4f2d7" stroke-width="3" stroke-linecap="round"/></svg></div>';
    $id("analytics").innerHTML=hero+`<div class="chart-grid"><section class="chart-box"><h3>Évolution des demandes</h3><p class="chart-sub">Quantités demandées par jour · 7 derniers jours</p>${daily.some(Boolean)?trend:`<div class="chart-empty">Aucune demande cette semaine. La courbe apparaîtra avec les prochaines participations.</div>`}</section><section class="chart-box"><h3>Remplissage des campagnes</h3><p class="chart-sub">Part des récoltes déjà réservée</p>${fillBars}</section><section class="chart-box"><h3>Répartition des statuts</h3><p class="chart-sub">Toutes les participations enregistrées</p><div style="display:grid;grid-template-columns:130px 1fr;align-items:center;gap:12px"><svg viewBox="0 0 120 120" role="img" aria-label="Répartition des statuts"><circle cx="60" cy="60" r="43" fill="none" stroke="#edf0eb" stroke-width="13"/>${ring}<text x="60" y="57" text-anchor="middle" font-size="22" font-weight="700" fill="#14281d">${totalStatus}</text><text x="60" y="73" text-anchor="middle" font-size="9" fill="#718076">demandes</text></svg><div class="chart-legend">${legend}</div></div></section><section class="chart-box"><h3>Demande non satisfaite</h3><p class="chart-sub">Quantités encore en file par campagne</p>${campaigns.filter(c=>c.waitlist_count).length?`<div class="fill-list">${campaigns.filter(c=>c.waitlist_count).map(c=>`<div class="fill-row"><span class="fill-name" title="${escHtml(c.titre)}">${escHtml(c.titre)}</span><span class="fill-track"><i style="width:${Math.min(100,Math.round((c.waitlist_quantity/Math.max(1,c.total))*100))}%;background:linear-gradient(90deg,#8a62b2,#c1a4dc)"></i></span><span class="fill-count">${c.waitlist_count} · ${c.waitlist_quantity} ${c.u}</span></div>`).join("")}</div>`:`<div class="chart-empty">Aucune demande en attente.</div>`}</section></div>`;
  };
  const showLogin=message=>{
    if($id("api-login"))return;
    const panel=document.createElement("div");panel.id="api-login";
    panel.style="position:fixed;inset:0;background:#12281ccc;display:grid;place-items:center;z-index:9999;padding:20px";
    panel.innerHTML=`<form style="background:#fff;padding:28px;border-radius:18px;width:min(400px,95vw);display:grid;gap:12px" id="api-login-form"><h2>Connexion administrateur</h2><p id="api-login-error">${escHtml(message||"Connectez-vous avec un compte administrateur.")}</p><label>Email<input name="email" type="email" required autocomplete="username" style="display:block;width:100%;padding:10px"></label><label>Mot de passe<input name="password" type="password" required autocomplete="current-password" style="display:block;width:100%;padding:10px"></label><button class="btn" type="submit">Se connecter</button></form>`;
    document.body.append(panel);
    $id("api-login-form").onsubmit=async event=>{event.preventDefault();const form=event.currentTarget;const button=form.querySelector("button");button.disabled=true;
      try{await request("auth/login","POST",{email:form.email.value,password:form.password.value});panel.remove();await window.render();}
      catch(e){$id("api-login-error").textContent=e.message;button.disabled=false;}
    };
  };
  const originalRender=window.render;
  window.render=async()=>{try{await reload();originalRender();renderDashboard();renderAnalytics();}catch(e){$id("tb").innerHTML=`<tr><td colspan="7">${escHtml(e.message)}</td></tr>`;$id("pb").innerHTML="";if(e.message.includes("Connexion")||e.message.includes("administrateur"))showLogin(e.message);}};
  window.saveF=async()=>{
    const v={titre:$id("titre").value.trim(),produit:$id("produit").value.trim(),ferme:$id("ferme").value.trim(),quantite_totale:+$id("total").value,unite:$id("u").value,prix_unitaire:+$id("prix").value,point_relais:$id("relais").value,date_limite:$id("limite").value,date_recolte:$id("recolte").value};
    const c=editId&&db.c.find(x=>x.id==editId);
    if(!v.titre||!v.produit||!v.date_limite||!v.date_recolte||v.quantite_totale<=0||v.prix_unitaire<=0){$id("err").textContent="Complétez les champs et vérifiez quantité et prix.";return;}
    try{await request(c?`admin/campagnes/${c.id}`:"admin/campagnes",c?"PUT":"POST",v);$id("f").close();toast(c?"Campagne modifiée":"Campagne ajoutée");await window.render();}
    catch(e){$id("err").textContent=e.message;}
  };
  window.del=async id=>{
    const c=db.c.find(x=>x.id==id),has=db.p.some(p=>p.cid==id);
    if(!confirm(has?"Annuler cette campagne ? Ses participations seront annulées.":"Supprimer définitivement cette campagne ?"))return;
    try{await request(`admin/campagnes/${id}`,"DELETE");toast("Campagne annulée");await window.render();}catch(e){toast(e.message);}
  };
  window.openP=id=>{
    editP=id||null;const p=id&&db.p.find(x=>x.id==id);
    const options=p?db.c.filter(c=>c.id==p.cid):db.c.filter(c=>statut(c)==="Ouverte");
    if(!options.length){toast("Aucune campagne ouverte.");return;}
    $id("pft").textContent=p?"Modifier la participation":"Ajouter une participation";
    $id("pcid").innerHTML=options.map(c=>`<option value="${c.id}">${escHtml(c.titre)}</option>`).join("");
    $id("pcid").disabled=!!p;$id("pnom").disabled=!!p;$id("pnom").value=p?p.user_id:"";
    $id("pqte").value=p?p.qte:"";$id("pst").value=p?p.statut:"En attente";$id("perr").textContent="";hintP();$id("pf").showModal();
  };
  window.hintP=()=>{const c=db.c.find(x=>x.id==$id("pcid").value);if(c)$id("phint").textContent=`Indiquez l’identifiant d’un utilisateur existant. Capacité campagne : ${c.total} ${c.u}.`;};
  window.saveP=async()=>{
    const campaignId=+$id("pcid").value,userId=+$id("pnom").value,quantity=+$id("pqte").value,status=$id("pst").value;
    if(!campaignId||(!editP&&!userId)||!Number.isInteger(quantity)||quantity<1){$id("perr").textContent="Choisissez une campagne, un identifiant utilisateur valide et une quantité entière.";return;}
    const data=editP?{quantite:quantity,statut:status}:{campagne:campaignId,consommateur:userId,quantite:quantity,statut:status};
    try{await request(editP?`admin/participations/${editP}`:"admin/participations",editP?"PUT":"POST",data);$id("pf").close();toast(editP?"Participation modifiée":"Participation ajoutée");await window.render();}
    catch(e){$id("perr").textContent=e.message;}
  };
  window.delP=async id=>{if(!confirm("Supprimer définitivement cette participation ?"))return;try{await request(`admin/participations/${id}`,"DELETE");toast("Participation supprimée");await window.render();}catch(e){toast(e.message);}};
  window.qAdminRefresh=()=>window.render();
  const logout=document.getElementById("logoutBtn");
  if(logout)logout.onclick=async()=>{try{await request("auth/logout","POST");location.reload();}catch(e){toast(e.message);}};
  ["cq","cf","pq","pfs","pcamp"].forEach(id=>{$id(id).addEventListener("input",()=>originalRender());$id(id).addEventListener("change",()=>originalRender());});
  window.render();
})();
